<?php

namespace App\Admin;

use App\Admin\Sections\Activity;
use App\Admin\Sections\Ads;
use App\Admin\Sections\Content;
use App\Admin\Sections\Forum;
use App\Admin\Sections\Galaxy;
use App\Admin\Sections\Logs;
use App\Admin\Sections\Players;
use App\Admin\Sections\Seasons;
use App\Admin\Sections\Tournaments;

class Sections
{
    /**
     * The sections.
     *
     * @var array|null
     */
    protected static $sections;

    /**
     * Get all sections.
     *
     * @return Section[]
     */
    public static function all()
    {
        if (static::$sections === null) {
            static::$sections = [];

            foreach ([Players::class, Content::class, Galaxy::class, Seasons::class, Tournaments::class, Activity::class, Forum::class, Ads::class, Logs::class] as $group) {
                foreach ($group::sections() as $section) {
                    static::$sections[$section->key] = $section;
                }
            }
        }

        return static::$sections;
    }

    /**
     * Get the section.
     *
     * @return Section
     */
    public static function get($key)
    {
        abort_unless(isset(static::all()[$key]), 404);

        return static::all()[$key];
    }

    /**
     * Get the sections by the group.
     *
     * @return array
     */
    public static function groups()
    {
        $groups = [];

        foreach (static::all() as $section) {
            $groups[$section->group][] = $section;
        }

        return $groups;
    }
}
