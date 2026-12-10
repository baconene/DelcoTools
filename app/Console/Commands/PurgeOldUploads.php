<?php

namespace App\Console\Commands;

use App\Models\Upload;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PurgeOldUploads extends Command
{
    protected $signature = 'uploads:purge';

    protected $description = 'Delete expired uploads, parsed data, and abandoned files';

    public function handle(): int
    {
        $disk = Storage::disk('insights');
        $failed = false;
        Upload::where('expires_at', '<=', now())->select(['id', 'path'])->chunkById(100, function ($uploads) use ($disk, &$failed) {
            foreach ($uploads as $upload) {
                try {
                    if (! $disk->delete($upload->path)) {
                        $failed = true;

                        continue;
                    }
                    $upload->delete();
                } catch (\Throwable) {
                    $failed = true;
                }
            }
        });
        foreach ($disk->files('uploads') as $path) {
            try {
                if ($disk->lastModified($path) <= now()->subHours(config('insights.retention_hours'))->timestamp && ! Upload::where('path', $path)->exists()) {
                    if (! $disk->delete($path)) {
                        $failed = true;
                    }
                }
            } catch (\Throwable) {
                $failed = true;
            }
        }
        if ($failed) {
            $this->error('Some files could not be removed. Check private storage permissions and retry.');

            return self::FAILURE;
        }
        $this->info('Expired uploads and parsed data removed.');

        return self::SUCCESS;
    }
}
