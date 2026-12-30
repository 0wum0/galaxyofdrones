<?php

namespace App\Starmap;

/**
 * Only a few tiles are painted at once. A new corner of the galaxy needs
 * dozens of them, and they would take all connections of a shared server.
 */
class RenderSlot
{
    /**
     * The number of tiles that are painted at once.
     */
    const COUNT = 4;

    /**
     * How often and how long a tile waits for its turn, in microseconds.
     */
    const ATTEMPTS = 8;

    const DELAY = 50000;

    /**
     * Run the callback when it is its turn.
     *
     * @return array|null null when all slots are taken
     */
    public static function run(callable $callback)
    {
        $handle = static::acquire();

        if ($handle === null) {
            return null;
        }

        try {
            return [$callback()];
        } finally {
            if ($handle) {
                fclose($handle);
            }
        }
    }

    /**
     * Get a slot. The lock ends with the process, so it is never left behind.
     *
     * @return resource|false|null false when the server can not lock files
     */
    public static function acquire()
    {
        for ($attempt = 0; $attempt < static::ATTEMPTS; ++$attempt) {
            for ($slot = 0; $slot < static::COUNT; ++$slot) {
                $handle = @fopen(static::path($slot), 'c');

                if (! $handle) {
                    return false;
                }

                if (flock($handle, LOCK_EX | LOCK_NB)) {
                    return $handle;
                }

                fclose($handle);
            }

            usleep(static::DELAY);
        }

        return null;
    }

    /**
     * @return string
     */
    protected static function path($slot)
    {
        return storage_path("framework/cache/tile-{$slot}.lock");
    }
}
