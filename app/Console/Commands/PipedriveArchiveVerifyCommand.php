<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class PipedriveArchiveVerifyCommand extends Command
{
    protected $signature = 'pipedrive:archive:verify {path : Archive directory to verify}';

    protected $description = 'Verify a local Pipedrive archive manifest, JSONL files, and checksums';

    protected array $errors = [];

    public function handle(): int
    {
        $path = (string) $this->argument('path');
        $path = str_starts_with($path, '/') ? $path : base_path($path);

        if (! is_dir($path)) {
            $this->error('Archive directory not found: '.$path);

            return self::FAILURE;
        }

        $this->verifyManifest($path);
        $this->verifyJsonLines($path);
        $this->verifyChecksums($path);

        if ($this->errors !== []) {
            foreach ($this->errors as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $this->info('Pipedrive archive verified: '.$path);

        return self::SUCCESS;
    }

    protected function verifyManifest(string $path): void
    {
        $manifestPath = $path.'/manifest.json';

        if (! is_file($manifestPath)) {
            $this->errors[] = 'Missing manifest.json';

            return;
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        if (! is_array($manifest)) {
            $this->errors[] = 'manifest.json is not valid JSON';

            return;
        }

        foreach (['archive_version', 'export_started_at', 'export_finished_at', 'endpoints_exported', 'counts', 'failures'] as $key) {
            if (! array_key_exists($key, $manifest)) {
                $this->errors[] = 'manifest.json missing key: '.$key;
            }
        }
    }

    protected function verifyJsonLines(string $path): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'jsonl') {
                continue;
            }

            $handle = fopen($file->getPathname(), 'rb');
            $lineNumber = 0;

            if (! $handle) {
                $this->errors[] = 'Unable to open JSONL file: '.$file->getPathname();

                continue;
            }

            while (($line = fgets($handle)) !== false) {
                $lineNumber++;
                $line = trim($line);

                if ($line === '') {
                    continue;
                }

                json_decode($line, true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    $this->errors[] = $this->relativePath($path, $file->getPathname()).':'.$lineNumber.' invalid JSONL: '.json_last_error_msg();
                }
            }

            fclose($handle);
        }
    }

    protected function verifyChecksums(string $path): void
    {
        $checksumPath = $path.'/checksums.sha256';

        if (! is_file($checksumPath)) {
            $this->errors[] = 'Missing checksums.sha256';

            return;
        }

        $lines = file($checksumPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        foreach ($lines as $line) {
            if (! preg_match('/^([a-f0-9]{64})  (.+)$/', $line, $matches)) {
                $this->errors[] = 'Invalid checksum line: '.$line;

                continue;
            }

            $filePath = $path.'/'.$matches[2];

            if (! is_file($filePath)) {
                $this->errors[] = 'Checksum references missing file: '.$matches[2];

                continue;
            }

            $actual = hash_file('sha256', $filePath);

            if (! hash_equals($matches[1], $actual)) {
                $this->errors[] = 'Checksum mismatch: '.$matches[2];
            }
        }
    }

    protected function relativePath(string $root, string $path): string
    {
        return ltrim(substr($path, strlen($root)), '/');
    }
}
