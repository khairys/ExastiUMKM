<?php

namespace App\Services;

use App\Models\Opinion;
use Illuminate\Support\Collection;

class RelevanceService
{
    /**
     * Terms indicating discussion about the creator, filming, gear, or channel.
     *
     * @var array<int, string>
     */
    protected array $creatorTerms = [
        'kamera',
        'kameranya',
        'mic',
        'audio',
        'lighting',
        'creator',
        'youtuber',
        'channel',
        'channelnya',
        'host',
        'baju',
        'kaos',
        'rambut',
    ];

    /**
     * Terms indicating discussion about video production or editing.
     *
     * @var array<int, string>
     */
    protected array $videoTerms = [
        'editing',
        'edit',
        'editor',
        'video',
        'videonya',
        'thumbnail',
        'thumbnailnya',
        'subscribe',
        'konten',
        'kontennya',
        'opening',
        'cinematic',
        'vlog',
        'soundtrack',
        'backsound',
        'intro',
    ];

    /**
     * Generic internet chatter terms.
     *
     * @var array<int, string>
     */
    protected array $genericTerms = [
        'wkwk',
        'wkwkwk',
        'haha',
        'hahaha',
        'hehe',
        'hehehe',
        'first',
        'pertama',
        'hadir',
        'nyimak',
        'absen',
        'siapa yang nonton',
        'yang dari',
        'salam dari',
        'nitip sendal',
        'gas',
        'mantap bang',
    ];

    /**
     * Words indicating food, product, service, or business attributes.
     *
     * @var array<int, string>
     */
    protected array $attributeTerms = [
        'enak',
        'lezat',
        'gurih',
        'manis',
        'asin',
        'pedas',
        'porsi',
        'harga',
        'harganya',
        'mahal',
        'murah',
        'rasa',
        'rasanya',
        'tekstur',
        'topping',
        'antri',
        'antrian',
        'pelayanan',
        'beli',
        'jual',
        'tempat',
        'lokasi',
        'rekomendasi',
        'menu',
        'pesan',
        'warung',
        'toko',
        'cabang',
        'bersih',
        'kotor',
        'kecewa',
        'mantap',
        'puas',
        'nagih',
        'bumbu',
        'resep',
        'bau',
        'dingin',
        'hangat',
        'panas',
        'empuk',
        'alot',
        'gosong',
        'kering',
        'basah',
        'juicy',
        'pelit',
    ];

    /**
     * Classify comment relevance based on target keyword and video context.
     *
     * @return array{
     *     status: string,
     *     score: int,
     *     method: string,
     *     reason: string
     * }
     */
    public function classify(
        string $content,
        string $keyword,
        ?string $location = null,
        ?string $videoTitle = null,
        ?string $videoDescription = null
    ): array {
        $normalizedContent = $this->normalizeText($content);
        $normalizedKeyword = $this->normalizeText($keyword);
        $tokens = $this->tokenize($normalizedContent);

        if (empty($tokens)) {
            return [
                'status' => 'irrelevant',
                'score' => -1,
                'method' => 'rule_based',
                'reason' => 'generic_comment',
            ];
        }

        $score = 0;
        $keywordMatched = false;
        $matchedKeywordTokens = 0;

        // 1. Keyword Matching (direct phrase or token matching)
        if ($normalizedKeyword !== '' && str_contains($normalizedContent, $normalizedKeyword)) {
            $score += 4;
            $keywordMatched = true;
        } else {
            $keywordTokens = $this->tokenize($normalizedKeyword);
            foreach ($keywordTokens as $kwToken) {
                if (strlen($kwToken) < 3) {
                    continue;
                }
                foreach ($tokens as $token) {
                    // Match exact or prefix (e.g., martabak -> martabaknya)
                    if ($token === $kwToken || str_starts_with($token, $kwToken)) {
                        $matchedKeywordTokens++;
                        break;
                    }
                }
            }

            if ($matchedKeywordTokens > 0) {
                $score += min(4, $matchedKeywordTokens * 2);
                $keywordMatched = true;
            }
        }

        // 2. Product Attributes Matching
        $matchedAttributes = 0;
        foreach ($this->attributeTerms as $attr) {
            foreach ($tokens as $token) {
                if ($token === $attr || str_starts_with($token, $attr)) {
                    $matchedAttributes++;
                    break;
                }
            }
        }

        if ($matchedAttributes > 0) {
            if ($keywordMatched) {
                $score += min(4, $matchedAttributes * 2);
            } else {
                // If no keyword match, attributes alone can at most yield 2 points (Section 44 & 113)
                $score += min(2, $matchedAttributes);
            }
        }

        // 3. Video Context & Location Matching
        if ($videoTitle) {
            $normalizedTitle = $this->normalizeText($videoTitle);
            $titleTokens = array_filter($this->tokenize($normalizedTitle), fn ($t) => strlen($t) > 3 && !in_array($t, $this->videoTerms, true));
            $contextMatches = 0;
            foreach ($titleTokens as $titleToken) {
                if (in_array($titleToken, $tokens, true)) {
                    $contextMatches++;
                }
            }
            if ($contextMatches > 0) {
                $score += min(2, $contextMatches);
            }
        }

        if ($location) {
            $normalizedLocation = $this->normalizeText($location);
            if ($normalizedLocation !== '' && str_contains($normalizedContent, $normalizedLocation)) {
                $score += 1;
            }
        }

        // 4. Creator / Video / Generic Penalties
        $creatorMatches = 0;
        foreach ($this->creatorTerms as $term) {
            foreach ($tokens as $token) {
                if ($token === $term || str_starts_with($token, $term)) {
                    $creatorMatches++;
                    break;
                }
            }
        }

        $videoMatches = 0;
        foreach ($this->videoTerms as $term) {
            foreach ($tokens as $token) {
                if ($token === $term || str_starts_with($token, $term)) {
                    $videoMatches++;
                    break;
                }
            }
        }

        $genericMatches = 0;
        foreach ($this->genericTerms as $term) {
            if (str_contains($normalizedContent, $term)) {
                $genericMatches++;
            }
        }

        if ($creatorMatches > 0) {
            $score -= $keywordMatched ? 2 * $creatorMatches : 4 * $creatorMatches;
        }

        if ($videoMatches > 0) {
            $score -= $keywordMatched ? 2 * $videoMatches : 4 * $videoMatches;
        }

        if ($genericMatches > 0) {
            $score -= 2 * $genericMatches;
        }

        // Penalty for short comment without keyword or attributes
        if (!$keywordMatched && $matchedAttributes === 0 && count($tokens) <= 3) {
            $score -= 1;
        }

        // 5. Evaluate Threshold
        $relevantThreshold = (int) config('collection.relevance.relevant_threshold', 3);
        $uncertainThreshold = (int) config('collection.relevance.uncertain_threshold', 1);

        if ($score >= $relevantThreshold) {
            $status = 'relevant';
        } elseif ($score >= $uncertainThreshold) {
            $status = 'uncertain';
        } else {
            $status = 'irrelevant';
        }

        // 6. Determine Reason Code
        if ($score <= 0) {
            if ($creatorMatches > 0 && $creatorMatches >= $videoMatches) {
                $reason = 'creator_only';
            } elseif ($videoMatches > 0) {
                $reason = 'video_only';
            } elseif ($genericMatches > 0) {
                $reason = 'generic_comment';
            } else {
                $reason = 'generic_comment';
            }
        } elseif ($status === 'relevant') {
            $reason = $keywordMatched ? 'keyword_match' : 'context_match';
        } else {
            // uncertain
            $reason = $matchedAttributes > 0 ? 'attribute_match' : 'ambiguous';
        }

        return [
            'status' => $status,
            'score' => $score,
            'method' => 'rule_based',
            'reason' => $reason,
        ];
    }

    /**
     * Reprocess relevance classification for existing opinions.
     *
     * @param int|null $limit
     * @param bool $forceAll If true, reprocess all youtube opinions, otherwise only pending/null.
     * @return int Number of opinions reprocessed.
     */
    public function reprocessOpinions(?int $limit = null, bool $forceAll = false): int
    {
        $query = Opinion::with('source')
            ->where('source_type', 'youtube');

        if (!$forceAll) {
            $query->where(function ($q) {
                $q->whereNull('relevance_status')
                    ->orWhere('relevance_status', 'pending');
            });
        }

        if ($limit) {
            $query->limit($limit);
        }

        $opinions = $query->get();
        $count = 0;

        foreach ($opinions as $opinion) {
            $videoTitle = $opinion->source?->title;
            $videoDesc = $opinion->source?->metadata['description'] ?? null;
            $keyword = $opinion->metadata['target_keyword'] ?? '';
            $location = $opinion->metadata['target_location'] ?? null;

            $classification = $this->classify(
                $opinion->content ?? '',
                $keyword,
                $location,
                $videoTitle,
                $videoDesc
            );

            $opinion->update([
                'relevance_status' => $classification['status'],
                'relevance_score' => $classification['score'],
                'relevance_method' => $classification['method'],
                'relevance_reason' => $classification['reason'],
            ]);

            $count++;
        }

        return $count;
    }

    /**
     * Normalize string to lowercase and remove punctuation.
     */
    public function normalizeText(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        // Replace punctuation with space
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text) ?? $text;
        // Normalize whitespace
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * Tokenize string into array of words.
     *
     * @return array<int, string>
     */
    public function tokenize(string $text): array
    {
        if (trim($text) === '') {
            return [];
        }

        return array_values(array_filter(explode(' ', $text), fn ($t) => $t !== ''));
    }
}
