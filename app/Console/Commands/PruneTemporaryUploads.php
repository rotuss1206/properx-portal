<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Livewire keeps an uploaded file (a license copy, a people CSV) in a temporary folder while
 * it is checked; the portal stores its own encrypted copy in the same request and never reads
 * the temporary one again. Livewire only clears that folder after 24 hours, and only when the
 * next upload arrives, so this removes what is older than
 * portal.security.temporary_upload_minutes.
 */
class PruneTemporaryUploads extends Command
{
    protected $signature = 'app:prune-temporary-uploads';

    protected $description = 'Delete temporary upload files that are no longer needed';

    public function handle(): int
    {
        $disk = Storage::disk(config('livewire.temporary_file_upload.disk') ?: config('filesystems.default'));
        $directory = config('livewire.temporary_file_upload.directory') ?: 'livewire-tmp';
        $cutoff = now()->subMinutes((int) config('portal.security.temporary_upload_minutes'))->getTimestamp();
        $deleted = 0;

        try {
            foreach ($disk->files($directory) as $path) {
                if ($disk->lastModified($path) < $cutoff && $disk->delete($path)) {
                    $deleted++;
                }
            }
        } catch (Throwable $e) {
            Log::warning('Temporary uploads could not be pruned', ['error' => $e::class]);

            return self::FAILURE;
        }

        $this->info("Deleted {$deleted} temporary upload file(s).");

        return self::SUCCESS;
    }
}
