<?php

namespace App\Services;

use App\Models\Opinion;
use Illuminate\Support\Facades\DB;

class IndicatorService
{
    protected array $stopWords = [
        'dan', 'yang', 'di', 'ke', 'dari', 'ini', 'itu', 'untuk', 'dengan', 'ada',
        'adalah', 'pada', 'juga', 'saya', 'aku', 'kami', 'kita', 'kamu', 'mereka',
        'dia', 'bisa', 'akan', 'sudah', 'lagi', 'karena', 'kalau', 'tapi', 'namun',
        'jadi', 'buat', 'sama', 'mau', 'saja', 'aja', 'ya', 'sih', 'lah', 'deh',
        'dong', 'kok', 'banget', 'banyak', 'sangat', 'agak', 'lebih', 'paling',
        'mas', 'mbak', 'kak', 'pak', 'bu', 'om', 'tante', 'bang', 'kakak', 'adik',
        'nya', 'pun', 'oleh', 'tentang', 'seperti', 'bila', 'ketika', 'saat', 'para',
        'anda', 'bukan', 'tidak', 'gak', 'ga', 'nggak', 'atau', 'dalam', 'atas', 'bawah'
    ];

    /**
     * Compute all basic indicators exclusively on relevant opinions, optionally scoped to a target.
     *
     * @param int|null $targetId
     * @return array
     */
    public function getIndicators(?int $targetId = null): array
    {
        $base = Opinion::where('relevance_status', 'relevant');
        if ($targetId) {
            $base->where('collection_target_id', $targetId);
        }

        $totalOpinions = (clone $base)->count();
        $gmapsOpinions = (clone $base)->where('source_type', 'google_maps')->count();
        $youtubeOpinions = (clone $base)->where('source_type', 'youtube')->count();

        $positive = (clone $base)->where('sentiment', 'positive')->count();
        $neutral = (clone $base)->where('sentiment', 'neutral')->count();
        $negative = (clone $base)->where('sentiment', 'negative')->count();
        $unclassified = (clone $base)->whereNull('sentiment')->count();

        $topKeywords = $this->getFrequentKeywords(8, $targetId);

        return [
            'total_opinions' => $totalOpinions,
            'google_maps_opinions' => $gmapsOpinions,
            'youtube_opinions' => $youtubeOpinions,
            'positive_opinions' => $positive,
            'neutral_opinions' => $neutral,
            'negative_opinions' => $negative,
            'unclassified_opinions' => $unclassified,
            'top_keywords' => $topKeywords,
        ];
    }

    /**
     * Extract frequent keywords exclusively from relevant opinions, optionally scoped to a target.
     *
     * @param int $limit
     * @param int|null $targetId
     * @return array array of ['word' => string, 'count' => int]
     */
    public function getFrequentKeywords(int $limit = 8, ?int $targetId = null): array
    {
        $query = Opinion::where('relevance_status', 'relevant');
        if ($targetId) {
            $query->where('collection_target_id', $targetId);
        }

        $contents = $query->pluck('content');
        if ($contents->isEmpty()) {
            return [];
        }

        $wordCounts = [];
        foreach ($contents as $text) {
            // Clean punctuation and lowercase
            $cleaned = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', strtolower($text));
            $words = preg_split('/\s+/', $cleaned, -1, PREG_SPLIT_NO_EMPTY);

            foreach ($words as $word) {
                if (mb_strlen($word) < 3) {
                    continue;
                }
                if (in_array($word, $this->stopWords, true)) {
                    continue;
                }

                $wordCounts[$word] = ($wordCounts[$word] ?? 0) + 1;
            }
        }

        arsort($wordCounts);

        $result = [];
        $i = 0;
        foreach ($wordCounts as $word => $count) {
            $result[] = ['word' => $word, 'count' => $count];
            $i++;
            if ($i >= $limit) {
                break;
            }
        }

        return $result;
    }
}
