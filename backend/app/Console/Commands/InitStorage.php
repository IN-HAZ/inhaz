<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Dev bootstrap: create the S3 bucket on RustFS if it does not exist.
 * Without it every presigned photo upload fails with NoSuchBucket.
 */
class InitStorage extends Command
{
    protected $signature = 'inhaz:storage:init';

    protected $description = 'Create the configured S3 bucket if missing (RustFS / MinIO in dev)';

    public function handle(): int
    {
        $bucket = config('filesystems.disks.s3.bucket');

        try {
            $client = Storage::disk('s3')->getClient();

            if ($client->doesBucketExist($bucket)) {
                $this->info("Bucket [{$bucket}] already exists.");

                return self::SUCCESS;
            }

            $client->createBucket(['Bucket' => $bucket]);
            $this->info("Bucket [{$bucket}] created.");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->warn("Could not initialise bucket [{$bucket}]: {$e->getMessage()}");

            return self::FAILURE;
        }
    }
}
