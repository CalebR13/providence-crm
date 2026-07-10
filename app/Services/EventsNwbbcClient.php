<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class EventsNwbbcClient
{
    public function configured(): bool
    {
        return filled($this->baseUrl()) && filled($this->apiKey());
    }

    public function events(array $query = []): array
    {
        return $this->get('api/nw-bridge/events', $query)['events'] ?? [];
    }

    public function eventSnapshot(int $eventId): array
    {
        return $this->get('api/nw-bridge/events/'.$eventId.'/snapshot');
    }

    protected function get(string $path, array $query = []): array
    {
        if (! $this->configured()) {
            throw new \RuntimeException('EVENTS_NWBBC_URL and EVENTS_NWBBC_API_KEY must be configured before syncing events.');
        }

        $response = Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->withHeaders(['X-API-KEY' => $this->apiKey()])
            ->timeout(60)
            ->get($path, $query);

        $response->throw();

        return $response->json() ?? [];
    }

    protected function baseUrl(): string
    {
        return rtrim((string) config('services.events_nwbbc.url'), '/');
    }

    protected function apiKey(): string
    {
        return (string) config('services.events_nwbbc.api_key');
    }
}
