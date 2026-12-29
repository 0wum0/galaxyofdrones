<?php

namespace App\Game;

use App\Models\Alliance;
use App\Models\User;
use App\Support\Universe;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The pictures of the players and the logos of the alliances. They are one of
 * the game or an own one. An own one is always painted again by the server, so
 * nothing hidden in the file is kept.
 */
class PictureManager
{
    const AVATARS = ['avatar-pilot', 'avatar-captain', 'avatar-alien', 'avatar-robot', 'avatar-reptile', 'avatar-squid', 'avatar-engineer', 'avatar-drone'];

    const LOGOS = ['emblem-phoenix', 'emblem-wolf', 'emblem-dragon', 'emblem-star', 'emblem-crown', 'emblem-hydra', 'emblem-swords', 'emblem-rocket'];

    const DEFAULT_LOGO = 'emblem-star';

    const SIZE = 256;

    /**
     * The days without an own picture after the team has removed one.
     */
    const PAUSE_DAYS = 30;

    /**
     * Get the address of the picture.
     *
     * @return string|null
     */
    public static function url($picture)
    {
        if (! $picture) {
            return null;
        }

        return str_starts_with($picture, 'own-')
            ? route('picture', $picture)
            : NewsManager::image($picture);
    }

    /**
     * Get the pictures of the game.
     *
     * @return array
     */
    public static function presets(array $names)
    {
        return array_map(fn ($name) => ['name' => $name, 'image' => NewsManager::image($name)], $names);
    }

    /**
     * Get the file of an own picture.
     *
     * @return string
     */
    public static function path($picture)
    {
        return storage_path("app/pictures/{$picture}.jpg");
    }

    /**
     * Change the picture of a player or the logo of an alliance.
     *
     * @param UploadedFile|string|null $picture an own file, the name of a picture of the game or nothing
     */
    public function change(User|Alliance $owner, $picture)
    {
        $column = $this->column($owner);
        $names = $owner instanceof User ? static::AVATARS : static::LOGOS;

        if ($picture instanceof UploadedFile) {
            if (! config('game.picture.can_upload') || Cache::has($this->key($owner))) {
                $this->fail('locked');
            }

            $picture = $this->store($picture);
        } elseif (! in_array($picture, $names, true)) {
            $picture = null;
        }

        $old = $owner->{$column};
        $owner->update([$column => $picture]);
        $this->forget($old);
    }

    /**
     * The team takes the picture away.
     */
    public function reset(User|Alliance $owner)
    {
        $this->change($owner, null);

        Cache::put($this->key($owner), 1, static::PAUSE_DAYS * 86400);
    }

    /**
     * Delete the file of an own picture.
     */
    public function forget($picture)
    {
        if ($picture && preg_match('/^own-[a-z0-9]{32}$/', $picture)) {
            @unlink(static::path($picture));
        }
    }

    /**
     * Paint the file again as a small square.
     *
     * @return string the name of the picture
     */
    protected function store(UploadedFile $file)
    {
        // A small file can still need a lot of memory.
        [$width, $height] = @getimagesize($file->getPathname()) ?: [0, 0];

        if ($width < 32 || $height < 32 || $width * $height > 16000000) {
            $this->fail('size');
        }

        $source = @imagecreatefromstring((string) file_get_contents($file->getPathname()));

        if (! $source) {
            $this->fail('file');
        }

        $length = min($width, $height);
        $image = imagecreatetruecolor(static::SIZE, static::SIZE);

        // Transparent parts get the color of the windows.
        imagefill($image, 0, 0, imagecolorallocate($image, 17, 25, 37));
        imagecopyresampled(
            $image, $source, 0, 0, intdiv($width - $length, 2), intdiv($height - $length, 2),
            static::SIZE, static::SIZE, $length, $length
        );

        $name = 'own-'.strtolower(Str::random(32));
        $path = static::path($name);

        if (! is_dir(dirname($path))) {
            @mkdir(dirname($path), 0755, true);
        }

        if (! imagejpeg($image, $path, 85)) {
            $this->fail('file');
        }

        return $name;
    }

    protected function column($owner)
    {
        return $owner instanceof User ? 'avatar' : 'logo';
    }

    protected function key($owner)
    {
        $type = $this->column($owner);

        return "picture-locked-{$type}-".($owner instanceof Alliance && Universe::isSeason() ? 'season-' : '').$owner->id;
    }

    protected function fail($error)
    {
        throw ValidationException::withMessages(['picture' => trans("messages.picture.error.{$error}")]);
    }
}
