<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CollectionRun extends Model
{
    use HasFactory;

    protected $fillable = [
        'collection_target_id',
        'source_type',
        'status',
        'external_run_id',
        'items_found',
        'items_saved',
        'items_duplicate',
        'started_at',
        'finished_at',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'items_found' => 'integer',
            'items_saved' => 'integer',
            'items_duplicate' => 'integer',
        ];
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(CollectionTarget::class, 'collection_target_id');
    }
}
