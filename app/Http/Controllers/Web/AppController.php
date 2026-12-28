<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;

/**
 * The files which make an app of the page.
 */
class AppController extends Controller
{
    const COLOR = '#0b0e14';

    /**
     * Show the manifest.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function manifest()
    {
        $title = (string) setting('title') ?: 'Galaxy of Drones';
        $icon = fn ($name, $size, $purpose) => [
            'src' => asset("images/app-{$name}.png"),
            'sizes' => "{$size}x{$size}",
            'type' => 'image/png',
            'purpose' => $purpose,
        ];

        return response()->json([
            'id' => '/',
            'name' => $title,
            'short_name' => mb_strlen($title) > 12 ? mb_substr(strtok($title, ' '), 0, 12) : $title,
            'description' => (string) setting('description') ?: $title,
            'lang' => str_replace('_', '-', app()->getLocale()),
            'start_url' => route('home'),
            'scope' => url('/').'/',
            'display' => 'standalone',
            'background_color' => static::COLOR,
            'theme_color' => static::COLOR,
            'categories' => ['games'],
            'icons' => [
                $icon('icon-192', 192, 'any'),
                $icon('icon-512', 512, 'any'),
                $icon('icon-maskable', 512, 'maskable'),
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Show the page for a device without internet. The app stores it.
     */
    public function offline()
    {
        return view('offline');
    }
}
