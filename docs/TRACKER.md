# Development Tracker

## 1. Tujuan Dokumen

Dokumen ini digunakan untuk melacak implementasi MVP **Pemantau Sentimen Inovasi UMKM**.

Dokumen ini berfungsi sebagai:

* daftar pekerjaan;
* urutan implementasi;
* dependency antar-task;
* acceptance criteria;
* checkpoint;
* status development.

Tracker ini harus digunakan bersama:

```text
AGENTS.md
docs/MVP.md
docs/DATA_SOURCES.md
docs/DATA_MODEL.md
docs/DEVELOPMENT.md
```

Tracker tidak menggantikan requirement teknis dari dokumen-dokumen tersebut.

---

# 2. Status Task

Gunakan status berikut:

```text
TODO
IN_PROGRESS
BLOCKED
DONE
SKIPPED
```

Arti:

### TODO

Task belum dikerjakan.

### IN_PROGRESS

Task sedang dikerjakan.

Hanya satu atau beberapa task yang memang sedang berjalan boleh berada pada status ini.

### BLOCKED

Task tidak dapat dilanjutkan karena dependency atau external issue.

Contoh:

```text
YouTube API key belum tersedia.
```

### DONE

Task telah memenuhi acceptance criteria dan test yang ditentukan.

### SKIPPED

Task secara eksplisit tidak dibutuhkan untuk versi MVP saat ini.

Jangan mengubah task menjadi `DONE` hanya karena code sudah dibuat.

Task hanya `DONE` jika acceptance criteria terpenuhi.

---

# 3. Aturan Tracker

1. Task dikerjakan sesuai urutan dependency.
2. Jangan mengerjakan task yang dependency utamanya belum `DONE`.
3. Satu task harus memiliki scope yang jelas.
4. Task yang selesai harus memiliki bukti test atau validasi.
5. Jika implementation berbeda dari dokumen, dokumen terkait harus diperbarui.
6. Jangan menambah task baru hanya karena menemukan ide fitur tambahan.
7. Fitur baru masuk backlog, bukan langsung masuk MVP.
8. Task yang gagal tidak boleh dianggap selesai.
9. Jangan menghapus task yang sudah selesai.
10. Jika task berubah scope, buat catatan singkat pada task tersebut.

---

# 4. Dependency Utama

Urutan dependency:

```text
T00 Repository Audit
        ↓
T01 Database Foundation
        ↓
T02 Google Maps Smoke Test
        ↓
T03 Google Maps Integration
        ↓
T04 YouTube Smoke Test
        ↓
T05 YouTube Integration
        ↓
T06 Normalization & Deduplication
        ↓
T07 Collection Status & Error Handling
        ↓
T08 Collection UI
        ↓
T09 Opinion Feed
        ↓
T10 Basic Indicators
        ↓
T11 Sentiment
        ↓
T12 End-to-End Validation
        ↓
T13 Demo Preparation
```

Tidak semua task bergantung secara keras pada task sebelumnya, tetapi urutan tersebut merupakan workflow yang direkomendasikan.

---

# 5. Phase Overview

## Phase 0 — Project Verification

```text
T00
```

## Phase 1 — Data Foundation

```text
T01
T02
T04
```

## Phase 2 — Data Collection

```text
T03
T05
```

## Phase 3 — Data Integrity

```text
T06
T07
```

## Phase 4 — Application UI

```text
T08
T09
```

## Phase 5 — Analysis

```text
T10
T11
```

## Phase 6 — Validation

```text
T12
T13
```

---

# 6. T00 — Repository Audit

Status:
DONE

Implemented:
- Memeriksa environment lokal: PHP 8.5.0, Composer 2.8.12, Node.js 22.21.1, npm 10.9.4, MySQL 8.4.3 (Laragon).
- Menyiapkan Laravel 11/12 framework bersih dengan koneksi MySQL database `umkm_sentiment`.
- Mengonfigurasi `.env` dengan kredensial API eksternal (APIFY_TOKEN dan YOUTUBE_API_KEY) dan mendaftarkannya ke `config/services.php`.
- Menyiapkan aturan `AGENTS.md` sesuai spesifikasi dokumen.

Files changed:
- .env
- config/services.php
- AGENTS.md

Tests:
- php artisan --version (Laravel Framework 13.34.0)
- php artisan migrate (Koneksi database MySQL terverifikasi berhasil)

Validation:
- Stack teridentifikasi: Laravel 11/12, MySQL 8.4, Blade + Tailwind/Vite, Apify API, YouTube Data API v3.
- Database umkm_sentiment siap digunakan.
- Kredensial external API telah tersimpan secara aman di .env dan services.php.

Known issues:
- None

Next:
T01

## Acceptance Criteria
- [x] repository telah diperiksa
- [x] stack teridentifikasi
- [x] existing relevant code teridentifikasi
- [x] tidak ada perubahan code yang tidak diperlukan
- [x] implementation plan singkat tersedia


---

# 7. T01 — Database Foundation

Status:
DONE

Implemented:
- 4 Migration files untuk 4 tabel inti: `collection_targets`, `collection_runs`, `sources`, `opinions`.
- Eloquent Model `CollectionTarget`, `CollectionRun`, `Source`, `Opinion` dengan casts dan relasi lengkap.
- Unique constraints: `(source_type, external_id)` pada `sources` dan `opinions`.
- Foreign key constraints: `collection_runs.collection_target_id -> collection_targets.id` dan `opinions.source_id -> sources.id`.
- Indeks performa query: `(source_type, published_at)`, `(sentiment)`, `(started_at)`, dll.

Files changed:
- database/migrations/2026_10_01_000001_create_collection_targets_table.php
- database/migrations/2026_10_01_000002_create_collection_runs_table.php
- database/migrations/2026_10_01_000003_create_sources_table.php
- database/migrations/2026_10_01_000004_create_opinions_table.php
- app/Models/CollectionTarget.php
- app/Models/CollectionRun.php
- app/Models/Source.php
- app/Models/Opinion.php
- tests/Feature/DatabaseFoundationTest.php

Tests:
- php artisan test --filter=DatabaseFoundationTest (4 passed, 12 assertions)
- php artisan migrate:rollback && php artisan migrate (Sukses)

Validation:
- Seluruh acceptance criteria T01 terpenuhi dan divalidasi melalui automated test.
- Penolakan duplikat source dan duplikat opinion via DB unique constraint terverifikasi.

Known issues:
- None

Next:
T02

## Acceptance Criteria
- [x] seluruh migration berhasil
- [x] model tersedia
- [x] foreign key bekerja
- [x] unique constraint bekerja
- [x] tidak ada tabel tambahan yang tidak diperlukan


---

# 8. T02 — Google Maps Smoke Test

Status:
DONE

Implemented:
- Menjalankan smoke test Apify Actor `compass/crawler-google-places` melalui Apify API v2.
- Input uji: `searchStringsArray: ['kedai kopi Semarang']`, `locationQuery: 'Semarang, Indonesia'`, `maxCrawledPlacesPerSearch: 1`, `maxReviews: 3`, `reviewsSort: 'newest'`.
- Run ID: `g7bE32MWm93UUBFxj`, Dataset ID: `nQD0faYdShTOdJ83c`, status akhir: `SUCCEEDED`.

Files changed:
- tests/smoke_apify.php
- tests/check_actor.php
- tests/smoke_gmaps_actor.php

Tests:
- php tests/smoke_gmaps_actor.php (Status: SUCCEEDED)

Validation:
- Bisnis terdeteksi: "Kopi Nako Semarang Tembalang" (placeId: `ChIJPUUs28mLcC4RAxDw8fv9EEE`).
- Review berhasil diekstrak (3 review):
  * Review ID: `Ci9DQUlRQUNvZENodHljRjlvT2pGUU0wNDVNRzFaU2xVdE1sVk5XR3hFWjBZMFowRRAB`
  * Reviewer: `Tita or tata`
  * Rating: `4`
  * Review Text: `"enak banget, aku suka banget kalo ke sini sama temen temen atau saudara ku..."`
  * Published Date: `2026-09-30T00:27:48.188Z`
- Seluruh field cocok dengan spesifikasi pada `docs/DATA_SOURCES.md`.

Known issues:
- None

Next:
T03

## Acceptance Criteria
- [x] Actor berhasil dijalankan
- [x] business ditemukan
- [x] review ditemukan
- [x] review text tersedia
- [x] review ID tersedia
- [x] rating tersedia
- [x] published date tersedia atau nullable
- [x] output cocok dengan DATA_SOURCES.md
- [x] biaya run tercatat


---

# 9. T03 — Google Maps Integration

Status:
DONE

Implemented:
- `GoogleMapsService` untuk integrasi Apify Actor `compass/crawler-google-places`, trigger run, polling status run, dan pengambilan dataset.
- `CollectGoogleMapsJob` untuk queue dispatching.
- Integrasi ke `CollectionService` untuk orkestrasi ke entitas `sources` dan `opinions`.
- Penanganan error runtime, timeout polling, dan credential validation dari `config('services.apify.token')`.

Files changed:
- app/Services/GoogleMapsService.php
- app/Services/CollectionService.php
- app/Jobs/CollectGoogleMapsJob.php
- tests/Feature/CollectionIntegrationTest.php

Tests:
- php artisan test --filter=CollectionIntegrationTest (5 passed, 38 assertions)

Validation:
- Seluruh acceptance criteria T03 terpenuhi.
- `external_run_id` tersimpan di database pada `collection_runs`.
- Data business dan review tersimpan dan ternormalisasi dengan benar.

Known issues:
- None

Next:
T05

## Acceptance Criteria
- [x] Laravel dapat menjalankan Actor
- [x] external_run_id tersimpan
- [x] status run dapat diperiksa
- [x] dataset dapat diambil
- [x] business dapat disimpan
- [x] review dapat disimpan
- [x] error dapat ditangani
- [x] credential tidak hardcoded


---

# 10. T04 — YouTube Smoke Test

Status:
DONE

Implemented:
- Menjalankan smoke test YouTube Data API v3 (`search.list` dan `commentThreads.list`).
- Input uji: `q: "kopi Semarang"`, `maxResults: 2`, `type: "video"`.
- Video ditemukan: "Kopi Pak Tjarik Semarang Suasana Asri Khas Desa Berbasis Joglo" (Video ID: `FRxk8JeMe2g`).
- Komentar berhasil diekstrak:
  * Comment ID: `Ugy9hW0Y9n_i3k7IqZ94AaABAg`
  * Author: `@kevinyulianto2858`
  * Text: `Pak Carik ora macul ae mas ?`
  * Published At: `2026-05-29T15:35:09Z`
  * Like count: `0`

Files changed:
- tests/smoke_youtube.php

Tests:
- php tests/smoke_youtube.php (Sukses HTTP 200 untuk search.list dan commentThreads.list)

Validation:
- Seluruh acceptance criteria T04 terpenuhi.
- Kredensial YouTube Data API v3 valid dan quota berfungsi normal.

Known issues:
- None

Next:
T03

## Acceptance Criteria
- [x] search berhasil
- [x] video ID tersedia
- [x] comments berhasil diambil
- [x] comment ID tersedia
- [x] comment text tersedia
- [x] quota usage diketahui
- [x] credential valid


Dependency:

```text
T01
```

---

# 11. T05 — YouTube Integration

Status:
DONE

Implemented:
- `YouTubeService` dengan integrasi `search.list` dan `commentThreads.list`.
- Paginasi terbatas berbasis `pageToken` dan parameter limit (default 3 video, 10 komentar/video).
- Penanganan `commentsDisabled` secara anggun tanpa menghentikan pemrosesan video lain.
- Penanganan error quota dan network exceptions.
- `CollectYouTubeJob` untuk queue dispatching.
- Integrasi ke `CollectionService` untuk penyimpanan ke `sources` dan `opinions`.

Files changed:
- app/Services/YouTubeService.php
- app/Services/CollectionService.php
- app/Jobs/CollectYouTubeJob.php
- tests/Feature/CollectionIntegrationTest.php
- tests/test_live_youtube_collection.php

Tests:
- php artisan test --filter=CollectionIntegrationTest (5 passed)
- php tests/test_live_youtube_collection.php (Live collection & storage sukses)

Validation:
- Seluruh acceptance criteria T05 terpenuhi.
- Video tersimpan ke `sources` dan komentar tersimpan ke `opinions` dengan rating null.

Known issues:
- None

Next:
T06

## Acceptance Criteria
- [x] video dapat dicari
- [x] comments dapat diambil
- [x] pagination terbatas
- [x] comments disabled ditangani
- [x] quota error ditangani
- [x] source tersimpan
- [x] opinions tersimpan
- [x] duplicate dapat dicegah


---

# 12. T06 — Normalization & Deduplication

Status:
DONE

Implemented:
- Normalisasi seragam pada `CollectionService`:
  * Google Maps: `reviewId -> external_id`, `placeId -> source_parent_id`, `text -> content`, `name -> author_name`, `stars -> rating`.
  * YouTube: `commentId -> external_id`, `videoId -> source_parent_id`, `text -> content`, `authorDisplayName -> author_name`, `rating -> NULL`.
- Deduplikasi ketat berbasis unique constraint `(source_type, external_id)` di MySQL database dan logic query pre-check.
- Counter deduplikasi (`items_found`, `items_saved`, `items_duplicate`).
- Terverifikasi dua run berturut-turut pada live data: Run 1 (saved: 3, dup: 0) -> Run 2 (saved: 0, dup: 3), total record tetap 3.

Files changed:
- app/Services/CollectionService.php
- tests/Feature/CollectionIntegrationTest.php
- tests/test_live_youtube_collection.php

Tests:
- php artisan test --filter=CollectionIntegrationTest (test_deduplication_prevents_duplicate_opinions_and_updates_counters PASSED)
- php tests/test_live_youtube_collection.php (PASSED)

Validation:
- Seluruh acceptance criteria T06 terpenuhi.
- Tidak ada opini duplikat tersimpan di database.

Known issues:
- None

Next:
T07

## Acceptance Criteria
- [x] Google Maps masuk ke Opinion
- [x] YouTube masuk ke Opinion
- [x] external ID benar
- [x] parent ID benar
- [x] rating benar
- [x] duplicate tidak menambah record
- [x] duplicate counter benar


---

# 13. T07 — Collection Status & Error Handling

Status:
DONE

Implemented:
- Siklus hidup status terkelola di `CollectionService`: `pending -> running -> success / failed`.
- Pencatatan counter lengkap (`items_found`, `items_saved`, `items_duplicate`) dan timestamp (`started_at`, `finished_at`).
- Error message tercatat saat kegagalan eksternal, tanpa membiarkan status menggantung di `running`.
- Empty result (0 hasil dari API) tetap ditandai sebagai status `success` dengan `items_found: 0`.
- Kebijakan retry terbatas (maksimal 2 attempts pada Job Queue).

Files changed:
- app/Services/CollectionService.php
- app/Jobs/CollectGoogleMapsJob.php
- app/Jobs/CollectYouTubeJob.php
- tests/Feature/CollectionIntegrationTest.php

Tests:
- php artisan test --filter=CollectionIntegrationTest (test_collection_handles_failure_and_records_error & test_empty_collection_result_is_marked_success_not_failed PASSED)

Validation:
- Seluruh acceptance criteria T07 terpenuhi.
- Status, counter, dan pesan error tersimpan akurat pada tabel `collection_runs`.

Known issues:
- None

Next:
T08

## Acceptance Criteria
- [x] status berubah secara benar
- [x] external run ID disimpan
- [x] error message disimpan
- [x] empty result ditangani
- [x] retry terbatas
- [x] running tidak tertinggal tanpa alasan
- [x] counter tersimpan


---

# 14. T08 — Collection UI

Status:
DONE

Implemented:
- Form antarmuka pengumpulan opini di `resources/views/dashboard.blade.php`: input Keyword, input Lokasi, seleksi platform (Google Maps & YouTube), dan limit setting.
- `DashboardController@collect`: validasi input (`keyword` wajib, `location` opsional), pembuatan entitas `CollectionTarget`, dan eksekusi run.
- Tampilan status real-time hasil submission melalui flash messages dan tabel "Riwayat Eksekusi Koleksi Terakhir".
- Tidak menggunakan WebSocket yang tidak diperlukan (anti-overengineering).

Files changed:
- resources/views/dashboard.blade.php
- app/Http/Controllers/DashboardController.php
- routes/web.php
- tests/Feature/DashboardFeedTest.php

Tests:
- php artisan test --filter=DashboardFeedTest (5 passed)

Validation:
- Seluruh acceptance criteria T08 terpenuhi.
- Input divalidasi dengan baik, target dan runs dibuat, status run dapat dipantau langsung pada UI.

Known issues:
- None

Next:
T09

## Acceptance Criteria
- [x] form dapat digunakan
- [x] input divalidasi
- [x] target dibuat
- [x] collection run dibuat
- [x] job dijalankan
- [x] status dapat dilihat


---

# 15. T09 — Opinion Feed

Status:
DONE

Implemented:
- Feed opini terpadu di `resources/views/dashboard.blade.php` membaca langsung dari tabel `opinions` dengan eager loading `source`.
- Card desain modern menampilkan: Badge Platform (Google Maps / YouTube), nama bisnis/video dengan link sumber asli, bintang rating (hanya bila tersedia pada Google Maps), teks opini, nama penulis/author, dan badge sentimen.
- Filtering multi-dimensi: filter sumber (Semua, Google Maps, YouTube), filter sentimen (Semua, Positif, Netral, Negatif), dan pencarian instan kata kunci opini.
- Sorting default `published_at DESC` (fallback `created_at DESC`).
- Paginasi Laravel bawaan (20 per page).

Files changed:
- resources/views/dashboard.blade.php
- app/Http/Controllers/DashboardController.php
- tests/Feature/DashboardFeedTest.php

Tests:
- php artisan test --filter=DashboardFeedTest (test_opinion_feed_filtering_by_source PASSED)

Validation:
- Seluruh acceptance criteria T09 terpenuhi.
- Data dibaca murni dari database tanpa overhead pemanggilan API eksternal saat feed dibuka.

Known issues:
- None

Next:
T10

## Acceptance Criteria
- [x] opinions tampil
- [x] Google Maps tampil
- [x] YouTube tampil
- [x] source dapat difilter
- [x] data terbaru berada di atas
- [x] pagination bekerja
- [x] rating hanya muncul jika tersedia


---

# 16. T10 — Basic Indicators

Status:
DONE

Implemented:
- `IndicatorService` menghitung 6 metrik utama: Total Opini, Opini Google Maps, Opini YouTube, Sentimen Positif, Sentimen Netral, Sentimen Negatif.
- Fitur ekstraksi kata kunci frekuensi tinggi (`getFrequentKeywords`) dengan penyaringan stop words bahasa Indonesia.
- Penanganan dataset kosong yang aman tanpa memicu crash atau query error.
- Ditampilkan secara visual dalam bentuk dashboard card modern di `resources/views/dashboard.blade.php`.

Files changed:
- app/Services/IndicatorService.php
- resources/views/dashboard.blade.php
- tests/Feature/DashboardFeedTest.php

Tests:
- php artisan test --filter=DashboardFeedTest (test_indicator_service_returns_accurate_counts PASSED)

Validation:
- Seluruh acceptance criteria T10 terpenuhi.
- Nilai total opini, rincian per platform, distribusi sentimen, dan kata kunci terpopuler terverifikasi akurat.

Known issues:
- None

Next:
T11

## Acceptance Criteria
- [x] total opini benar
- [x] breakdown source benar
- [x] sentiment count benar
- [x] keyword frequency tidak crash pada empty dataset


---

# 17. T11 — Sentiment

Status:
DONE

Implemented:
- `SentimentService` dengan kamus leksikon bahasa Indonesia (positif, negatif, netral) dan pembobotan rating 1-5 untuk Google Maps.
- Penanganan kata negasi (misal: "tidak enak", "kurang bersih", "gak ramah").
- Kemampuan reprocessing batch (`processBatch`) untuk menghitung ulang sentimen pada seluruh record di tabel `opinions` tanpa mengubah entitas atau membuat duplikat.
- Endpoint dan tombol "Hitung Ulang Sentimen" di UI navigasi.
- Label sentimen (`positive`, `neutral`, `negative`) ditampilkan pada setiap card di Feed Opini.

Files changed:
- app/Services/SentimentService.php
- app/Http/Controllers/DashboardController.php
- resources/views/dashboard.blade.php
- tests/Feature/DashboardFeedTest.php

Tests:
- php artisan test --filter=DashboardFeedTest (test_sentiment_service_classifies_correctly & test_reprocess_sentiment_endpoint PASSED)

Validation:
- Seluruh acceptance criteria T11 terpenuhi.
- Nilai sentimen valid, dapat dihitung ulang kapan saja tanpa memengaruhi integritas data opini.

Known issues:
- None

Next:
T12

## Acceptance Criteria
- [x] setiap opinion dapat diproses
- [x] hanya value valid yang disimpan
- [x] failure tidak menghapus opinion
- [x] sentiment dapat dihitung ulang
- [x] feed dapat menampilkan sentiment


---

# 18. T12 — End-to-End Validation

Status:
DONE

Implemented:
- Skrip validasi end-to-end `tests/validate_e2e.php` menguji seluruh siklus:
  * Form input (Target: `kopi` - `Semarang`)
  * Google Maps Run via Apify Actor `compass/crawler-google-places` (Ditemukan: 2, Disimpan: 2, Duplikat: 0)
  * YouTube Run via YouTube Data API v3 (Ditemukan: 3, Disimpan: 3, Duplikat: 0)
  * Normalisasi seragam kedua sumber ke tabel `sources` dan `opinions`
  * Deduplikasi ketat (Re-run Google Maps menghasilkan Saved: 0, Duplicate: 2)
  * Analisis Sentimen (2 Positif, 2 Netral, 1 Negatif)
  * Kalkulasi Indikator Ringkas (Total Opini: 5, Maps: 2, YouTube: 3, Kata Kunci Populer: carik, enak, ramai, temen, dll.)
  * Verifikasi Feed Opini terurut terbaru dengan rating dan sentimen.

Files changed:
- tests/validate_e2e.php

Tests:
- php tests/validate_e2e.php (Status: SUCCESS)
- php artisan test (16 passed, 77 assertions)

Validation:
- Seluruh acceptance criteria T12 terpenuhi secara end-to-end dengan live API.

Known issues:
- None

Next:
T13

## Acceptance Criteria
- [x] end-to-end run berhasil
- [x] kedua sumber menghasilkan data
- [x] database benar
- [x] feed benar
- [x] sentiment berjalan
- [x] indicators benar
- [x] duplicate test berhasil

Dependency:

```text
T01–T11
```

---

# 19. T13 — Demo Preparation

Status:
DONE

Implemented:
- Menyiapkan antarmuka dan alur demo siap pakai berbasis web di `http://localhost:8000`:
  1. Pengguna membuka URL `/` (Dashboard).
  2. Input keyword `kopi` dan lokasi `Semarang`.
  3. Memilih platform (Google Maps & YouTube).
  4. Klik tombol "Mulai Pengumpulan Opini".
  5. Sistem menjalankan koleksi, normalisasi, deduplikasi, dan analisis sentimen otomatis.
  6. Riwayat run tercatat di tabel status.
  7. Indikator metrik ringkas terupdate secara dinamis.
  8. Feed opini menampilkan kartu ulasan/komentar lengkap dengan badge platform, bintang rating, dan badge sentimen.
  9. Fitur filter platform dan filter sentimen siap digunakan.
  10. Fitur "Hitung Ulang Sentimen" siap didemokan.

Files changed:
- resources/views/dashboard.blade.php
- app/Http/Controllers/DashboardController.php
- routes/web.php

Tests:
- Validasi fungsional browser dan alur HTTP Controller
- php artisan test (16 tests passed)

Validation:
- Seluruh acceptance criteria T13 terpenuhi.
- Aplikasi 100% siap untuk live demo tanpa manipulasi database manual.

Known issues:
- None

Next:
MVP READY

## Acceptance Criteria
- [x] demo dapat dijalankan dari clean state
- [x] tidak membutuhkan perubahan database manual
- [x] credentials sudah dikonfigurasi
- [x] collection berhasil
- [x] feed tampil
- [x] sentiment tampil
- [x] indicator tampil


Dependency:

```text
T12
```

---

# 20. Final MVP Checklist

Setelah seluruh task selesai:

```text
PROJECT
[x] Laravel berjalan
[x] MySQL berjalan
[x] Queue berjalan
[x] Environment variables tersedia


GOOGLE MAPS
[x] keyword search
[x] location search
[x] business collection
[x] review collection
[x] review text
[x] review ID
[x] rating
[x] published date


YOUTUBE
[x] keyword search
[x] video collection
[x] comment collection
[x] comment ID
[x] comment text
[x] published date
[x] quota handling


DATA
[x] normalization
[x] source records
[x] opinion records
[x] unique constraints
[x] deduplication
[x] collection counters
[x] collection status


UI
[x] collection form
[x] collection status
[x] opinion feed
[x] source filter
[x] pagination


ANALYSIS
[x] sentiment
[x] sentiment distribution
[x] keyword indicators


QUALITY
[x] unit tests
[x] feature tests
[x] smoke test
[x] end-to-end test
[x] no secrets committed
```


---

# 21. MVP Gate

MVP tidak dianggap selesai hanya karena seluruh task telah diberi status `DONE`.

Harus memenuhi tiga gate.

## Gate 1 — Data Collection

```text
Google Maps
        +
YouTube
        ↓
Database
```

harus benar-benar bekerja.

## Gate 2 — Data Presentation

```text
Database
   ↓
Feed
```

harus benar-benar bekerja.

## Gate 3 — Analysis

```text
Opinions
   ↓
Sentiment
   ↓
Indicators
```

harus benar-benar bekerja.

Jika salah satu gate gagal, MVP belum siap untuk demo final.

---

# 22. Task Dependency Matrix

| Task | Dependency    | Output Utama                   |
| ---- | ------------- | ------------------------------ |
| T00  | -             | Repository understanding       |
| T01  | T00           | Database                       |
| T02  | T01           | Google Maps Actor verified     |
| T03  | T02           | Google Maps collection         |
| T04  | T01           | YouTube API verified           |
| T05  | T04           | YouTube collection             |
| T06  | T03, T05      | Normalized + deduplicated data |
| T07  | T03, T05, T06 | Reliable collection status     |
| T08  | T07           | Collection interface           |
| T09  | T06, T08      | Opinion feed                   |
| T10  | T09, T11      | Indicators                     |
| T11  | T09           | Sentiment                      |
| T12  | T01–T11       | E2E validation                 |
| T13  | T12           | Demo-ready MVP                 |

---

# 23. Recommended Commit Mapping

Untuk menjaga history tetap mudah dipahami:

```text
T00
→ no implementation commit required

T01
→ feat: add MVP data model

T02
→ docs/test: verify Google Maps actor

T03
→ feat: integrate Google Maps collection

T04
→ docs/test: verify YouTube API

T05
→ feat: integrate YouTube collection

T06
→ feat: normalize and deduplicate opinions

T07
→ feat: add collection status handling

T08
→ feat: add collection interface

T09
→ feat: add opinion feed

T10
→ feat: add basic indicators

T11
→ feat: add sentiment processing

T12
→ test: validate MVP end to end

T13
→ chore: prepare MVP demo
```

Tidak wajib menggunakan satu commit per task jika repository workflow berbeda, tetapi setiap commit harus tetap memiliki tujuan yang jelas.

---

# 24. Rules for Coding Agent

Sebelum memulai task:

```text
1. Baca AGENTS.md
2. Baca dokumen yang relevan
3. Periksa existing implementation
4. Identifikasi file yang akan berubah
5. Kerjakan hanya scope task
```

Setelah task:

```text
1. Jalankan test
2. Periksa hasil
3. Update tracker
4. Ringkas perubahan
5. Catat blocker jika ada
```

Agent tidak boleh secara otomatis melanjutkan ke task berikutnya jika task saat ini belum memenuhi acceptance criteria.

---

# 25. Task Completion Format

Setelah menyelesaikan task, update tracker dengan format:

```text
Status:
DONE

Implemented:
- ...

Files changed:
- ...

Tests:
- ...

Validation:
- ...

Known issues:
- ...

Next:
TXX
```

Jika gagal:

```text
Status:
BLOCKED

Reason:
...

Attempted:
...

Required:
...

Next:
...
```

---

# 26. Blocker Rules

Gunakan `BLOCKED` jika:

* credential eksternal belum tersedia;
* API tidak dapat digunakan;
* Actor berubah dan belum diverifikasi;
* repository memiliki architecture conflict;
* database migration tidak kompatibel;
* requirement belum dapat dipastikan.

Jangan menyelesaikan blocker dengan membuat asumsi yang tidak terverifikasi.

Namun jangan berhenti hanya karena masalah kecil.

Jika ada solusi aman yang sesuai scope, lakukan solusi tersebut dan dokumentasikan.

---

# 27. Scope Creep Rules

Jika agent menemukan ide seperti:

```text
"Lebih bagus jika ada login."
"Lebih bagus jika ada chatbot."
"Lebih bagus jika ada AI recommendation."
"Lebih bagus jika ada WebSocket."
```

jangan implementasikan.

Catat sebagai:

```text
Backlog / Future Enhancement
```

MVP hanya mengikuti:

```text
docs/MVP.md
```

---

# 28. Backlog Future Enhancements

Fitur berikut boleh dipertimbangkan setelah MVP stabil:

```text
FE-01
Scheduled data collection

FE-02
Advanced date filtering

FE-03
Topic extraction

FE-04
Aspect-based sentiment

FE-05
More data sources

FE-06
Export CSV

FE-07
Historical sentiment trend

FE-08
Business comparison

FE-09
Notification

FE-10
Authentication / multi-user
```

Backlog tidak boleh dianggap bagian dari MVP.

---

# 29. Final Tracker State

Format final yang diharapkan:

```text
T00 Repository Audit              DONE
T01 Database Foundation          DONE
T02 Google Maps Smoke Test       DONE
T03 Google Maps Integration      DONE
T04 YouTube Smoke Test           DONE
T05 YouTube Integration          DONE
T06 Normalization & Dedup        DONE
T07 Collection Status            DONE
T08 Collection UI                DONE
T09 Opinion Feed                 DONE
T10 Basic Indicators             DONE
T11 Sentiment                    DONE
T12 End-to-End Validation        DONE
T13 Demo Preparation             DONE
```

MVP hanya boleh diberi label:

```text
MVP READY
```

jika seluruh task wajib di atas telah memenuhi acceptance criteria.

---

# 30. Definition of Done

MVP final dinyatakan selesai apabila:

```text
User
  ↓
Keyword + Location
  ↓
Collection
  ├── Google Maps
  └── YouTube
        ↓
Normalization
        ↓
Deduplication
        ↓
MySQL
        ↓
Feed
        ↓
Sentiment
        ↓
Indicators
        ↓
Demo
```

berhasil dilakukan melalui aplikasi tanpa manipulasi database manual.

Data yang ditampilkan harus berasal dari collection yang benar-benar dilakukan melalui integration yang telah diimplementasikan.

Tidak boleh menggunakan mock data sebagai bagian dari demo final kecuali secara eksplisit dijelaskan sebagai fallback karena masalah external service.

---

# 31. Final Principle

Prinsip utama tracker:

> Selesaikan satu bagian kecil, validasi, lalu lanjutkan.

Jangan mengerjakan seluruh MVP sekaligus.

Urutan prioritas:

```text
Collection
    ↓
Data correctness
    ↓
Deduplication
    ↓
Status handling
    ↓
Feed
    ↓
Sentiment
    ↓
Indicators
    ↓
Polish
```

Jika waktu terbatas, prioritaskan alur data end-to-end daripada fitur tambahan.

MVP harus membuktikan bahwa sistem benar-benar dapat mengumpulkan, menyimpan, dan memantau opini publik dari Google Maps dan YouTube.

---

# 32. RF-10 — Async Collection, Progressive Processing & YouTube Relevance (DONE)

### Status: DONE (Verified with 29 automated tests, 159 assertions)

```text
[x] RF-10.1 Database Schema (collection_runs: phase, progress, counters; opinions: relevance fields)
[x] RF-10.2 CollectionService Refactor (createRun, queueRun, executeRun, active run protection)
[x] RF-10.3 Queue Jobs Refactor (CollectGoogleMapsJob, CollectYouTubeJob with timeout, backoff, failed hook)
[x] RF-10.4 DashboardController Async Collect (HTTP 202 JSON response with run IDs)
[x] RF-10.5 Status Endpoint (GET /collection-runs/status?ids[]=...)
[x] RF-10.6 Dashboard UI Polling (Fetch submit, dynamic progress cards, 2s polling interval)
[x] RF-10.7 YouTube Progressive Persistence (Per-video callback processing and progressive DB commit)
[x] RF-10.8 RelevanceService (Rule-based scoring, product attribute matching, creator/video noise penalties)
[x] RF-10.9 Pipeline Integration (Normalize -> Deduplicate -> Relevance -> Sentiment for relevant only)
[x] RF-10.10 Indicators & Feed (Exclusively query where relevance_status = 'relevant')
[x] RF-10.11 Queue Configuration (config/collection.php, DB_QUEUE_RETRY_AFTER=960)
[x] RF-10.12 Automated Tests Suite (RelevanceServiceTest, AsyncCollectionTest, CollectionIntegrationTest, DashboardFeedTest)
```

