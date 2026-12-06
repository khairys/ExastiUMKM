# UMKM Sentiment Monitor (Laravel prototype)

A prototype that collects public opinions about small businesses (UMKM) from Google Maps and YouTube, merges them into one feed, and adds basic sentiment indicators. I built it as an early prototype for the final case of the **EXASTI 2.0 Web App Competition** (Universitas Negeri Jakarta, 2026). Our team's final submission, [Dashboard Analyzer](https://github.com/ZoeMohamed/Dashboard-Analyzer), won **2nd place**.

## How it works
```
Keyword + location
   → submit form (HTTP 202 Accepted)
   → queued collection jobs (database queue)
   → Google Maps reviews (Apify) + YouTube comments (YouTube Data API v3)
   → normalization and deduplication
   → relevance filtering (rule-based for YouTube)
   → sentiment analysis (relevant opinions only)
   → progressive persistence + status polling
   → timeline feed and basic indicators
```

## Features
- **Asynchronous collection**: requests return immediately and the UI polls the run status while workers collect data.
- **Multi-source normalization** into a single `opinions` model, with deduplication across runs.
- **Relevance filtering** to drop YouTube comments unrelated to the business.
- **Lexicon-based Indonesian sentiment** with negation handling (for example "tidak enak"), combined with star ratings when available.
- **Dashboard**: opinion feed, target switcher, indicators, light/dark theme.
- **Tests** for async collection, integration, feed, relevance, and YouTube candidate selection.

## Tech stack
PHP 8.3 · Laravel 13 · Database queue · Apify API · YouTube Data API v3 · Blade · Vite · PHPUnit

## Documentation
`docs/` contains the MVP specification, data source contracts, data model, and development notes (Indonesian).

## Running locally
```bash
composer install
npm install && npm run build
cp .env.example .env          # fill APIFY_TOKEN and YOUTUBE_API_KEY
php artisan key:generate
php artisan migrate
php artisan queue:work        # in a separate terminal
php artisan serve
```

## Author
[@khairys](https://github.com/khairys)
