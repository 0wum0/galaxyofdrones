<?php

namespace App\Http\Controllers;

use App\Game\PictureManager;

class PictureController extends Controller
{
    /**
     * Show the own picture of a player or an alliance. A new picture always has
     * a new name.
     */
    public function show($picture)
    {
        $path = PictureManager::path($picture);

        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
