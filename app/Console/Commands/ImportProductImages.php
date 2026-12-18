<?php

namespace App\Console\Commands;

use App\Models\ProductImage;
use App\Services\ProductImageStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ImportProductImages extends Command
{
    protected $signature = 'images:import {--dry-run : Check source files without writing anything}';

    protected $description = 'Copy legacy product images to the database, preserving originals';

    public function handle(ProductImageStorage $storage): int
    {
        $disk = Storage::disk(config('media.disk'));
        $failed = 0;
        $count = 0;
        foreach (ProductImage::where('path', 'not like', 'db:%')->lazyById() as $image) {
            $path = $image->path;
            if (! $disk->exists($path) || $disk->size($path) > 2097152) {
                $this->warn("Missing or oversized image #{$image->id}");
                $failed++;

                continue;
            }
            try {
                $bytes = $storage->encode($disk->get($path) ?? '');
            } catch (ValidationException $e) {
                $this->warn("Invalid image #{$image->id}");
                $failed++;

                continue;
            }
            if (! $this->option('dry-run')) {
                DB::transaction(function () use ($storage, $bytes, $image, $path) {
                    $row = ProductImage::where('path', $path)->lockForUpdate()->find($image->id);
                    if (! $row) {
                        return;
                    }
                    $new = $storage->store($bytes);
                    $row->update(['path' => $new]);
                    DB::table('order_items')->where('image_path', $path)->update(['image_path' => $new]);
                });
            }
            $count++;
        }
        $this->info("Valid images: $count. Skipped: $failed.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
