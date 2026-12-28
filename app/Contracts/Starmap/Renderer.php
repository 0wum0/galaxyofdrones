<?php

namespace App\Contracts\Starmap;

interface Renderer
{
    /**
     * Render.
     */
    public function render();

    /**
     * Render a single tile and store it, if there is any object on it.
     *
     * @param int $z
     * @param int $x
     * @param int $y
     *
     * @return string|null the png data or null, if the tile is empty
     */
    public function renderTile($z, $x, $y);

    /**
     * Delete the stored tiles.
     */
    public function clear();
}
