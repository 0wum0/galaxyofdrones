<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TitanScore extends Model
{
    use Relations\BelongsToUser;

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at', 'updated_at',
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'damage' => 'int',
    ];

    public function titan()
    {
        return $this->belongsTo(Titan::class);
    }
}
