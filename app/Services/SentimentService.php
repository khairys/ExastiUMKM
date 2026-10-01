<?php

namespace App\Services;

use App\Models\Opinion;
use Illuminate\Support\Collection;

class SentimentService
{
    protected array $positiveWords = [
        'enak', 'mantap', 'nikmat', 'bagus', 'suka', 'nyaman', 'ramah', 'murah', 'bersih',
        'asik', 'asik', 'rekomendasi', 'puas', 'terbaik', 'keren', 'juara', 'lezat', 'wangi',
        'cozy', 'mantul', 'cepat', 'oke', 'istimewa', 'langganan', 'hebat', 'adem', 'estetik',
        'lezat', 'top', 'worth', 'segar', 'luas', 'rapi', 'bintang', 'cinta', 'favorit'
    ];

    protected array $negativeWords = [
        'jelek', 'buruk', 'mahal', 'lambat', 'kotor', 'kecewa', 'pahit', 'basi', 'bau',
        'kasar', 'judes', 'panas', 'sempit', 'parah', 'nyesel', 'rugi', 'kapok', 'bohong',
        'kurang', 'hancur', 'lama', 'antri', 'berisik', 'zonk', 'hambar', 'tengik', 'rusak',
        'cuek', 'parah', 'payah'
    ];

    /**
     * Analyze sentiment for a single opinion
     *
     * @param string $content
     * @param int|null $rating
     * @return string 'positive' | 'neutral' | 'negative'
     */
    public function analyze(string $content, ?int $rating = null): string
    {
        $text = strtolower($content);

        // Check for negation prefixes
        $hasNegatedPositive = (bool)preg_match('/\b(tidak|bukan|gak|ga|nggak|kurang)\s+(enak|bagus|nyaman|ramah|murah|bersih|puas|cepat|oke)\b/i', $text);
        
        // Count word occurrences
        $posCount = 0;
        foreach ($this->positiveWords as $word) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/i', $text)) {
                $posCount++;
            }
        }

        $negCount = 0;
        foreach ($this->negativeWords as $word) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/i', $text)) {
                $negCount++;
            }
        }

        if ($hasNegatedPositive) {
            $negCount += 2;
        }

        // If rating is provided (Google Maps)
        if ($rating !== null) {
            if ($rating >= 4) {
                // High rating, unless explicitly full of negative words
                return ($negCount > $posCount + 1) ? 'negative' : 'positive';
            } elseif ($rating <= 2) {
                // Low rating, unless explicitly positive
                return ($posCount > $negCount + 1) ? 'positive' : 'negative';
            } else {
                // Rating 3 is neutral baseline
                if ($posCount > $negCount) return 'positive';
                if ($negCount > $posCount) return 'negative';
                return 'neutral';
            }
        }

        // For unrated sources (YouTube)
        if ($posCount > $negCount) {
            return 'positive';
        } elseif ($negCount > $posCount) {
            return 'negative';
        }

        return 'neutral';
    }

    /**
     * Process all opinions or only those with NULL sentiment
     *
     * @param bool $onlyUnprocessed
     * @return int count of opinions analyzed
     */
    public function processBatch(bool $onlyUnprocessed = false): int
    {
        $query = Opinion::query()->where('relevance_status', 'relevant');
        if ($onlyUnprocessed) {
            $query->whereNull('sentiment');
        }

        $count = 0;
        $query->chunkById(100, function (Collection $opinions) use (&$count) {
            foreach ($opinions as $opinion) {
                $sentiment = $this->analyze($opinion->content, $opinion->rating);
                $opinion->update(['sentiment' => $sentiment]);
                $count++;
            }
        });

        return $count;
    }
}
