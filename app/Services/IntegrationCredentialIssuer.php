<?php

namespace App\Services;

use App\Models\IntegrationCredential;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

class IntegrationCredentialIssuer
{
    public function issue(string $name, array $scopes, Carbon|string|null $expiresAt = null): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new InvalidArgumentException('Credential name must contain 1-255 characters.');
        }

        $allowedScopes = config('integrations.maverick_academic_people.scopes', []);
        $scopes = collect($scopes)->map(fn (mixed $scope) => trim((string) $scope))->filter()->unique()->values()->all();
        $invalidScopes = array_values(array_diff($scopes, $allowedScopes));

        if ($scopes === [] || $invalidScopes !== []) {
            throw new InvalidArgumentException($invalidScopes === []
                ? 'At least one integration scope is required.'
                : 'Invalid integration scope(s): '.implode(', ', $invalidScopes));
        }

        $publicUuid = (string) Str::uuid();
        $secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $expiresAt = is_string($expiresAt) ? Carbon::parse($expiresAt) : $expiresAt;

        $credential = IntegrationCredential::query()->create([
            'public_uuid' => $publicUuid,
            'name' => $name,
            'token_hash' => hash('sha256', $secret),
            'scopes' => $scopes,
            'expires_at' => $expiresAt,
        ]);

        return [
            'credential' => $credential,
            'token' => "brg_{$publicUuid}.{$secret}",
        ];
    }
}
