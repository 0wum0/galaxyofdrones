<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An article of the galactic newspaper.
 */
class News extends Model
{
    const UPDATED_AT = null;

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at',
    ];

    /**
     * {@inheritdoc}
     */
    protected $table = 'news';

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'data' => 'array',
    ];

    /**
     * Get the title.
     *
     * @return string
     */
    public function getTitleAttribute()
    {
        return $this->text('title');
    }

    /**
     * Get the body.
     *
     * @return string
     */
    public function getBodyAttribute()
    {
        return $this->text('body');
    }

    /**
     * Get one of the texts. An article always keeps its own one.
     *
     * @return string
     */
    protected function text($part)
    {
        $texts = (array) trans("messages.news.types.{$this->type}.{$part}");
        $values = [];

        foreach ($this->data as $key => $value) {
            // Some values depend on the language of the reader.
            $values[":{$key}"] = is_array($value)
                ? trans($value[0])
                : (is_int($value) ? number_format($value, 0, ',', app()->getLocale() === 'de' ? '.' : ',') : $value);
        }

        return strtr((string) $texts[$this->id % count($texts)], $values);
    }
}
