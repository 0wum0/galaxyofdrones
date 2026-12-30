<?php

namespace App\Support;

use App\Models\Planet;
use App\Models\Star;
use App\Starmap\Renderer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * The app for Android shows this website, but it already has the images and
 * paints the galaxy itself.
 */
class AndroidApp
{
    /**
     * The name in the user agent, followed by the version.
     */
    const NAME = 'GalaxyOfDronesApp';

    /**
     * The first version with the payments, ads and games of Google.
     */
    const WITH_GOOGLE = 2;

    /**
     * The folders which belong to the app. They only have files for everybody.
     */
    const FOLDERS = ['css', 'fonts', 'images', 'js', 'videos', 'voice'];

    /**
     * The app does not need these files.
     */
    const SKIPPED = '~^(images/mail/|images/og-|(css|js)/(admin|screenshot)|.*\.txt$)~';

    /**
     * Get the version of the app which asks.
     *
     * @return int zero for a browser
     */
    public static function version()
    {
        return preg_match('~\b'.static::NAME.'/(\d{1,6})\b~', (string) request()->userAgent(), $match) ? (int) $match[1] : 0;
    }

    /**
     * @return bool
     */
    public static function isRequest()
    {
        return static::version() > 0;
    }

    /**
     * Was the app installed by Google Play? Then its rules for payments and
     * updates apply.
     *
     * @return bool
     */
    public static function isFromPlay()
    {
        return static::isRequest() && str_contains((string) request()->userAgent(), ' GooglePlay');
    }

    /**
     * Get the newest app on this server. The file is written together with it.
     *
     * @return array|null
     */
    public static function release()
    {
        $folder = config('game.android.folder');
        $data = json_decode((string) @file_get_contents("{$folder}/android.json"), true);
        $file = basename((string) ($data['file'] ?? ''));

        return isset($data['version_code'], $data['version_name'], $data['sha256']) && $file && is_file("{$folder}/{$file}")
            ? ['url' => asset("download/{$file}"), 'size' => filesize("{$folder}/{$file}")] + $data
            : null;
    }

    /**
     * Can everybody download the app?
     *
     * @return bool
     */
    public static function isPublic()
    {
        return config('game.android.is_enabled') && static::release();
    }

    /**
     * @return bool
     */
    public static function isOutdated()
    {
        return ! static::isFromPlay() && ($version = static::version()) && $version < (static::release()['version_code'] ?? 0);
    }

    /**
     * Get the hashes of the public files, so the app knows if its own are old.
     *
     * @return array
     */
    public static function files()
    {
        $files = [];

        foreach (static::FOLDERS as $folder) {
            foreach (is_dir(public_path($folder)) ? File::allFiles(public_path($folder)) : [] as $file) {
                $name = "{$folder}/".str_replace('\\', '/', $file->getRelativePathname());

                if (! preg_match(static::SKIPPED, $name)) {
                    $files[$name] = $file;
                }
            }
        }

        ksort($files);
        $state = md5(implode('|', array_map(fn ($file) => "{$file->getSize()}-{$file->getMTime()}", $files)).implode('|', array_keys($files)));

        return Cache::remember("android-files-{$state}", 604800, fn () => array_map(fn ($file) => md5_file($file->getPathname()), $files));
    }

    /**
     * Get everything the galaxy of the app needs.
     *
     * @return array
     */
    public static function galaxy()
    {
        $images = [];

        foreach (glob(public_path('images/galaxy/*.webp')) as $file) {
            $images[basename($file, '.webp')] = asset('images/galaxy/'.basename($file)).'?id='.md5_file($file);
        }

        return [
            'images' => $images,
            'kinds' => (object) Appearance::resources(),
            'url' => route('api_starmap_objects', [
                'v' => Renderer::version() ?: 0, 'u' => Universe::isSeason() ? Universe::SEASON : 'main',
            ]),
        ];
    }

    /**
     * Get all suns and planets, three numbers for each: x with the kind and
     * the size, y and the id. The kind of a sun is zero.
     *
     * @return string
     */
    public static function objects()
    {
        $images = Appearance::resources();
        $result = '';

        foreach (Star::query()->toBase()->get(['id', 'x', 'y']) as $star) {
            $result .= pack('V3', $star->x, $star->y, $star->id);
        }

        foreach (Planet::query()->toBase()->get(['id', 'x', 'y', 'size', 'resource_id']) as $planet) {
            $kind = min(7, max(1, (int) ($images[$planet->resource_id] ?? $planet->resource_id)));
            $result .= pack('V3', $planet->x | $kind << 20 | min(15, (int) $planet->size) << 24, $planet->y, $planet->id);
        }

        return $result;
    }
}
