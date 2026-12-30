<?php

namespace App\Http\Controllers\Web;

use App\Contracts\Starmap\Renderer as RendererContract;
use App\Http\Controllers\Controller;
use App\Starmap\Renderer;
use App\Starmap\RenderSlot;

class TileController extends Controller
{
    /**
     * A transparent image with the size of 1x1 pixel.
     *
     * @var string
     */
    const EMPTY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVR4nGNgAAIAAAUAAXpeqz8AAAAASUVORK5CYII=';

    /**
     * Render a starmap tile on the first request. After that the web server
     * delivers the stored file directly.
     *
     * @param int $z
     * @param int $x
     * @param int $y
     *
     * @return \Illuminate\Http\Response
     */
    public function show(RendererContract $renderer, $z, $x, $y)
    {
        $count = pow(2, (int) $z);

        abort_if($z > Renderer::MAX_ZOOM_LEVEL || $x >= $count || $y >= $count, 404);

        $result = RenderSlot::run(fn () => $renderer->renderTile((int) $z, (int) $x, (int) $y));

        // The map asks again after a moment.
        if (! $result) {
            return response('', 503)
                ->header('Retry-After', 1)
                ->header('Cache-Control', 'no-store');
        }

        $png = $result[0];

        return response($png ?: base64_decode(static::EMPTY_PNG))
            ->header('Content-Type', 'image/png')
            ->header('Cache-Control', 'public, max-age=86400');
    }
}
