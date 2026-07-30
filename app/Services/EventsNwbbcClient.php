<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class EventsNwbbcClient
{
    public function configured(): bool
    {
        return filled($this->baseUrl()) && filled($this->apiKey());
    }

    public function events(array $query = []): array
    {
        if ($this->usesV2Contract()) {
            $events = [];
            $seenIds = [];
            $seenCursors = [];
            $cursor = null;

            do {
                $pageQuery = $query;
                if ($cursor !== null) {
                    $pageQuery['cursor'] = $cursor;
                }
                $page = $this->get('api/nw-bridge/v2/events', $pageQuery);
                foreach ($page['data'] ?? [] as $event) {
                    $id = (string) ($event['id'] ?? '');
                    if ($id === '' || isset($seenIds[$id])) {
                        continue;
                    }
                    $seenIds[$id] = true;
                    $events[] = $event;
                }
                $cursor = $this->nextCursor($page, $seenCursors);
            } while ($cursor !== null);

            return $events;
        }

        return $this->get('api/nw-bridge/events', $query)['events'] ?? [];
    }

    public function eventSnapshot(int|string $eventId): array
    {
        if ($this->usesV2Contract()) {
            return $this->v2EventSnapshot((string) $eventId);
        }

        return $this->get('api/nw-bridge/events/'.$eventId.'/snapshot');
    }

    protected function v2EventSnapshot(string $eventId): array
    {
        $snapshot = null;
        $cursor = null;
        $seenCursors = [];
        $registrationIds = [];

        do {
            $query = $cursor === null ? [] : ['cursor' => $cursor];
            $page = $this->get('api/nw-bridge/v2/events/'.rawurlencode($eventId).'/snapshot', $query);
            if (($page['contract_version'] ?? null) !== 'events-bridge-v2') {
                throw new \RuntimeException('Unexpected Events-to-Bridge contract version.');
            }

            if ($snapshot === null) {
                $snapshot = $page;
                $snapshot['registrations'] = [];
            } elseif (($snapshot['generated_at'] ?? null) !== ($page['generated_at'] ?? null)
                || ($snapshot['event'] ?? null) !== ($page['event'] ?? null)
                || ($snapshot['services'] ?? null) !== ($page['services'] ?? null)) {
                throw new \RuntimeException('Events snapshot changed while following pagination cursors.');
            }

            foreach ($page['registrations'] ?? [] as $registration) {
                $registrationId = (string) ($registration['id'] ?? '');
                if ($registrationId === '' || isset($registrationIds[$registrationId])) {
                    throw new \RuntimeException('Events snapshot pagination returned a duplicate or missing registration ID.');
                }
                $registrationIds[$registrationId] = true;
                $snapshot['registrations'][] = $registration;
            }
            $cursor = $this->nextCursor($page, $seenCursors);
        } while ($cursor !== null);

        $snapshot['next_cursor'] = null;

        return $snapshot;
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
            ->retry([500, 1500, 3000], when: function (\Throwable $exception): bool {
                if ($exception instanceof ConnectionException) {
                    return true;
                }

                return $exception instanceof RequestException
                    && in_array($exception->response->status(), [408, 429, 500, 502, 503, 504], true);
            }, throw: false)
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

    public function usesV2Contract(): bool
    {
        $version = (string) config('services.events_nwbbc.contract_version', 'legacy');
        if (! in_array($version, ['legacy', 'v2'], true)) {
            throw new \RuntimeException('EVENTS_NWBBC_CONTRACT_VERSION must be either legacy or v2.');
        }

        return $version === 'v2';
    }

    private function nextCursor(array $page, array &$seenCursors): ?string
    {
        if (! array_key_exists('next_cursor', $page) || $page['next_cursor'] === null || $page['next_cursor'] === '') {
            return null;
        }

        $cursor = (string) $page['next_cursor'];
        if (isset($seenCursors[$cursor])) {
            throw new \RuntimeException('Events API returned a repeated pagination cursor.');
        }
        $seenCursors[$cursor] = true;

        return $cursor;
    }
}
