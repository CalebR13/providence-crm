<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class EmailTemplateManagementTest extends TestCase
{
    use RefreshDatabase;

    private const HTML = '<!DOCTYPE html><html><head><style>.lead { color: #0e7490; }</style></head><body>'
        .'<p class="lead" onclick="x()">Hi {{ first_name | default: "friend" }}, from {{ sender_name }}</p>'
        .'<script>alert(1)</script>'
        .'<p>{{ postal_address }} <a href="{{ unsubscribe_url }}">Unsubscribe</a></p></body></html>';

    public function test_users_without_the_broadcast_permission_are_forbidden(): void
    {
        $user = User::factory()->create();
        $template = $this->template();

        $this->actingAs($user)->get(route('broadcasts.templates.index'))->assertForbidden();
        $this->actingAs($user)->post(route('broadcasts.templates.store'), ['name' => 'X', 'source_html' => self::HTML])->assertForbidden();
        $this->actingAs($user)->get(route('broadcasts.templates.preview', $template))->assertForbidden();
        $this->assertSame(1, EmailTemplate::count());
    }

    public function test_sender_can_create_a_template_by_pasting_html(): void
    {
        $user = $this->sender();

        $response = $this->actingAs($user)->post(route('broadcasts.templates.store'), [
            'name' => 'Open house',
            'subject' => 'Hi {{ first_name }}',
            'preheader' => 'Join us',
            'source_html' => self::HTML,
        ]);

        $template = EmailTemplate::sole();
        $response->assertRedirect(route('broadcasts.templates.edit', $template))
            ->assertSessionHas('status', 'Template created.')
            ->assertSessionHas('template_warnings', fn (array $warnings) => in_array('Removed 1 <script> element.', $warnings, true));

        $this->assertSame(self::HTML, $template->source_html);
        $this->assertStringNotContainsString('<script', $template->html);
        $this->assertStringNotContainsString('onclick', $template->html);
        $this->assertStringContainsString('style="color: #0e7490;"', $template->html);
        $this->assertStringContainsString('href="{{ unsubscribe_url }}"', $template->html);
        $this->assertSame($user->id, $template->created_by);
        $this->assertSame($user->id, $template->updated_by);

        $this->actingAs($user)->get(route('broadcasts.templates.edit', $template))
            ->assertOk()
            ->assertSee('Open house')
            ->assertSee('Removed 1 &lt;script&gt; element.', false)
            ->assertSee(route('broadcasts.templates.preview', $template), false);

        $this->actingAs($user)->get(route('broadcasts.templates.index'))->assertOk()->assertSee('Open house');
        $this->actingAs($user)->get(route('broadcasts.templates.create'))->assertOk()->assertSee('Copy brief');
    }

    public function test_an_uploaded_file_wins_over_the_textarea(): void
    {
        $user = $this->sender();
        $template = $this->template();

        $this->actingAs($user)->patch(route('broadcasts.templates.update', $template), [
            'name' => 'Uploaded',
            'source_html' => '<p>Ignored</p>',
            'html_file' => UploadedFile::fake()->createWithContent('email.html', '<html><body><p>From the file</p></body></html>'),
        ])->assertRedirect(route('broadcasts.templates.edit', $template))->assertSessionHasNoErrors();

        $template->refresh();
        $this->assertSame('Uploaded', $template->name);
        $this->assertStringContainsString('From the file', $template->source_html);
        $this->assertStringContainsString('From the file', $template->html);
        $this->assertSame($user->id, $template->updated_by);
    }

    public function test_sanitizer_errors_keep_the_form_input(): void
    {
        $user = $this->sender();

        $this->actingAs($user)
            ->from(route('broadcasts.templates.create'))
            ->post(route('broadcasts.templates.store'), [
                'name' => 'Broken',
                'source_html' => '<p>Hi {{ nickname }}</p>',
            ])
            ->assertRedirect(route('broadcasts.templates.create'))
            ->assertSessionHasErrors('source_html')
            ->assertSessionHasInput('name', 'Broken')
            ->assertSessionHasInput('source_html', '<p>Hi {{ nickname }}</p>');

        $this->actingAs($user)
            ->post(route('broadcasts.templates.store'), ['name' => 'No HTML'])
            ->assertSessionHasErrors('source_html');

        $this->actingAs($user)
            ->post(route('broadcasts.templates.store'), ['name' => 'Bad subject', 'subject' => '{{ nope }}', 'source_html' => '<p>Hi</p>'])
            ->assertSessionHasErrors('subject');

        $this->assertSame(0, EmailTemplate::count());
    }

    public function test_preview_returns_sanitized_html_with_sample_values_and_a_strict_csp(): void
    {
        $user = $this->sender();
        $user->forceFill(['mail_from_name' => 'Pat Sender'])->save();
        AppSetting::set(AppSetting::BROADCAST_POSTAL_ADDRESS, '1 Main St, Town');
        $template = $this->template();

        $response = $this->actingAs($user)->get(route('broadcasts.templates.preview', $template));

        $response->assertOk()
            ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src https: data:; style-src 'unsafe-inline'")
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        $html = $response->getContent();
        $this->assertStringContainsString('Hi Jordan, from Pat Sender', $html);
        $this->assertStringContainsString('1 Main St, Town', $html);
        $this->assertStringContainsString('href="#"', $html);
        $this->assertStringContainsString('Join us', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    public function test_templates_can_be_archived_and_restored(): void
    {
        $user = $this->sender();
        $template = $this->template();

        $this->actingAs($user)->post(route('broadcasts.templates.archive', $template))->assertRedirect(route('broadcasts.templates.edit', $template));
        $this->assertTrue($template->refresh()->isArchived());

        $this->actingAs($user)->get(route('broadcasts.templates.index'))->assertOk()->assertDontSee('Seed template');
        $this->actingAs($user)->get(route('broadcasts.templates.index', ['status' => 'archived']))->assertOk()->assertSee('Seed template');

        $this->actingAs($user)->post(route('broadcasts.templates.restore', $template))->assertRedirect(route('broadcasts.templates.edit', $template));
        $this->assertFalse($template->refresh()->isArchived());
    }

    private function sender(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::BROADCASTS_SEND)->create();
    }

    private function template(): EmailTemplate
    {
        $html = '<!DOCTYPE html>'."\n".'<html><body><p>Hi {{ first_name | default: &quot;friend&quot; }}, from {{ sender_name }}</p></body></html>';

        return EmailTemplate::create([
            'name' => 'Seed template',
            'subject' => 'Hello',
            'preheader' => 'Join us',
            'source_html' => $html,
            'html' => $html,
        ]);
    }
}
