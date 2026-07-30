<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class CodaClient
{
    public function configured(): bool
    {
        return filled(config('services.coda.api_token'))
            && filled(config('services.coda.old_paths_doc_id'))
            && filled(config('services.coda.old_paths_prospects_table_id'));
    }

    public function prospectRows(): array
    {
        if (! $this->configured()) {
            throw new \RuntimeException('A rotated CODA_API_TOKEN, CODA_OLD_PATHS_DOC_ID, and CODA_OLD_PATHS_PROSPECTS_TABLE_ID are required.');
        }

        $rows = [];
        $pageToken = null;
        $seenPageTokens = [];
        do {
            $response = Http::baseUrl(rtrim((string) config('services.coda.api_url'), '/'))
                ->acceptJson()
                ->withToken((string) config('services.coda.api_token'))
                ->timeout(60)
                ->retry(3, 500, throw: false)
                ->get('docs/'.rawurlencode((string) config('services.coda.old_paths_doc_id')).'/tables/'.rawurlencode((string) config('services.coda.old_paths_prospects_table_id')).'/rows', array_filter([
                    'useColumnNames' => 'true',
                    'valueFormat' => 'simpleWithArrays',
                    'limit' => 500,
                    'pageToken' => $pageToken,
                ]));
            $response->throw();
            $payload = $response->json();
            if (! is_array($payload) || ! isset($payload['items']) || ! is_array($payload['items']) || ! array_is_list($payload['items'])) {
                throw new \RuntimeException('Coda returned a malformed rows page.');
            }
            foreach ($payload['items'] as $item) {
                if (! is_array($item) || ! isset($item['values']) || ! is_array($item['values'])) {
                    throw new \RuntimeException('Coda returned a malformed prospect row.');
                }
                $rows[] = [
                    'id' => is_scalar($item['id'] ?? null) ? (string) $item['id'] : '',
                    'values' => $item['values'],
                    'updatedAt' => is_string($item['updatedAt'] ?? null) ? $item['updatedAt'] : null,
                ];
            }
            $pageToken = $payload['nextPageToken'] ?? null;
            if ($pageToken !== null && (! is_string($pageToken) || trim($pageToken) === '')) {
                throw new \RuntimeException('Coda returned an invalid pagination token.');
            }
            if ($pageToken !== null && isset($seenPageTokens[$pageToken])) {
                throw new \RuntimeException('Coda returned a repeated pagination token.');
            }
            if ($pageToken !== null) {
                $seenPageTokens[$pageToken] = true;
            }
        } while ($pageToken);

        return $rows;
    }
}
