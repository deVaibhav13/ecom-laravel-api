<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductImageStorage
{
    public static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return str_starts_with($path, 'db:')
            ? route('images.show', ['image' => substr($path, 3)])
            : Storage::disk(config('media.disk'))->url($path);
    }

    public function encode(string $bytes): string
    {
        abort_unless(function_exists('imagewebp') && function_exists('imagecreatefromwebp'), 503, 'WebP support is unavailable.');
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || min($info[0], $info[1]) < 1 || $info[0] * $info[1] > 12000000 || max($info[0], $info[1]) > 10000) {
            throw ValidationException::withMessages(['images' => 'Use a valid JPEG, PNG or WebP up to 12 megapixels and 10000 pixels per side.']);
        }
        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            throw ValidationException::withMessages(['images' => 'Image could not be decoded.']);
        }
        $scale = min(1, 1600 / max($info[0], $info[1]));
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
        unset($source);
        ob_start();
        try {
            $ok = imagewebp($canvas, null, 82);
            $encoded = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $ok || ! $encoded) {
            throw ValidationException::withMessages(['images' => 'Image conversion failed.']);
        }

        return $encoded;
    }

    public function store(string $encoded): string
    {
        $id = (string) Str::uuid();
        DB::table('product_image_blobs')->insert(['id' => $id, 'image_data' => $encoded, 'file_size' => strlen($encoded), 'created_at' => now()]);

        return 'db:'.$id;
    }

    public function removeIfUnused(string $path): void
    {
        if (DB::table('order_items')->where('image_path', $path)->exists() || DB::table('product_images')->where('path', $path)->exists()) {
            return;
        }
        if (str_starts_with($path, 'db:')) {
            DB::table('product_image_blobs')->where('id', substr($path, 3))->delete();
        } else {
            DB::afterCommit(fn () => Storage::disk(config('media.disk'))->delete($path));
        }
    }
}
