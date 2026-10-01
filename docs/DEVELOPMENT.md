# Development Guide

## 1. Tujuan Dokumen

Dokumen ini menjelaskan workflow development untuk MVP **Pemantau Sentimen Inovasi UMKM**.

Dokumen ini menjadi acuan untuk:

* setup development environment;
* konfigurasi environment variable;
* menjalankan Laravel;
* menjalankan queue;
* mengintegrasikan Apify;
* mengintegrasikan YouTube Data API;
* menjalankan migration;
* menjalankan test;
* debugging;
* workflow coding agent;
* batas perubahan kode;
* validasi sebelum task dinyatakan selesai.

Dokumen ini tidak mendefinisikan ulang product scope.

Untuk scope MVP gunakan:

```text
docs/MVP.md
```

Untuk sumber data gunakan:

```text
docs/DATA_SOURCES.md
```

Untuk database gunakan:

```text
docs/DATA_MODEL.md
```

---

# 2. Prinsip Development

Development harus mengikuti prinsip:

> Implementasikan kebutuhan yang sudah ditentukan dengan perubahan sekecil mungkin.

Prioritas:

```text
Correctness
    >
Data integrity
    >
Reliability
    >
Simplicity
    >
UI polish
```

Jangan melakukan refactor besar hanya karena agent menemukan struktur yang "lebih ideal".

Jika existing code sudah dapat digunakan untuk kebutuhan MVP, gunakan kembali.

---

# 3. Stack Utama

MVP menggunakan:

```text
Backend:
Laravel

Database:
MySQL

Google Maps:
Apify API
Actor: compass/crawler-google-places

YouTube:
YouTube Data API v3

Frontend:
Gunakan stack frontend yang sudah ada di repository
```

Versi Laravel, PHP, Node, dan dependency lain harus mengikuti versi yang telah digunakan repository.

Jangan melakukan upgrade framework hanya untuk membangun MVP.

Jika versi project belum terdokumentasi, agent harus memeriksa:

```text
composer.json
package.json
.env.example
README
```

sebelum membuat keputusan.

---

# 4. Prerequisite

Development environment minimal harus memiliki:

```text
PHP
Composer
MySQL
Node.js
npm
Git
```

Kebutuhan lain mengikuti repository.

Pastikan dapat menjalankan:

```bash
php -v
composer -V
mysql --version
node -v
npm -v
```

Tidak perlu memasang service tambahan seperti Redis jika repository dan MVP tidak membutuhkannya.

---

# 5. Setup Project

Workflow dasar:

```bash
git clone <repository>
cd <project>
composer install
npm install
```

Kemudian:

```bash
cp .env.example .env
php artisan key:generate
```

Konfigurasikan database pada `.env`.

Contoh:

```env
APP_NAME="UMKM Sentiment Monitor"
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost
```

Database:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=umkm_sentiment
DB_USERNAME=root
DB_PASSWORD=
```

Nama database aktual dapat mengikuti environment developer.

---

# 6. External Credentials

Credential external API harus disimpan pada `.env`.

Minimum:

```env
APIFY_TOKEN=
YOUTUBE_API_KEY=
```

Jangan menulis token langsung pada:

```text
controller
service
job
migration
seed
blade
JavaScript
documentation
```

Credential tidak boleh di-commit ke Git.

---

# 7. Configuration Files

Credential dan configuration harus diakses melalui Laravel config.

Contoh:

```php
config('services.apify.token')
config('services.youtube.key')
```

Tambahkan konfigurasi ke:

```text
config/services.php
```

Contoh konseptual:

```php
'apify' => [
    'token' => env('APIFY_TOKEN'),
],

'youtube' => [
    'key' => env('YOUTUBE_API_KEY'),
],
```

Nama configuration key dapat mengikuti konvensi project.

Controller dan job tidak boleh memanggil `env()` secara langsung setelah application bootstrap.

Gunakan:

```php
config(...)
```

---

# 8. Environment Example

`.env.example` harus mencantumkan variable yang dibutuhkan tetapi tidak boleh berisi credential asli.

Contoh:

```env
APIFY_TOKEN=
YOUTUBE_API_KEY=
```

Developer baru harus dapat mengetahui variable yang diperlukan hanya dengan membaca `.env.example`.

---

# 9. Database Setup

Setelah `.env` benar:

```bash
php artisan migrate
```

Jika database development harus di-reset:

```bash
php artisan migrate:fresh
```

Jangan menjalankan `migrate:fresh` pada environment produksi.

Migration MVP mengikuti urutan:

```text
collection_targets
collection_runs
sources
opinions
```

Struktur detail mengikuti:

```text
docs/DATA_MODEL.md
```

---

# 10. Seed Development

Jika diperlukan, buat development seeder kecil.

Contoh:

```bash
php artisan db:seed
```

Seed hanya boleh berisi data dummy.

Jangan memasukkan:

* credential;
* data personal nyata;
* seluruh hasil scraping;
* dataset besar.

Data dummy harus jelas merupakan data development.

---

# 11. Menjalankan Application

Laravel development server:

```bash
php artisan serve
```

Frontend asset development:

```bash
npm run dev
```

Jika project menggunakan command berbeda, gunakan command existing repository.

Jangan membuat script baru apabila script existing sudah memenuhi kebutuhan.

---

# 12. Queue

Collection external API tidak boleh bergantung pada request HTTP yang panjang.

Gunakan Laravel Job untuk:

```text
CollectGoogleMaps
CollectYouTube
```

Arsitektur:

```text
HTTP Request
    ↓
Create CollectionRun (pending/queued)
    ↓
Dispatch Job
    ↓
Return HTTP 202 Accepted
    ↓
Worker (queue:work)
    ↓
External API (Google Maps Apify / YouTube)
    ↓
Normalize & Deduplicate
    ↓
Relevance Classification (YouTube: rule_based, Maps: source_native)
    ↓
Sentiment Analysis (hanya untuk opini relevan)
    ↓
Database Persistence
```

Development worker:

```bash
php artisan queue:work
```

> **Aturan Wajib:**
> HTTP controller tidak boleh mengeksekusi collection langsung.
> Collection harus: create run → dispatch → worker.
> Polling frontend hanya membaca status internal database (`GET /collection-runs/status`).

---

# 13. Queue Driver

Baseline MVP tidak mewajibkan Redis.

Jika project belum menggunakan queue infrastructure, gunakan queue driver yang paling sederhana yang didukung setup project.

Untuk development, database queue merupakan pilihan yang cukup apabila memang diperlukan.

Contoh:

```env
QUEUE_CONNECTION=database
```

Jika menggunakan database queue, migration queue harus tersedia.

Jangan menambahkan Redis hanya karena "lebih profesional".

Redis dapat dipertimbangkan kemudian apabila volume atau requirement benar-benar membutuhkannya.

---

# 14. Job Design

Job utama:

```text
CollectGoogleMaps
CollectYouTube
```

Job harus:

1. menerima ID collection run;
2. mengambil target;
3. menjalankan service;
4. memproses hasil;
5. memperbarui counter;
6. memperbarui status;
7. menangani exception.

Job tidak boleh menyimpan logic parsing API yang panjang secara langsung.

---

# 15. Service Layer

Minimum service:

```text
ApifyService
GoogleMapsService
YouTubeService
```

## `ApifyService`

Menangani komunikasi umum dengan Apify.

Tanggung jawab:

```text
start actor run
get run status
get dataset
handle HTTP/API failure
```

## `GoogleMapsService`

Menangani kebutuhan khusus Google Maps.

Tanggung jawab:

```text
build Actor input
start collection
retrieve result
normalize business
normalize review
```

## `YouTubeService`

Menangani:

```text
search video
get comments
pagination
normalize video
normalize comments
```

Jangan menempatkan semua logic pada satu `ApiService` besar.

---

# 16. External HTTP Client

Gunakan HTTP client yang sudah tersedia di Laravel/project.

Untuk Apify dan YouTube:

```text
Laravel application
        ↓
HTTP client
        ↓
External API
```

Jangan menambahkan library HTTP baru apabila framework sudah menyediakan fungsi yang dibutuhkan.

---

# 17. Apify Workflow

Google Maps collection menggunakan:

```text
compass/crawler-google-places
```

Baseline flow:

```text
Laravel
    ↓
POST /run Actor
    ↓
Apify Run ID
    ↓
Poll Run Status
    ↓
Run Succeeded
    ↓
Read Dataset
    ↓
Normalize
    ↓
Persist
```

Application harus menyimpan:

```text
external_run_id
```

pada `collection_runs`.

---

# 18. Apify Polling

Polling diperlukan jika Actor belum selesai.

Konsep:

```text
running
   ↓
check status
   ↓
still running?
   ├── yes → wait → check again
   └── no
        ↓
     succeeded
        ↓
     dataset
```

Polling harus memiliki batas.

Jangan melakukan polling selamanya.

Jika Actor tidak selesai setelah batas waktu yang wajar:

```text
collection_run = failed
```

dan error harus dicatat.

Nilai timeout harus configurable.

Jangan hard-code timeout ke berbagai tempat.

---

# 19. Apify Retry

Retry hanya digunakan untuk error sementara.

Contoh yang dapat dipertimbangkan:

```text
network timeout
temporary 5xx
temporary connection failure
```

Jangan melakukan retry otomatis tanpa batas terhadap:

```text
invalid token
invalid Actor input
quota exceeded
Actor configuration error
```

Baseline:

```text
maximum retry = 2
```

Setelah retry habis, collection menjadi:

```text
failed
```

---

# 20. Apify Cost Control

Development harus dimulai dengan collection kecil.

Baseline:

```text
maxCrawledPlacesPerSearch = 3–5
maxReviews = 10
```

Setelah pipeline stabil, dapat dinaikkan menjadi:

```text
maxCrawledPlacesPerSearch = 5
maxReviews = 10–20
```

Jangan menjalankan collection besar ketika sedang debugging.

Setiap run eksternal harus memiliki alasan.

---

# 21. YouTube API Workflow

Flow:

```text
Laravel
    ↓
YouTube Search
    ↓
Video IDs
    ↓
Comment Threads
    ↓
Comments
    ↓
Normalize
    ↓
Database
```

Query awal:

```text
keyword + location
```

Contoh:

```text
"kopi Semarang"
```

---

# 22. YouTube Result Limit

Baseline:

```text
3–5 videos
```

Komentar:

```text
10–20 comments/video
```

Jangan mengambil seluruh halaman komentar saat development.

Tujuan tahap awal adalah membuktikan pipeline, bukan mengumpulkan dataset besar.

---

# 23. YouTube Pagination

Pagination menggunakan `nextPageToken`.

Flow:

```text
Request page 1
      ↓
nextPageToken?
 ┌────┴─────┐
 no         yes
 ↓           ↓
finish    request page 2
```

Gunakan batas maksimum halaman.

Contoh konsep:

```text
MAX_COMMENT_PAGES = 2
```

Nilai aktual harus configurable.

Jangan melakukan:

```text
while(nextPageToken)
```

tanpa batas.

---

# 24. YouTube Quota Protection

Aplikasi harus membatasi:

```text
search count
video count
comment pages
```

Hindari:

```text
setiap refresh halaman
    ↓
call YouTube API
```

Data feed harus berasal dari database.

API hanya dipanggil saat collection dilakukan.

---

# 25. Feed Architecture

Feed:

```text
Browser
   ↓
Laravel Controller
   ↓
MySQL
   ↓
Opinions
   ↓
HTML
```

Bukan:

```text
Browser
   ↓
Google Maps API
   ↓
YouTube API
```

Data eksternal tidak boleh dipanggil setiap kali user membuka feed.

---

# 26. Collection Flow

Saat pengguna menekan:

```text
Mulai Pengumpulan
```

backend:

```text
validate input
     ↓
create/find CollectionTarget
     ↓
create CollectionRun Google Maps
     ↓
create CollectionRun YouTube
     ↓
dispatch Jobs
```

Jobs kemudian berjalan secara asynchronous.

---

# 27. Combined Collection Status

Karena Google Maps dan YouTube memiliki run terpisah, status halaman collection perlu menggabungkan:

```text
Google Maps Run
YouTube Run
```

Contoh:

```text
Google Maps
running

YouTube
success
```

Overall status:

```text
running
```

Jika keduanya selesai:

```text
Google Maps: success
YouTube: success

Overall: success
```

Jika satu gagal:

```text
Google Maps: success
YouTube: failed

Overall: partial_failed
```

`partial_failed` dapat digunakan hanya pada presentation/application layer.

Database `collection_runs.status` tetap menggunakan:

```text
pending
running
success
failed
```

---

# 28. Collection Result Summary

Setiap run menyimpan:

```text
items_found
items_saved
items_duplicate
```

Contoh UI:

```text
Google Maps
Found: 42
New: 35
Duplicate: 7

YouTube
Found: 50
New: 43
Duplicate: 7
```

Summary tidak perlu menghitung ulang database setiap kali status dibuka.

---

# 29. Empty Results

Empty result bukan error.

Contoh:

```text
keyword = "contohxyzzz"
```

Google Maps:

```text
0 businesses
```

YouTube:

```text
0 videos
```

Run dapat tetap:

```text
success
```

dengan:

```text
items_found = 0
items_saved = 0
```

---

# 30. Error Handling

External error harus diterjemahkan menjadi status yang dapat dipahami aplikasi.

Contoh:

```text
Apify invalid token
→ failed

YouTube quota exceeded
→ failed

Comments disabled
→ video skipped

No result
→ success with 0 items
```

Error teknis lengkap disimpan di log atau `error_message`.

UI hanya perlu menampilkan pesan yang aman dan ringkas.

Jangan menampilkan credential atau raw response berisi token kepada user.

---

# 31. Logging

Gunakan Laravel logging.

Contoh event penting:

```text
collection_started
collection_completed
collection_failed
apify_run_started
apify_run_failed
youtube_request_failed
opinion_duplicate
```

Namun jangan membuat sistem logging custom yang kompleks.

Laravel application log sudah cukup untuk MVP.

---

# 32. Sensitive Information in Logs

Jangan log:

```text
APIFY_TOKEN
YOUTUBE_API_KEY
Authorization header
full credential
```

Jangan log seluruh response external jika dapat berisi informasi pribadi yang tidak diperlukan.

Untuk debugging, log metadata minimal:

```text
run_id
source
status
item_count
error_type
```

---

# 33. Testing Strategy

Testing MVP harus fokus pada risk terbesar:

```text
data correctness
deduplication
API integration
status handling
```

Tidak perlu membuat ratusan test sebelum collection berjalan.

---

# 34. Unit Tests

Minimum unit test:

### Google Maps normalizer

Input:

```text
Actor review output
```

Expected:

```text
Opinion attributes
```

### YouTube normalizer

Input:

```text
YouTube comment output
```

Expected:

```text
Opinion attributes
```

### Deduplication

Input duplicate external ID.

Expected:

```text
one database record
```

---

# 35. Feature Tests

Minimum:

```text
POST /collections
```

Expected:

```text
validation berhasil
CollectionTarget dibuat
CollectionRun dibuat
Job di-dispatch
```

Feed:

```text
GET /opinions
```

Expected:

```text
HTTP 200
opinions tampil
pagination bekerja
```

Filter:

```text
GET /opinions?source=google_maps
```

Expected:

```text
hanya Google Maps
```

---

# 36. External API Tests

Jangan memanggil API asli pada setiap automated test.

Gunakan HTTP fake/mock untuk:

```text
Apify
YouTube
```

Tujuan:

* test deterministic;
* tidak menghabiskan kredit;
* tidak menghabiskan quota;
* tidak bergantung internet.

Actual API diuji melalui smoke test manual/integration test terbatas.

---

# 37. Smoke Test Google Maps

Smoke test menggunakan Apify nyata.

Konfigurasi:

```text
1 keyword
1 location
2–3 businesses
5–10 reviews/business
```

Verifikasi:

```text
Actor run berhasil
dataset tersedia
review text tersedia
review ID tersedia
rating tersedia
Laravel menyimpan data
```

Smoke test tidak dijalankan berulang-ulang oleh automated test suite.

---

# 38. Smoke Test YouTube

Konfigurasi:

```text
1 keyword
3 videos
10 comments/video
```

Verifikasi:

```text
search berhasil
video ID tersedia
comment request berhasil
comment ID tersedia
content tersedia
database menyimpan data
```

Perhatikan quota project.

---

# 39. Deduplication Test

Scenario:

```text
Run 1
→ 10 opinions

Run 2 dengan response yang sama
→ 10 duplicate
```

Expected database:

```text
10 opinions
```

bukan:

```text
20 opinions
```

Test ini wajib sebelum MVP dianggap stabil.

---

# 40. Error Test

Minimum:

### Apify

Simulasikan:

```text
invalid response
HTTP failure
run failed
```

Expected:

```text
CollectionRun = failed
error_message terisi
```

### YouTube

Simulasikan:

```text
quota exceeded
invalid API key
empty result
comments unavailable
```

Expected:

```text
error sesuai kondisi
collection tidak crash
```

---

# 41. Manual End-to-End Test

Scenario utama:

```text
Keyword:
kopi

Location:
Semarang
```

Flow:

```text
submit form
     ↓
Google Maps collection
     ↓
YouTube collection
     ↓
jobs selesai
     ↓
database terisi
     ↓
feed tampil
     ↓
sentiment diproses
     ↓
indicator tampil
```

Acceptance:

```text
tidak ada duplicate
tidak ada data source yang tertukar
feed menampilkan source yang benar
rating hanya muncul untuk Google Maps
```

---

# 42. Git Workflow

Gunakan branch fitur/task.

Contoh:

```text
main
 │
 └── feature/mvp-database
```

Lalu:

```text
feature/mvp-google-maps
feature/mvp-youtube
feature/mvp-feed
feature/mvp-sentiment
```

Jangan menggabungkan banyak fitur tidak berhubungan dalam satu commit besar.

---

# 43. Commit Strategy

Commit harus mencerminkan perubahan yang jelas.

Contoh:

```text
feat: add collection target and run migrations
feat: add source and opinion models
feat: integrate Google Maps collection
feat: integrate YouTube comments
feat: add opinion feed
fix: prevent duplicate opinions
test: add collection normalization tests
```

Hindari commit:

```text
update project
fix things
final
latest
changes
```

---

# 44. Agent Task Workflow

Coding agent tidak boleh diberikan seluruh MVP sebagai satu task implementasi.

Gunakan urutan:

```text
Task 0
Repository audit

Task 1
Database

Task 2
Google Maps integration

Task 3
YouTube integration

Task 4
Deduplication + collection status

Task 5
Feed

Task 6
Sentiment

Task 7
Indicators

Task 8
Validation / demo preparation
```

Setiap task harus memiliki:

```text
Goal
Allowed files
Implementation requirements
Out of scope
Tests
Acceptance criteria
```

---

# 45. Agent Working Rules

Agent harus:

1. membaca `AGENTS.md`;
2. membaca dokumen yang relevan sebelum coding;
3. memahami existing code sebelum mengubahnya;
4. membuat perubahan sekecil mungkin;
5. menjalankan test yang relevan;
6. melaporkan file yang diubah;
7. melaporkan test yang dijalankan;
8. melaporkan asumsi atau blocker.

Agent tidak boleh:

1. melakukan refactor global tanpa requirement;
2. mengganti framework;
3. menambahkan dependency yang tidak diperlukan;
4. mengubah database di luar task;
5. menghapus existing functionality tanpa alasan;
6. membuat abstraction kompleks tanpa kebutuhan.

---

# 46. Allowed Change Boundary

Pada setiap task, agent harus menganggap file di luar scope sebagai read-only kecuali perubahan benar-benar diperlukan.

Contoh:

Task:

```text
Google Maps integration
```

Boleh:

```text
GoogleMapsService
ApifyService
Google Maps Job
migration jika memang belum tersedia
```

Tidak boleh sekaligus:

```text
ubah seluruh frontend
refactor authentication
ubah routing yang tidak terkait
upgrade Laravel
ganti CSS framework
```

---

# 47. Agent Response Format

Setelah menyelesaikan task, agent harus memberikan ringkasan:

```text
Implemented:
- ...

Changed:
- ...

Tests:
- ...

Result:
PASS / PARTIAL / BLOCKED

Known issues:
- ...
```

Tidak perlu membuat laporan panjang.

---

# 48. Handling Uncertainty

Jika agent menemukan informasi yang belum diketahui:

```text
Actor field berubah
API behavior tidak sesuai dokumentasi
existing architecture berbeda
```

agent harus:

1. memeriksa source of truth;
2. mencari implementasi existing;
3. menggunakan asumsi minimum;
4. mencatat asumsi.

Jangan mengarang field API.

---

# 49. External API Documentation

Jika API atau Actor berubah:

```text
1. verify current documentation
2. update DATA_SOURCES.md if required
3. update implementation
4. update tests
```

Jangan hanya memperbaiki code tanpa memperbarui dokumentasi apabila keputusan teknis berubah.

---

# 50. Local Development Without External API

Developer harus tetap dapat mengembangkan UI tanpa API eksternal.

Gunakan seeded/mock data:

```text
Google Maps sample opinion
YouTube sample opinion
```

Sehingga:

```text
Feed development
```

tidak bergantung pada:

```text
Apify credit
YouTube quota
internet connection
```

---

# 51. External API Integration Boundary

Pisahkan:

```text
External DTO / Response
```

dari:

```text
Internal Opinion
```

Jangan menyebarkan struktur response Apify atau YouTube ke seluruh aplikasi.

Contoh:

```text
Apify field:
publishedAtDate

       ↓

GoogleMapsNormalizer

       ↓

Internal:
published_at
```

Dengan demikian jika Actor berubah, perubahan terisolasi pada integration layer.

---

# 52. Dependency Policy

Jangan menambahkan package hanya untuk:

```text
HTTP request sederhana
JSON parsing
string manipulation
pagination sederhana
```

Gunakan kemampuan Laravel/PHP terlebih dahulu.

Package baru hanya boleh ditambahkan jika:

* benar-benar dibutuhkan;
* tidak tersedia pada existing stack;
* memberikan manfaat yang jelas;
* tidak menambah complexity yang tidak proporsional.

---

# 53. Performance Baseline

MVP tidak membutuhkan optimization skala besar.

Target:

```text
feed response cepat untuk dataset kecil
collection asynchronous
database query tidak N+1
pagination digunakan
```

Jangan melakukan premature optimization seperti:

```text
Redis cache untuk seluruh database
Elasticsearch
database sharding
queue cluster
```

---

# 54. Security Baseline

Minimum:

```text
API credentials berada di .env
CSRF aktif untuk web form
input keyword/location divalidasi
output user data di-escape
raw external response tidak langsung dirender sebagai HTML
```

Jangan menampilkan raw API response kepada browser.

---

# 55. Input Validation

Minimum:

```text
keyword:
required
string
reasonable max length

location:
nullable/string
reasonable max length
```

Jangan menerima input berukuran tidak terbatas.

Contoh:

```text
keyword max 255 characters
location max 255 characters
```

Nilai aktual dapat mengikuti schema database.

---

# 56. Queue Failure Recovery

Jika job gagal:

```text
CollectionRun.status = failed
```

`error_message` harus diperbarui.

Jangan meninggalkan status:

```text
running
```

selamanya.

Jika Laravel queue menyediakan failed job handling, manfaatkan mekanisme framework.

---

# 57. Idempotency

Job collection harus sebisa mungkin idempotent.

Menjalankan job yang sama dua kali tidak boleh menghasilkan duplicate opinion.

Protection utama:

```text
database unique constraint
```

Protection tambahan:

```text
upsert/updateOrCreate
```

---

# 58. Development Checklist

Sebelum menganggap local environment siap:

```text
[ ] composer install berhasil
[ ] npm install berhasil
[ ] .env tersedia
[ ] database tersedia
[ ] migration berhasil
[ ] application dapat dijalankan
[ ] queue dapat dijalankan
[ ] test dapat dijalankan
[ ] APIFY_TOKEN tersedia
[ ] YOUTUBE_API_KEY tersedia
```

---

# 59. Integration Checklist

Google Maps:

```text
[ ] Actor ID benar
[ ] token tersedia
[ ] input keyword benar
[ ] location benar
[ ] place limit aktif
[ ] review limit aktif
[ ] dataset dapat dibaca
[ ] review ID tersedia
[ ] review text tersedia
```

YouTube:

```text
[ ] API key tersedia
[ ] API enabled
[ ] search request berhasil
[ ] video ID tersedia
[ ] comment request berhasil
[ ] comment ID tersedia
[ ] pagination terbatas
[ ] quota error ditangani
```

---

# 60. Pre-Merge Checklist

Sebelum merge task:

```text
[ ] scope task terpenuhi
[ ] tidak ada perubahan unrelated
[ ] migration berhasil
[ ] test relevant berhasil
[ ] external API smoke test berhasil jika diperlukan
[ ] duplicate test berhasil
[ ] no secret committed
[ ] no obvious debug code
[ ] documentation diperbarui jika keputusan berubah
```

---

# 61. Definition of Done — Development

Development MVP dianggap sehat apabila:

```text
✓ project dapat dijalankan dari clean environment
✓ database dapat dibuat dari migration
✓ queue dapat dijalankan
✓ credential external dapat dikonfigurasi
✓ Google Maps collection dapat dijalankan
✓ YouTube collection dapat dijalankan
✓ failure tercatat
✓ duplicate dapat dicegah
✓ feed membaca database
✓ automated tests tidak bergantung API external
✓ smoke test external berhasil
```

---

# 62. Prioritas Saat Terjadi Masalah

Jika terdapat masalah, urutan diagnosis:

```text
1. Input
2. Configuration
3. Authentication
4. External API
5. Response parsing
6. Normalization
7. Database
8. Queue
9. UI
```

Jangan langsung mengubah UI jika masalah sebenarnya berada pada API atau database.

---

# 63. Jangan Menutupi Error

Agent tidak boleh melakukan:

```text
try {
    ...
} catch {
    return [];
}
```

hanya untuk membuat halaman terlihat berhasil.

Error harus:

* dicatat;
* dibedakan dari empty result;
* disampaikan ke collection status.

Silencing error dapat membuat data terlihat kosong padahal collection sebenarnya gagal.

---

# 64. Observability Minimum

Untuk setiap collection, developer harus dapat menjawab:

```text
Run apa?
Source apa?
Kapan dimulai?
Kapan selesai?
Berhasil atau gagal?
External run ID apa?
Berapa item ditemukan?
Berapa item baru?
Berapa duplicate?
Jika gagal, kenapa?
```

Informasi ini berasal dari `collection_runs` dan application logs.

Tidak perlu membangun monitoring dashboard khusus.

---

# 65. Scope Change Process

Jika selama development muncul kebutuhan baru:

```text
Requirement baru
       ↓
Apakah masuk MVP?
       ├── tidak → backlog
       └── ya
            ↓
Update docs/MVP.md
            ↓
Update relevant document
            ↓
Tracker
            ↓
Implementation
```

Agent tidak boleh memasukkan scope baru hanya karena mudah dilakukan.

---

# 66. Prioritas Token Coding Agent

Untuk menjaga penggunaan token tetap rendah:

1. Agent membaca dokumen yang relevan saja.
2. Agent tidak perlu membaca seluruh repository pada setiap task.
3. Agent memeriksa file yang relevan sebelum melakukan perubahan.
4. Agent tidak membuat ulang file yang tidak berubah.
5. Agent tidak melakukan full refactor.
6. Agent menjalankan test yang relevan dengan task.
7. Agent menghindari output verbose.
8. Agent melaporkan perubahan secara ringkas.

Contoh:

Task Google Maps:

```text
Read:
AGENTS.md
docs/MVP.md
docs/DATA_SOURCES.md
docs/DATA_MODEL.md
relevant Laravel files
```

Tidak perlu membaca seluruh project jika tidak dibutuhkan.

---

# 67. Rule untuk Context Management

Ketika task selesai:

```text
implementation
↓
test
↓
summary
```

Task berikutnya dimulai dari dokumen dan file yang relevan.

Jangan membawa seluruh debugging history ke prompt task berikutnya jika tidak diperlukan.

---

# 68. Development Philosophy

MVP menggunakan pendekatan:

```text
Small change
    ↓
Run test
    ↓
Validate
    ↓
Commit
    ↓
Next change
```

bukan:

```text
Large implementation
    ↓
Large refactor
    ↓
Large test
    ↓
Large debugging session
```

Tujuan utama adalah menjaga perubahan dapat ditelusuri.

---

# 69. Final Development Flow

Flow development lengkap:

```text
Repository Audit
       ↓
Database
       ↓
Google Maps Integration
       ↓
YouTube Integration
       ↓
Normalization
       ↓
Deduplication
       ↓
Collection Status
       ↓
Feed
       ↓
Sentiment
       ↓
Indicators
       ↓
End-to-End Test
       ↓
Demo Preparation
```

Setiap tahap harus dapat berdiri sendiri dan dapat diuji sebelum tahap berikutnya dimulai.

---

# 70. Single Source of Truth

Pembagian dokumen:

```text
AGENTS.md
→ aturan umum coding agent

docs/MVP.md
→ scope dan product requirement

docs/DATA_SOURCES.md
→ API, Actor, input/output dan source constraints

docs/DATA_MODEL.md
→ database dan data integrity

docs/DEVELOPMENT.md
→ workflow development, setup dan testing

docs/TRACKER.md
→ status implementasi
```

Agent harus membaca dokumen yang relevan terhadap task.

Jika terdapat konflik teknis:

```text
source API official
    >
DATA_SOURCES.md
    >
implementation
```

Jika terdapat konflik scope:

```text
docs/MVP.md
    >
agent assumption
```

Jika terdapat konflik database:

```text
docs/DATA_MODEL.md
    >
implementation
```

Perubahan terhadap source of truth harus dilakukan secara eksplisit.
