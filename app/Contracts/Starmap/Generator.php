<?php

namespace App\Contracts\Starmap;

interface Generator
{
    /**
     * Generate.
     */
    public function generate();

    /**
     * Generate at most the given number of missing objects.
     *
     * @param int $limit
     *
     * @throws \Exception|\Throwable
     *
     * @return bool true, if the starmap is complete
     */
    public function advance($limit);

    /**
     * Get the number of generated objects.
     *
     * @return int
     */
    public function count();

    /**
     * Get the number of objects of a complete starmap.
     *
     * @return int
     */
    public function total();
}
