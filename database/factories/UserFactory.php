<?php

namespace Database\Factories;

use App\Models\SegmentScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            if (! Schema::hasTable('segment_scopes')) {
                return;
            }

            $user->syncSegmentScopes(SegmentScope::keys());
        });
    }

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstName = fake()->firstName();
        $lastName = fake()->lastName();

        return [
            'name' => $firstName.' '.$lastName,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function withPermissions(array|string $permissions): static
    {
        $permissions = (array) $permissions;

        return $this->afterCreating(function (User $user) use ($permissions): void {
            foreach ($permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }

            $user->givePermissionTo($permissions);
        });
    }

    public function withRole(string $role): static
    {
        return $this->afterCreating(function (User $user) use ($role): void {
            $user->assignRole(Role::findOrCreate($role, 'web'));
        });
    }

    public function withSegmentView(array|string $scopes): static
    {
        return $this->afterCreating(fn (User $user) => $user->syncSegmentAccess((array) $scopes, []));
    }

    public function withSegmentEdit(array|string $scopes): static
    {
        return $this->afterCreating(fn (User $user) => $user->syncSegmentAccess([], (array) $scopes));
    }

    public function withoutSegmentAccess(): static
    {
        return $this->afterCreating(fn (User $user) => $user->syncSegmentAccess([], []));
    }
}
