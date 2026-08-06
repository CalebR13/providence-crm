<?php

namespace App\Console\Commands;

use App\Services\IntegrationCredentialIssuer;
use Illuminate\Console\Command;
use Throwable;

class IssueIntegrationCredentialCommand extends Command
{
    protected $signature = 'integration:issue-credential
        {name : A human-readable machine credential name}
        {--scope=* : Repeat for each required scope}
        {--expires-at= : Optional parseable expiration timestamp}';

    protected $description = 'Issue a scoped, hashed machine credential for an integration client';

    public function handle(IntegrationCredentialIssuer $issuer): int
    {
        try {
            $issued = $issuer->issue(
                (string) $this->argument('name'),
                $this->option('scope'),
                $this->option('expires-at') ?: null
            );
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $credential = $issued['credential'];
        $this->info('Credential issued. The token is shown once and cannot be recovered.');
        $this->line('Credential ID: '.$credential->public_uuid);
        $this->line('Scopes: '.implode(', ', $credential->scopes));
        $this->line('Bearer token: '.$issued['token']);

        return self::SUCCESS;
    }
}
