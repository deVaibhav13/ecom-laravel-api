<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ImageController
{
    public function __invoke(Request $request, string $image): Response
    {
        $query = DB::table('product_image_blobs')->where('id', $image);
        $response = response('', 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
        $response->setEtag($image);
        if ($response->isNotModified($request)) {
            abort_unless($query->exists(), 404);

            return $response;
        }
        $bytes = $query->value('image_data');
        abort_if($bytes === null, 404);

        return $response->setContent($bytes);
    }
}
