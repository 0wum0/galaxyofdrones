<?php

namespace App\Models\Queries;

trait FindByType
{
    /**
     * Find the first one of the type.
     *
     * @param int   $type
     * @param array $columns
     *
     * @return static
     */
    public static function findByType($type, $columns = ['*'])
    {
        return static::where('type', $type)->orderBy('id')->first($columns);
    }
}
