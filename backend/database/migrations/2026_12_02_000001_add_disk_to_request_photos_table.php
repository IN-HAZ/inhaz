<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Request photos come from two paths: multipart upload (stored on the
 * `private` disk) and direct-to-S3 presigned upload (stored on `s3`).
 * The viewer only ever read `private`, so presigned photos always 404'd.
 * Persist the disk per row so reads/deletes hit the right storage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_photos', function (Blueprint $table) {
            $table->string('disk', 32)->default('private')->after('delivery_request_id');
        });

        // Presigned uploads use the "requests/{id}/photos/" key prefix.
        DB::table('request_photos')
            ->where('file_path', 'like', 'requests/%/photos/%')
            ->update(['disk' => 's3']);
    }

    public function down(): void
    {
        Schema::table('request_photos', function (Blueprint $table) {
            $table->dropColumn('disk');
        });
    }
};
