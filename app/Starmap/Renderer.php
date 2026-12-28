<?php

namespace App\Starmap;

use App\Contracts\Starmap\Renderer as RendererContract;
use App\Models\Planet;
use App\Models\Star;
use App\Support\Appearance;
use App\Support\Bounds;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class Renderer implements RendererContract
{
    /**
     * The tile size.
     *
     * @var int
     */
    const TILE_SIZE = 256;

    /**
     * The tile safe size.
     *
     * @var int
     */
    const TILE_SAFE_SIZE = 352;

    /**
     * The maximum zoom level.
     *
     * @var int
     */
    const MAX_ZOOM_LEVEL = 9;

    /**
     * The star zoom level.
     *
     * @var int
     */
    const STAR_ZOOM_LEVEL = 0;

    /**
     * The planet zoom level.
     *
     * @var int
     */
    const PLANET_ZOOM_LEVEL = 7;

    /**
     * The config implementation.
     *
     * @var Repository
     */
    protected $config;

    /**
     * The filesystem instance.
     *
     * @var Filesystem
     */
    protected $filesystem;

    /**
     * The textures.
     *
     * @var array
     */
    protected $textures = [];

    /**
     * Constructor.
     */
    public function __construct(Repository $config, Filesystem $filesystem)
    {
        $this->config = $config;
        $this->filesystem = $filesystem;
    }

    /**
     * {@inheritdoc}
     */
    public function render()
    {
        $this->clear();

        for ($z = 0; $z <= static::MAX_ZOOM_LEVEL; ++$z) {
            $tileCount = pow(2, $z);

            for ($x = 0; $x < $tileCount; ++$x) {
                for ($y = 0; $y < $tileCount; ++$y) {
                    $this->renderTile($z, $x, $y);
                }
            }
        }
    }

    /**
     * {@inheritdoc}
     */
    public function renderTile($z, $x, $y)
    {
        $ratio = pow(2, $z) / pow(2, static::MAX_ZOOM_LEVEL);
        $offset = (static::TILE_SAFE_SIZE - static::TILE_SIZE) / 2;

        $minX = $x * static::TILE_SIZE;
        $minY = $y * static::TILE_SIZE;

        $bounds = new Bounds(
            ($minX - $offset) / $ratio,
            ($minY - $offset) / $ratio,
            ($minX + static::TILE_SIZE + $offset) / $ratio,
            ($minY + static::TILE_SIZE + $offset) / $ratio
        );

        $objects = $this->objects($z, $bounds);

        if (! $objects) {
            return null;
        }

        $tile = $this->makeTile();

        foreach ($objects as [$object, $filename]) {
            $texture = $this->texture($filename);

            if (! $texture) {
                continue;
            }

            $width = imagesx($texture);
            $height = imagesy($texture);

            imagecopy(
                $tile,
                $texture,
                (int) round($object->x * $ratio - $minX - $width / 2),
                (int) round($object->y * $ratio - $minY - $height / 2),
                0,
                0,
                $width,
                $height
            );
        }

        $png = $this->png($tile);

        $this->store("{$this->config->get('starmap.absolute_dir')}/{$z}/{$x}", "{$y}.png", $png);

        return $png;
    }

    /**
     * {@inheritdoc}
     */
    public function clear()
    {
        $this->filesystem->deleteDirectory(
            $this->config->get('starmap.absolute_dir')
        );

        // The browsers and the CDN keep the old tiles for a day.
        @file_put_contents(static::versionFile(), time());
    }

    /**
     * Get the version of the tiles.
     *
     * @return string|null
     */
    public static function version()
    {
        return @file_get_contents(static::versionFile()) ?: null;
    }

    /**
     * Get the version file.
     *
     * @return string
     */
    protected static function versionFile()
    {
        return storage_path('app/starmap-version');
    }

    /**
     * Get the objects with their texture filenames.
     *
     * @param int $z
     *
     * @return array
     */
    protected function objects($z, Bounds $bounds)
    {
        $textureDir = $this->config->get('starmap.texture_dir');
        $objects = [];

        if ($z >= static::STAR_ZOOM_LEVEL) {
            foreach (Star::inBounds($bounds)->toBase()->get(['x', 'y']) as $star) {
                $objects[] = [$star, "{$textureDir}/star/{$z}.png"];
            }
        }

        if ($z >= static::PLANET_ZOOM_LEVEL) {
            $images = Appearance::resources();

            foreach (Planet::inBounds($bounds)->toBase()->get(['x', 'y', 'size', 'resource_id']) as $planet) {
                $image = $images[$planet->resource_id] ?? $planet->resource_id;
                $objects[] = [$planet, "{$textureDir}/planet/{$image}/{$z}/{$planet->size}.png"];
            }
        }

        return $objects;
    }

    /**
     * Make a transparent tile.
     *
     * @return \GdImage
     */
    protected function makeTile()
    {
        $tile = imagecreatetruecolor(static::TILE_SIZE, static::TILE_SIZE);

        imagealphablending($tile, false);
        imagefill($tile, 0, 0, imagecolorallocatealpha($tile, 0, 0, 0, 127));
        imagealphablending($tile, true);
        imagesavealpha($tile, true);

        return $tile;
    }

    /**
     * Get the png data of a tile.
     *
     * @param \GdImage $tile
     *
     * @return string
     */
    protected function png($tile)
    {
        ob_start();
        imagepng($tile);

        return ob_get_clean();
    }

    /**
     * Store the tile. It is moved to the public path at the end, so the web
     * server never delivers a half written file.
     *
     * @param string $dir
     * @param string $filename
     * @param string $png
     */
    protected function store($dir, $filename, $png)
    {
        $this->filesystem->makeDirectory($dir, 0755, true, true);

        $temp = "{$dir}/".Str::random(16).'.tmp';

        if (@file_put_contents($temp, $png) === strlen($png)) {
            @chmod($temp, 0644);
            @rename($temp, "{$dir}/{$filename}");
        } else {
            @unlink($temp);
        }
    }

    /**
     * Get the texture.
     *
     * @param string $filename
     *
     * @return \GdImage|null
     */
    protected function texture($filename)
    {
        if (! array_key_exists($filename, $this->textures)) {
            $texture = $this->filesystem->exists($filename)
                ? @imagecreatefrompng($filename)
                : null;

            if ($texture) {
                imagepalettetotruecolor($texture);
            }

            $this->textures[$filename] = $texture;
        }

        return $this->textures[$filename];
    }
}
