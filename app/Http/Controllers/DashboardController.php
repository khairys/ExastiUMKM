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
     * Main dashboard view: Form + Indicators + Relevant Opinion Feed scoped to Active Target.
     */
    public function index(Request $request): View
    {
        $selectedSource = $request->query('source', 'all');
        $selectedSentiment = $request->query('sentiment', 'all');
        $searchKeyword = $request->query('q', '');
        $targetIdParam = $request->query('target_id');

        $allTargets = CollectionTarget::orderByDesc('updated_at')->orderByDesc('id')->get();

        // Determine active target:
        // - 'all': Show all historical data
        // - specific ID: Show data for that specific target
        // - default (null): Automatically focus on the latest searched target
        $activeTarget = null;
        if ($targetIdParam === 'all') {
            $activeTarget = null;
        } elseif (!empty($targetIdParam)) {
            $activeTarget = CollectionTarget::find($targetIdParam);
        } else {
            $activeTarget = CollectionTarget::orderByDesc('updated_at')->orderByDesc('id')->first();
        }

        $query = Opinion::with(['source', 'target'])
            ->where('relevance_status', 'relevant');

        if ($activeTarget) {
            $query->where('collection_target_id', $activeTarget->id);
        }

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

        $indicators = $this->indicatorService->getIndicators($activeTarget?->id);
        $recentRuns = CollectionRun::with('target')->latest()->take(6)->get();

        // Extract explored sources for active target (or all targets)
        $exploredSources = collect();
        if ($activeTarget) {
            $runsForTarget = CollectionRun::where('collection_target_id', $activeTarget->id)->latest()->get();
            foreach ($runsForTarget as $r) {
                if (!empty($r->metadata['sources'])) {
                    foreach ($r->metadata['sources'] as $s) {
                        $exploredSources->push($s);
                    }
                }
            }
        } else {
            $recentRunsForSources = CollectionRun::latest()->take(20)->get();
            foreach ($recentRunsForSources as $r) {
                if (!empty($r->metadata['sources'])) {
                    foreach ($r->metadata['sources'] as $s) {
                        $exploredSources->push($s);
                    }
                }
            }
        }

        // Also merge sources associated with opinions (covers historical runs before metadata column)
        $opinionsQuery = Opinion::with('source');
        if ($activeTarget) {
            $opinionsQuery->where('collection_target_id', $activeTarget->id);
        }
        $sourcesFromOpinions = $opinionsQuery->get()->pluck('source')->filter()->unique('id');
        foreach ($sourcesFromOpinions as $s) {
            $exploredSources->push([
                'source_id' => $s->id,
                'source_type' => $s->source_type,
                'name' => $s->name,
                'url' => $s->url,
                'external_id' => $s->external_id,
                'items_found' => $s->opinions()->when($activeTarget, fn($q) => $q->where('collection_target_id', $activeTarget->id))->count(),
                'items_saved' => $s->opinions()->when($activeTarget, fn($q) => $q->where('collection_target_id', $activeTarget->id))->count(),
                'items_relevant' => $s->opinions()->when($activeTarget, fn($q) => $q->where('collection_target_id', $activeTarget->id))->where('relevance_status', 'relevant')->count(),
                'channel_name' => $s->metadata['channel_name'] ?? null,
                'rating' => $s->metadata['rating'] ?? null,
                'address' => $s->metadata['address'] ?? null,
            ]);
        }

        // Deduplicate sources by source_type + (external_id or URL or name)
        $exploredSources = $exploredSources->unique(fn ($s) => ($s['source_type'] ?? '') . ':' . ($s['external_id'] ?? $s['url'] ?? $s['name']))->values();

        return view('dashboard', [
            'opinions' => $opinions,
            'indicators' => $indicators,
            'recentRuns' => $recentRuns,
            'exploredSources' => $exploredSources,
            'targets' => $allTargets,
            'activeTarget' => $activeTarget,
            'targetIdParam' => $targetIdParam,
            'selectedSource' => $selectedSource,
            'selectedSentiment' => $selectedSentiment,
            'searchKeyword' => $searchKeyword,
        ]);
    }

    /**
     * Dispatch a new async collection run and return target_id
     */
    public function collect(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'keyword' => 'required|string|max:255',
            'location' => 'nullable|string|max:255',
            'sources' => 'nullable|array',
            'sources.*' => 'in:google_maps,youtube',
            'max_items' => 'nullable|integer|min:1|max:20',
            'max_opinions' => 'nullable|integer|min:1|max:50',
        ]);

        $target = CollectionTarget::firstOrCreate([
            'keyword' => trim($validated['keyword']),
            'location' => !empty($validated['location']) ? trim($validated['location']) : null,
        ]);

        // Touch updated_at so it becomes the latest searched target
        $target->touch();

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
                'target_id' => $target->id,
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

        return redirect()->route('dashboard', ['target_id' => $target->id])->with('success', 'Collection berhasil dimasukkan ke queue.');
    }

    /**
     * Internal status polling endpoint.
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
            'sources' => $r->metadata['sources'] ?? [],
        ]);

        return response()->json(['runs' => $runs]);
    }

    /**
     * Reprocess sentiment on all existing relevant opinions.
     */
    public function reprocessSentiment(): RedirectResponse
    {
        $processed = $this->sentimentService->processBatch(onlyUnprocessed: false);
        return redirect()->route('dashboard')->with('success', "Sentimen berhasil diproses ulang untuk {$processed} opini relevan.");
    }

    /**
     * Reprocess relevance classification for existing YouTube opinions.
     */
    public function reprocessRelevance(): RedirectResponse
    {
        $processed = $this->relevanceService->reprocessOpinions(forceAll: true);
        return redirect()->route('dashboard')->with('success', "Relevansi berhasil diproses ulang untuk {$processed} opini YouTube.");
    }
}
