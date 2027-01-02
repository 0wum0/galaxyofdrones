<?php

namespace App\Support;

use App\Models\Building;
use App\Models\Resource;
use App\Models\Unit;

/**
 * The images of the original buildings, resources and units have the same
 * number as the id. The new ones use one of these images.
 */
class Appearance
{
    /**
     * The count of the images.
     *
     * @var array
     */
    const COUNTS = [
        'building' => 18,
        'resource' => 7,
        'unit' => 19,
    ];

    /**
     * The originals use the image with their id, the later ones know their image.
     *
     * @var array
     */
    const ORIGINALS = [
        'building' => 10,
        'resource' => 7,
        'unit' => 8,
    ];

    /**
     * The images by the type of the building or unit.
     *
     * @var array
     */
    const DEFAULTS = [
        'building' => [1, 2, 3, 5, 7, 8, 6, 9, 15],
        'unit' => [1, 2, 3, 7, 8, 9, 13],
        'resource' => [],
    ];

    /**
     * Get the images which are different from the id.
     *
     * @return array
     */
    public static function map()
    {
        return [
            'building' => static::images('building', Building::query()->toBase()->get(['id', 'type', 'sprite_id'])),
            'resource' => static::images('resource', Resource::query()->toBase()->get(['id', 'sprite_id'])),
            'unit' => static::images('unit', Unit::query()->toBase()->get(['id', 'type', 'sprite_id'])),
        ];
    }

    /**
     * Get the images of the resources.
     *
     * @return array
     */
    public static function resources()
    {
        return (array) static::images('resource', Resource::query()->toBase()->get(['id', 'sprite_id']));
    }

    /**
     * Get the image.
     *
     * @return int
     */
    public static function image($name, $item)
    {
        $count = static::COUNTS[$name];

        if (! empty($item->sprite_id) && $item->sprite_id <= $count) {
            return (int) $item->sprite_id;
        }

        if ($item->id <= static::ORIGINALS[$name]) {
            return (int) $item->id;
        }

        return static::DEFAULTS[$name][$item->type ?? -1] ?? 1;
    }

    /**
     * Get the images as an object, an empty array would be a list in json.
     *
     * @return object
     */
    protected static function images($name, $items)
    {
        $images = [];

        foreach ($items as $item) {
            $image = static::image($name, $item);

            if ($image !== (int) $item->id) {
                $images[$item->id] = $image;
            }
        }

        return (object) $images;
    }
}
