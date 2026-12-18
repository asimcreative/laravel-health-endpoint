<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Checks;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\Contracts\HealthCheck;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes, reads back and deletes a small file on each configured disk.
 */
final class StorageCheck implements HealthCheck
{
    /**
     * @param  list<string|null>  $disks  Disk names; empty or null means the default disk.
     */
    public function __construct(
        private readonly FilesystemFactory $filesystem,
        private readonly array $disks = [],
        private readonly string $directory = '.health',
    ) {
    }

    public function run(): CheckResult
    {
        $names = $this->disks === [] ? [null] : $this->disks;
        $results = [];
        $failed = [];

        foreach ($names as $name) {
            $label = $name ?? 'default';
            $disk = null;
            $path = trim($this->directory, '/').'/'.Str::random(20).'.tmp';
            $content = Str::random(32);

            try {
                $disk = $this->filesystem->disk($name);
                $written = $disk->put($path, $content);
                $ok = $written !== false && $disk->get($path) === $content;
            } catch (Throwable) {
                $ok = false;
            } finally {
                try {
                    $disk?->delete($path);
                } catch (Throwable) {
                    // The write already failed; nothing to clean up.
                }
            }

            $results[$label] = $ok ? 'ok' : 'failed';

            if (! $ok) {
                $failed[] = $label;
            }
        }

        if ($failed !== []) {
            return CheckResult::failed(
                'Could not write to disk: '.implode(', ', $failed).'.',
                ['disks' => $results],
            );
        }

        return CheckResult::ok('Storage is writable.', ['disks' => $results]);
    }
}
