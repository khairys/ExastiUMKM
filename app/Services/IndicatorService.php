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
     * Compute all basic indicators
     *
     * @return array
     */
    public function getIndicators(): array
    {
        $totalOpinions = Opinion::count();
        $gmapsOpinions = Opinion::where('source_type', 'google_maps')->count();
        $youtubeOpinions = Opinion::where('source_type', 'youtube')->count();

        $positive = Opinion::where('sentiment', 'positive')->count();
        $neutral = Opinion::where('sentiment', 'neutral')->count();
        $negative = Opinion::where('sentiment', 'negative')->count();
        $unclassified = Opinion::whereNull('sentiment')->count();

        $topKeywords = $this->getFrequentKeywords(8);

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
     * Extract frequent keywords from opinion contents
     *
     * @param int $limit
     * @return array array of ['word' => string, 'count' => int]
     */
    public function getFrequentKeywords(int $limit = 8): array
    {
        $contents = Opinion::pluck('content');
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
                if (in_array($word, $this->stopWords)) {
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
