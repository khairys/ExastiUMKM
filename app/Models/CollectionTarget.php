<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CollectionTarget extends Model
{
    use HasFactory;

    protected $fillable = [
        'keyword',
        'location',
    ];

    public function runs(): HasMany
    {
        return $this->hasMany(CollectionRun::class);
    }
}
