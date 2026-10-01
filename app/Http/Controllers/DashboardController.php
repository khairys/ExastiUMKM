<?php

namespace App\Http\Controllers;

use App\Models\CollectionRun;
use App\Models\CollectionTarget;
use App\Models\Opinion;
use App\Services\CollectionService;
use App\Services\IndicatorService;
use App\Services\SentimentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        protected CollectionService $collectionService,
        protected IndicatorService $indicatorService,
        protected SentimentService $sentimentService
    ) {}

    /**
     * Main dashboard view: Form + Indicators + Opinion Feed
     */
    public function index(Request $request): View
    {
        $selectedSource = $request->query('source', 'all');
        $selectedSentiment = $request->query('sentiment', 'all');
        $searchKeyword = $request->query('q', '');

        $query = Opinion::with('source');

        if ($selectedSource !== 'all' && in_array($selectedSource, ['google_maps', 'youtube'])) {
            $query->where('source_type', $selectedSource);
        }

        if ($selectedSentiment !== 'all' && in_array($selectedSentiment, ['positive', 'neutral', 'negative'])) {
            $query->where('sentiment', $selectedSentiment);
        }

        if (!empty($searchKeyword)) {
            $query->where(function ($q) use ($searchKeyword) {
                $q->where('content', 'like', "%{$searchKeyword}%")
                  ->orWhere('author_name', 'like', "%{$searchKeyword}%");
            });
        }

        $opinions = $query->orderByRaw('COALESCE(published_at, created_at) DESC')->paginate(20)->withQueryString();

        $indicators = $this->indicatorService->getIndicators();
        $recentRuns = CollectionRun::with('target')->latest()->take(6)->get();
        $targets = CollectionTarget::latest()->take(5)->get();

        return view('dashboard', [
            'opinions' => $opinions,
            'indicators' => $indicators,
            'recentRuns' => $recentRuns,
            'targets' => $targets,
            'selectedSource' => $selectedSource,
            'selectedSentiment' => $selectedSentiment,
            'searchKeyword' => $searchKeyword,
        ]);
    }

    /**
     * Start a new collection run
     */
    public function collect(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'keyword' => 'required|string|max:255',
            'location' => 'nullable|string|max:255',
            'sources' => 'nullable|array',
            'sources.*' => 'in:google_maps,youtube',
            'max_items' => 'nullable|integer|min:1|max:5',
            'max_opinions' => 'nullable|integer|min:1|max:20',
        ]);

        $target = CollectionTarget::firstOrCreate([
            'keyword' => trim($validated['keyword']),
            'location' => !empty($validated['location']) ? trim($validated['location']) : null,
        ]);

        $sourcesToRun = $validated['sources'] ?? ['google_maps', 'youtube'];
        $maxItems = (int)($validated['max_items'] ?? 2);
        $maxOpinions = (int)($validated['max_opinions'] ?? 5);

        $summary = [];

        foreach ($sourcesToRun as $sourceType) {
            $run = $this->collectionService->execute($target, $sourceType, [
                'max_items' => $maxItems,
                'max_opinions' => $maxOpinions,
            ]);

            $sourceLabel = $sourceType === 'google_maps' ? 'Google Maps' : 'YouTube';
            if ($run->status === 'success') {
                $summary[] = "{$sourceLabel}: {$run->items_saved} baru, {$run->items_duplicate} duplikat";
            } else {
                $summary[] = "{$sourceLabel} Gagal: " . substr($run->error_message ?? 'Error tidak diketahui', 0, 80);
            }
        }

        // Process sentiment on collected opinions
        $analyzedCount = $this->sentimentService->processBatch(onlyUnprocessed: true);
        if ($analyzedCount > 0) {
            $summary[] = "{$analyzedCount} opini dianalisis sentimennya";
        }

        return redirect()->route('dashboard')->with('success', 'Pengumpulan data selesai! ' . implode(' | ', $summary));
    }

    /**
     * Reprocess sentiment on all existing opinions
     */
    public function reprocessSentiment(): RedirectResponse
    {
        $processed = $this->sentimentService->processBatch(onlyUnprocessed: false);
        return redirect()->route('dashboard')->with('success', "Sentimen berhasil diproses ulang untuk {$processed} opini.");
    }
}
