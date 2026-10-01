<?php

namespace App\Http\Controllers;

use App\Models\CollectionRun;
use App\Models\CollectionTarget;
use App\Models\Opinion;
use App\Services\CollectionService;
use App\Services\IndicatorService;
use App\Services\RelevanceService;
use App\Services\SentimentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        protected CollectionService $collectionService,
        protected IndicatorService $indicatorService,
        protected SentimentService $sentimentService,
        protected RelevanceService $relevanceService
    ) {}

    /**
     * Main dashboard view: Form + Indicators + Relevant Opinion Feed (RF-10.10)
     */
    public function index(Request $request): View
    {
        $selectedSource = $request->query('source', 'all');
        $selectedSentiment = $request->query('sentiment', 'all');
        $searchKeyword = $request->query('q', '');

        // Feed only includes relevant opinions as defined in RF-10.10 (Section 51 & 80)
        $query = Opinion::with('source')
            ->where('relevance_status', 'relevant');

        if ($selectedSource !== 'all' && in_array($selectedSource, ['google_maps', 'youtube'], true)) {
            $query->where('source_type', $selectedSource);
        }

        if ($selectedSentiment !== 'all' && in_array($selectedSentiment, ['positive', 'neutral', 'negative'], true)) {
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
     * Dispatch a new async collection run (RF-10.1 & RF-10.4)
     */
    public function collect(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'keyword' => 'required|string|max:255',
            'location' => 'nullable|string|max:255',
            'sources' => 'nullable|array',
            'sources.*' => 'in:google_maps,youtube',
            'max_items' => 'nullable|integer|min:1|max:10',
            'max_opinions' => 'nullable|integer|min:1|max:50',
        ]);

        $target = CollectionTarget::firstOrCreate([
            'keyword' => trim($validated['keyword']),
            'location' => !empty($validated['location']) ? trim($validated['location']) : null,
        ]);

        $sourcesToRun = $validated['sources'] ?? ['google_maps', 'youtube'];
        $maxItems = (int) ($validated['max_items'] ?? config('collection.defaults.max_items', 2));
        $maxOpinions = (int) ($validated['max_opinions'] ?? config('collection.defaults.max_opinions', 5));

        $runs = [];
        foreach ($sourcesToRun as $sourceType) {
            $run = $this->collectionService->queueRun($target, $sourceType, [
                'max_items' => $maxItems,
                'max_opinions' => $maxOpinions,
            ]);
            $runs[] = $run;
        }

        if ($request->expectsJson() || $request->wantsJson() || $request->ajax()) {
            return response()->json([
                'message' => 'Collection berhasil dimasukkan ke queue.',
                'runs' => collect($runs)->map(fn ($r) => [
                    'id' => $r->id,
                    'source_type' => $r->source_type,
                    'status' => $r->status,
                    'phase' => $r->phase,
                    'progress_current' => $r->progress_current,
                    'progress_total' => $r->progress_total,
                ]),
            ], 202);
        }

        return redirect()->route('dashboard')->with('success', 'Collection berhasil dimasukkan ke queue.');
    }

    /**
     * Internal status polling endpoint (RF-10.5, Section 25, 78, 117).
     * Only queries database without calling external APIs.
     */
    public function status(Request $request): JsonResponse
    {
        $ids = $request->query('ids', []);
        if (!is_array($ids) || empty($ids)) {
            return response()->json(['runs' => []]);
        }

        $runs = CollectionRun::whereIn('id', $ids)->get()->map(fn ($r) => [
            'id' => $r->id,
            'source_type' => $r->source_type,
            'status' => $r->status,
            'phase' => $r->phase,
            'progress_current' => $r->progress_current,
            'progress_total' => $r->progress_total,
            'items_found' => $r->items_found,
            'items_saved' => $r->items_saved,
            'items_duplicate' => $r->items_duplicate,
            'items_relevant' => $r->items_relevant,
            'items_irrelevant' => $r->items_irrelevant,
            'items_uncertain' => $r->items_uncertain,
            'error_message' => $r->error_message,
        ]);

        return response()->json(['runs' => $runs]);
    }

    /**
     * Reprocess sentiment on all existing relevant opinions (RF-10.10)
     */
    public function reprocessSentiment(): RedirectResponse
    {
        $processed = $this->sentimentService->processBatch(onlyUnprocessed: false);
        return redirect()->route('dashboard')->with('success', "Sentimen berhasil diproses ulang untuk {$processed} opini relevan.");
    }

    /**
     * Reprocess relevance classification for existing YouTube opinions (Section 96)
     */
    public function reprocessRelevance(): RedirectResponse
    {
        $processed = $this->relevanceService->reprocessOpinions(forceAll: true);
        return redirect()->route('dashboard')->with('success', "Relevansi berhasil diproses ulang untuk {$processed} opini YouTube.");
    }
}
