<?php

namespace App\Auth;

use App\Support\Universe;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class AppUserProvider extends EloquentUserProvider
{
    /**
     * {@inheritdoc}
     *
     * The administrator is always the one of the main game.
     */
    public function retrieveById($identifier)
    {
        return Universe::isSeason() && request()->is('admin', 'admin/*')
            ? Universe::inMain(fn () => parent::retrieveById($identifier))
            : parent::retrieveById($identifier);
    }

    /**
     * {@inheritdoc}
     */
    public function retrieveByToken($identifier, $token)
    {
        return Universe::isSeason() && request()->is('admin', 'admin/*')
            ? Universe::inMain(fn () => parent::retrieveByToken($identifier, $token))
            : parent::retrieveByToken($identifier, $token);
    }

    /**
     * {@inheritdoc}
     */
    public function retrieveByCredentials(array $credentials)
    {
        $credentials = array_filter(
            $credentials, fn ($key) => ! Str::contains($key, 'password'), ARRAY_FILTER_USE_KEY
        );

        if (empty($credentials)) {
            return;
        }

        $query = $this->newModelQuery();

        if (! empty($credentials['username_or_email'])) {
            $query->where(function (Builder $query) use ($credentials) {
                $query->where('username', $credentials['username_or_email'])
                    ->orWhere('email', $credentials['username_or_email']);
            });
        }

        foreach ($credentials as $key => $value) {
            if (Str::contains($key, ['username_or_email', 'is_enabled'])) {
                continue;
            }

            if (is_array($value) || $value instanceof Arrayable) {
                $query->whereIn($key, $value);
            } else {
                $query->where($key, $value);
            }
        }

        return $query->first();
    }

    /**
     * {@inheritdoc}
     */
    protected function newModelQuery($model = null)
    {
        $query = ($model ?: $this->createModel())->newQuery();

        $query->where('is_enabled', true);

        return $query;
    }
}
