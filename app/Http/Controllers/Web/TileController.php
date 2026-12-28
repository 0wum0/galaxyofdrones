<?php

namespace App\Http\Controllers\Web;

use App\Contracts\Starmap\Renderer as RendererContract;
use App\Http\Controllers\Controller;
use App\Starmap\Renderer;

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

        $png = $renderer->renderTile((int) $z, (int) $x, (int) $y);

        return response($png ?: base64_decode(static::EMPTY_PNG))
            ->header('Content-Type', 'image/png')
            ->header('Cache-Control', 'public, max-age=86400');
    }
}
