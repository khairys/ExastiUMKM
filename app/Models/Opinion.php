<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Opinion extends Model
{
    use HasFactory;

    protected $fillable = [
        'collection_target_id',
        'source_id',
        'source_type',
        'external_id',
        'source_parent_id',
        'author_name',
        'content',
        'rating',
        'published_at',
        'collected_at',
        'sentiment',
        'relevance_status',
        'relevance_score',
        'relevance_method',
        'relevance_reason',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'published_at' => 'datetime',
            'collected_at' => 'datetime',
            'relevance_score' => 'integer',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Opinion $opinion) {
            if ($opinion->source_type === 'google_maps' && empty($opinion->relevance_status)) {
                $opinion->relevance_status = 'relevant';
                $opinion->relevance_method = $opinion->relevance_method ?: 'source_native';
                $opinion->relevance_reason = $opinion->relevance_reason ?: 'google_maps_review';
            }
            if (empty($opinion->relevance_status)) {
                $opinion->relevance_status = 'pending';
            }
        });
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(CollectionTarget::class, 'collection_target_id');
    }
}
