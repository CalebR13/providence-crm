<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class MaverickChurchCreationFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('integrations.maverick_church_creation.callback_url', 'https://maverick.example.test/church-created');
    }

    public function test_maverick_create_prefills_name_and_preserves_opaque_state_in_the_form(): void
    {
        $state = 'opaque/+ state?value=one&next=two';

        $this->actingAs($this->churchEditor())
            ->get(route('churches.create', [
                'source' => 'maverick',
                'state' => $state,
                'name' => 'Grace Baptist Church',
            ]))
            ->assertOk()
            ->assertSee('value="Grace Baptist Church"', false)
            ->assertSee('name="source" value="maverick"', false)
            ->assertSee('name="state" value="opaque/+ state?value=one&amp;next=two"', false);
    }

    public function test_maverick_context_is_preserved_when_church_validation_fails(): void
    {
        $state = 'opaque-state';

        $response = $this->actingAs($this->churchEditor())
            ->withHeader('Referer', 'https://attacker.example.test/redirect-target')
            ->post(route('churches.store'), [
                'source' => 'maverick',
                'state' => $state,
                'name' => '',
            ]);

        $response->assertRedirect(route('churches.create', ['source' => 'maverick', 'state' => $state]));
        $response->assertSessionHasErrors('name');
        $this->assertSame('maverick', session()->getOldInput('source'));
        $this->assertSame($state, session()->getOldInput('state'));
    }

    public function test_maverick_state_is_never_sourced_from_session_old_input(): void
    {
        $this->withSession(['_old_input' => ['state' => 'stale-session-state']])
            ->actingAs($this->churchEditor())
            ->get(route('churches.create', [
                'source' => 'maverick',
                'state' => 'validated-current-state',
            ]))
            ->assertOk()
            ->assertSee('name="state" value="validated-current-state"', false)
            ->assertDontSee('stale-session-state');
    }

    public function test_invalid_maverick_get_returns_422_without_using_referer(): void
    {
        $this->actingAs($this->churchEditor())
            ->withHeader('Referer', 'https://attacker.example.test/redirect-target')
            ->get(route('churches.create', ['source' => 'maverick']))
            ->assertStatus(422)
            ->assertHeaderMissing('Location');
    }

    public function test_maverick_create_redirects_to_only_the_configured_callback_with_public_uuid_and_state(): void
    {
        $state = 'opaque/+ state?value=one&next=two';

        $response = $this->actingAs($this->churchEditor())
            ->post(route('churches.store'), [
                'source' => 'maverick',
                'state' => $state,
                'name' => 'New Testament Baptist Church',
                'address_city' => 'Butler',
                'address_state' => 'PA',
                'return_url' => 'https://attacker.example.test/steal',
            ]);

        $church = Church::query()->where('name', 'New Testament Baptist Church')->firstOrFail();

        $response->assertRedirect('https://maverick.example.test/church-created?'.http_build_query([
            'church_id' => $church->public_uuid,
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986));
    }

    public function test_maverick_create_requires_state(): void
    {
        $this->actingAs($this->churchEditor())
            ->post(route('churches.store'), [
                'source' => 'maverick',
                'name' => 'Missing State Church',
            ])
            ->assertSessionHasErrors('state');

        $this->assertDatabaseMissing('churches', ['name' => 'Missing State Church']);
    }

    public function test_maverick_create_fails_before_persistence_when_callback_is_not_configured(): void
    {
        config()->set('integrations.maverick_church_creation.callback_url');

        $this->actingAs($this->churchEditor())
            ->post(route('churches.store'), [
                'source' => 'maverick',
                'state' => 'opaque-state',
                'name' => 'Stranded Church',
            ])
            ->assertServerError();

        $this->assertDatabaseMissing('churches', ['name' => 'Stranded Church']);
    }

    public function test_maverick_callback_must_use_https_outside_local_and_testing(): void
    {
        config()->set('integrations.maverick_church_creation.callback_url', 'http://maverick.example.test/church-created');
        $this->withoutMiddleware();
        app()->detectEnvironment(fn () => 'production');

        try {
            $this->actingAs($this->churchEditor())
                ->post(route('churches.store'), [
                    'source' => 'maverick',
                    'state' => 'opaque-state',
                    'name' => 'Insecure Callback Church',
                ])
                ->assertServerError();
        } finally {
            app()->detectEnvironment(fn () => 'testing');
        }

        $this->assertDatabaseMissing('churches', ['name' => 'Insecure Callback Church']);
    }

    public function test_maverick_callback_may_use_http_in_testing(): void
    {
        config()->set('integrations.maverick_church_creation.callback_url', 'http://maverick.example.test/church-created');

        $this->actingAs($this->churchEditor())
            ->post(route('churches.store'), [
                'source' => 'maverick',
                'state' => 'opaque-state',
                'name' => 'Local Callback Church',
            ])
            ->assertRedirectContains('http://maverick.example.test/church-created?');

        $this->assertDatabaseHas('churches', ['name' => 'Local Callback Church']);
    }

    public function test_maverick_exact_duplicate_check_and_create_run_under_a_distributed_lock(): void
    {
        $lock = \Mockery::mock(Lock::class);
        $lock->shouldReceive('block')
            ->once()
            ->with(10, \Mockery::type('callable'))
            ->andReturnUsing(fn (int $seconds, callable $callback) => $callback());

        Cache::shouldReceive('lock')
            ->once()
            ->with('maverick-church-create:'.hash('sha256', 'gracebaptistchurch|portland|OR'), 30)
            ->andReturn($lock);

        $this->actingAs($this->churchEditor())
            ->post(route('churches.store'), [
                'source' => 'maverick',
                'state' => 'opaque-state',
                'name' => 'Grace Baptist Church',
                'address_city' => 'Portland',
                'address_state' => 'OR',
            ])
            ->assertRedirectContains('https://maverick.example.test/church-created?');

        $this->assertDatabaseHas('churches', ['name' => 'Grace Baptist Church']);
    }

    public function test_maverick_create_blocks_an_exact_normalized_name_city_and_state_duplicate(): void
    {
        Church::query()->create([
            'name' => 'Grace Baptist Church',
            'address_city' => 'Portland',
            'address_state' => 'OR',
        ]);

        $this->actingAs($this->churchEditor())
            ->post(route('churches.store'), [
                'source' => 'maverick',
                'state' => 'opaque-state',
                'name' => ' grace baptist  church ',
                'address_city' => 'portland',
                'address_state' => 'or',
            ])
            ->assertSessionHasErrors('name');

        $this->assertSame(1, Church::query()->count());
    }

    public function test_ordinary_church_create_behavior_is_unchanged(): void
    {
        $this->actingAs($this->churchEditor())
            ->get(route('churches.create', ['name' => 'Ignored query prefill']))
            ->assertOk()
            ->assertDontSee('value="Ignored query prefill"', false)
            ->assertDontSee('name="source"', false);

        $response = $this->actingAs($this->churchEditor())
            ->post(route('churches.store'), [
                'name' => 'Ordinary Church',
            ]);

        $church = Church::query()->where('name', 'Ordinary Church')->firstOrFail();

        $response->assertRedirect(route('churches.show', $church));
    }

    private function churchEditor(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::CHURCHES_EDIT)->create();
    }
}
