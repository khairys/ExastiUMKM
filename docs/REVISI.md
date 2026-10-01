# RF-10 — Async Collection, Progressive Processing & YouTube Relevance

## 1. Tujuan Dokumen

Dokumen ini mendefinisikan revisi arsitektur collection untuk proyek:

**Pemantau Sentimen Inovasi UMKM**

Revisi ini dibuat berdasarkan kondisi implementasi repository saat ini dan ditujukan untuk menyelesaikan dua masalah utama:

1. proses collection masih berjalan langsung di dalam HTTP request sehingga dapat terkena PHP `max_execution_time`;
2. komentar YouTube tidak semuanya relevan dengan produk/objek yang sedang dipantau sehingga sentiment dapat salah menganalisis opini terhadap video, creator, atau percakapan umum.

Revisi ini juga mempersiapkan sistem agar dapat menangani collection yang lebih besar pada tahap setelah MVP tanpa mengubah arsitektur utama.

Target arsitektur:

```text
User
  ↓
Submit Collection
  ↓
HTTP Request selesai cepat
  ↓
Queue
  ↓
Worker
  ├── Google Maps
  └── YouTube
         ↓
     Normalization
         ↓
     Relevance
         ↓
     Sentiment
         ↓
       Database
         ↓
    Dashboard polling status
```

Prinsip utama:

> HTTP request harus cepat. Pekerjaan eksternal yang dapat berlangsung lama harus berjalan di queue worker.

---

# 2. Status Dokumen

Dokumen ini merupakan revisi arsitektur collection setelah baseline MVP.

Scope utama:

```text
RF-10.1  Async Collection
RF-10.2  Run Lifecycle & Progress
RF-10.3  Progressive Persistence
RF-10.4  YouTube Relevance Filtering
RF-10.5  Retry & Idempotency
RF-10.6  Collection Status UI
RF-10.7  Queue Safety
```

Dokumen ini menjadi acuan implementasi coding agent untuk perubahan terkait collection dan relevansi YouTube.

Perubahan yang tidak diperlukan untuk tujuan di atas tidak boleh dimasukkan dalam RF ini.

---

# 3. Audit Kondisi Repository Saat Ini

Audit dilakukan terhadap implementasi repository yang sedang ada.

File penting yang diperiksa:

```text
app/Http/Controllers/DashboardController.php
app/Services/CollectionService.php
app/Services/GoogleMapsService.php
app/Services/YouTubeService.php
app/Services/SentimentService.php
app/Jobs/CollectGoogleMapsJob.php
app/Jobs/CollectYouTubeJob.php
app/Models/CollectionRun.php
app/Models/Opinion.php
resources/views/dashboard.blade.php
routes/web.php
config/queue.php
database/migrations/*
.env.example
docs/MVP.md
docs/DATA_MODEL.md
docs/DEVELOPMENT.md
docs/TRACKER.md
```

## 3.1 Queue infrastructure sebenarnya sudah tersedia

Repository sudah memiliki:

```text
CollectGoogleMapsJob
CollectYouTubeJob
```

dan keduanya telah mengimplementasikan:

```php
ShouldQueue
```

Repository juga sudah menggunakan:

```env
QUEUE_CONNECTION=database
```

serta migration queue `jobs`, `job_batches`, dan `failed_jobs` sudah tersedia.

Jadi RF ini **tidak perlu membangun sistem queue dari nol**.

Masalahnya adalah queue tersebut belum dipakai sebagai jalur utama collection.

---

# 4. Masalah Arsitektur Saat Ini

## 4.1 Controller masih synchronous

`DashboardController@collect()` saat ini melakukan:

```php
$this->collectionService->execute(...)
```

langsung dari HTTP request.

Flow saat ini:

```text
POST /collect
   ↓
Controller
   ↓
CollectionService::execute()
   ↓
Google Maps API / Apify
   ↓
database
   ↓
YouTube API
   ↓
database
   ↓
SentimentService
   ↓
return response
```

Artinya browser menunggu seluruh proses.

Ini merupakan sumber utama masalah timeout.

---

## 4.2 `CollectionService::execute()` sekaligus membuat run dan mengeksekusi pekerjaan

Saat ini method `execute()`:

1. membuat `CollectionRun`;
2. mengubah status menjadi `running`;
3. memanggil API;
4. memproses data;
5. menyimpan data;
6. mengubah status menjadi `success` atau `failed`.

Struktur ini cocok untuk synchronous execution, tetapi tidak cocok untuk queue architecture.

Untuk queue, lifecycle harus dipisahkan:

```text
Create Run
   ↓
Dispatch Job
   ↓
Worker Execute Run
```

---

## 4.3 Queue job saat ini sebenarnya hanya wrapper

Saat ini job kurang lebih hanya:

```php
return $service->execute(...);
```

Akibatnya jika controller tetap memanggil `execute()` langsung, keberadaan job tidak memberikan manfaat.

RF ini harus mengubah pola menjadi:

```text
Controller
   ↓
create run
   ↓
dispatch job
   ↓
return immediately
```

dan:

```text
Queue Worker
   ↓
execute existing run
```

---

## 4.4 YouTube menampung semua hasil sebelum persistence

`YouTubeService::collect()` saat ini melakukan:

```text
search videos
   ↓
video 1 → ambil seluruh comments
   ↓
video 2 → ambil seluruh comments
   ↓
video 3 → ambil seluruh comments
   ↓
return seluruh array
   ↓
CollectionService persist
```

Ini berarti data belum masuk database sampai proses collection selesai.

RF ini mengubahnya menjadi:

```text
search videos
   ↓
video 1
   ↓
comments
   ↓
normalize
   ↓
relevance
   ↓
sentiment
   ↓
save

video 2
   ↓
comments
   ↓
normalize
   ↓
relevance
   ↓
sentiment
   ↓
save
```

Dengan demikian hasil dapat masuk database lebih awal.

---

# 5. Masalah YouTube

Tidak semua komentar pada sebuah video membahas produk.

Contoh:

```text
"Martabaknya enak banget"
```

relevan.

```text
"Bang kameranya pakai apa?"
```

tidak relevan terhadap produk.

```text
"Videonya makin bagus"
```

tidak relevan terhadap produk.

```text
"Harganya mahal sekarang"
```

kemungkinan relevan, tetapi tidak menyebut nama produk.

```text
"wkwkwk bagian belakang lucu"
```

tidak relevan.

Karena itu pipeline tidak boleh langsung:

```text
YouTube Comment
    ↓
Sentiment
```

Pipeline baru:

```text
YouTube Comment
    ↓
Relevance Classification
    ↓
┌─────────────┬──────────────┬──────────────┐
│ relevant    │ uncertain    │ irrelevant   │
└──────┬──────┴──────────────┴──────────────┘
       │
       ▼
   Sentiment
```

---

# 6. Prinsip Pengambilan Data YouTube

Jangan mengambil seluruh komentar sebuah video tanpa batas.

Jangan pula menggunakan keyword sebagai satu-satunya filter.

Gunakan prinsip:

> Controlled over-collection → relevance filtering.

Artinya sistem mengambil kandidat dalam jumlah terbatas yang lebih besar dari estimasi jumlah opini relevan, kemudian memfilter kandidat tersebut.

Contoh:

```text
50 komentar kandidat
        ↓
30 irrelevant
10 uncertain
10 relevant
```

Ini lebih baik daripada:

```text
10 komentar
↓
langsung dianggap relevan
```

tetapi juga lebih baik daripada:

```text
10.000 komentar
↓
baru difilter
```

karena API quota, waktu, storage, dan processing tetap merupakan constraint.

---

# 7. Target Arsitektur Baru

Arsitektur akhir yang ditargetkan:

```text
                         USER
                           │
                           ▼
                    Collection Form
                           │
                           ▼
                     POST /collect
                           │
             ┌─────────────┴─────────────┐
             │                           │
             ▼                           ▼
        Create Run                  Create Run
      Google Maps                   YouTube
             │                           │
             ▼                           ▼
        Dispatch Job                 Dispatch Job
             │                           │
             └─────────────┬─────────────┘
                           │
                           ▼
                    HTTP 202 / redirect
                           │
                           ▼
                    Dashboard Loading
                           │
                           ▼
                  Poll Internal Status
                           │
                           │
              ┌────────────┴────────────┐
              ▼                         ▼
        Google Maps Worker          YouTube Worker
              │                         │
              ▼                         ▼
        Apify Actor                 Search Videos
              │                         │
              ▼                         ▼
        Dataset selesai             Comments
              │                         │
              ▼                         ▼
        Normalize                   Normalize
              │                         │
              ▼                         ▼
        Persist                     Relevance
              │                         │
              ▼                         ▼
        Sentiment                   Sentiment
              │                         │
              └────────────┬────────────┘
                           ▼
                      Run Success
                           │
                           ▼
                  Dashboard Refresh
```

---

# 8. Run Status Tetap Menggunakan Status Lama

Jangan mengganti status database menjadi terlalu banyak status baru.

Gunakan:

```text
pending
running
success
failed
```

Makna baru:

### pending

Job telah dibuat tetapi belum dikerjakan worker.

```text
HTTP request selesai
↓
job berada di queue
```

### running

Worker sedang menjalankan collection.

### success

Collection selesai dan seluruh pipeline wajib untuk run tersebut telah berhasil:

```text
collection
↓
normalization
↓
relevance
↓
sentiment
```

### failed

Run gagal setelah retry atau terjadi error yang tidak dapat ditangani.

---

# 9. Tambahkan `phase`

Karena `status` hanya menjelaskan lifecycle kasar, tambahkan field:

```text
phase
```

Nilai:

```text
queued
collecting
persisting
analyzing
completed
failed
```

Contoh:

```text
status = running
phase = collecting
```

berarti worker sedang mengambil data dari API.

```text
status = running
phase = persisting
```

berarti data sedang ditulis ke database.

```text
status = running
phase = analyzing
```

berarti relevance/sentiment sedang diproses.

Tidak perlu membuat status baru seperti:

```text
collecting
processing
analyzing
```

di kolom `status`.

Gunakan `status` untuk lifecycle dan `phase` untuk aktivitas saat ini.

---

# 10. Tambahkan Counter Relevance

`collection_runs` saat ini mempunyai:

```text
items_found
items_saved
items_duplicate
```

Tambahkan:

```text
items_relevant
items_irrelevant
items_uncertain
```

Contoh:

```text
items_found       = 50
items_saved       = 47
items_duplicate   = 3

items_relevant    = 18
items_irrelevant  = 24
items_uncertain   = 5
```

Counter tersebut digunakan untuk:

* progress UI;
* debugging;
* evaluasi kualitas YouTube;
* melihat berapa banyak noise yang berhasil disaring.

---

# 11. Tambahkan Progress Sederhana

Tambahkan:

```text
progress_current
progress_total
```

Field ini digunakan untuk unit level source.

Untuk YouTube:

```text
progress_current = 2
progress_total = 5
```

berarti 2 dari 5 video telah diproses.

Untuk Google Maps, Actor saat ini tidak memberikan progress yang cukup reliable untuk ditampilkan sebagai persentase granular.

Maka:

```text
progress_total = NULL
```

selama actor masih berjalan.

UI harus menampilkan:

```text
Sedang mengambil data dari Google Maps...
```

dengan indikator loading indeterminate.

Jangan membuat progress palsu seperti:

```text
70%
```

jika sistem tidak benar-benar mengetahui progress tersebut.

---

# 12. Perubahan Database `collection_runs`

Tambahkan migration baru, jangan mengedit migration lama yang sudah pernah dijalankan.

Kolom tambahan:

```text
phase                VARCHAR(30)
progress_current     INT UNSIGNED
progress_total       INT UNSIGNED NULL
items_relevant       INT UNSIGNED
items_irrelevant     INT UNSIGNED
items_uncertain      INT UNSIGNED
```

Default:

```text
phase = queued
progress_current = 0
progress_total = NULL
items_relevant = 0
items_irrelevant = 0
items_uncertain = 0
```

Index yang relevan:

```text
index(status)
index(phase)
```

Tidak perlu membuat index pada setiap counter.

---

# 13. Perubahan `CollectionRun` Model

Tambahkan field ke `$fillable`:

```php
'phase',
'progress_current',
'progress_total',
'items_relevant',
'items_irrelevant',
'items_uncertain',
```

Tambahkan cast integer:

```php
'progress_current' => 'integer',
'progress_total' => 'integer',
'items_relevant' => 'integer',
'items_irrelevant' => 'integer',
'items_uncertain' => 'integer',
```

---

# 14. Pisahkan Lifecycle `CollectionService`

`CollectionService` tidak boleh lagi memiliki satu method yang sekaligus:

```text
create run
+
execute API
```

Ubah konsep API menjadi minimal:

```php
createRun(...)
queueRun(...)
executeRun(...)
```

Contoh tanggung jawab:

### `createRun()`

Hanya:

```text
validasi source
buat CollectionRun
status = pending
phase = queued
```

Tidak memanggil API eksternal.

### `queueRun()`

Melakukan:

```text
createRun
↓
dispatch job
↓
return run
```

Tidak menunggu API.

### `executeRun()`

Hanya dipanggil oleh queue job.

Melakukan:

```text
running
↓
collect
↓
normalize
↓
persist
↓
relevance
↓
sentiment
↓
success
```

---

# 15. `CollectionRun` Harus Dibuat Sebelum Dispatch

Ini merupakan aturan penting.

Jangan melakukan:

```text
dispatch job
↓
job membuat CollectionRun
```

karena browser tidak langsung mengetahui run ID.

Gunakan:

```text
Controller
↓
CollectionService::createRun()
↓
run ID 123
↓
dispatch Job(run #123)
↓
return run #123
```

Dengan begitu UI dapat langsung mengetahui:

```text
Google Maps Run #123
YouTube Run #124
```

dan melakukan polling status.

---

# 16. Perubahan `CollectGoogleMapsJob`

Job baru harus menerima:

```php
CollectionRun $run
array $options
```

bukan hanya `CollectionTarget`.

Konseptual:

```php
class CollectGoogleMapsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 900;

    public function __construct(
        public CollectionRun $run,
        public array $options = []
    ) {}

    public function handle(CollectionService $service): void
    {
        $service->executeRun($this->run, $this->options);
    }

    public function failed(\Throwable $exception): void
    {
        // mark run failed
    }
}
```

`CollectionTarget` dapat diambil melalui:

```php
$this->run->target
```

---

# 17. Perubahan `CollectYouTubeJob`

Gunakan pola yang sama:

```php
class CollectYouTubeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 600;

    public function __construct(
        public CollectionRun $run,
        public array $options = []
    ) {}

    public function handle(CollectionService $service): void
    {
        $service->executeRun($this->run, $this->options);
    }

    public function failed(\Throwable $exception): void
    {
        // mark run failed
    }
}
```

Nilai timeout dibuat cukup besar karena job sekarang tidak dibatasi oleh HTTP request.

Jangan menggunakan timeout 30 detik.

---

# 18. Queue Retry

Current job mempunyai:

```text
tries = 2
```

Pertahankan retry terbatas.

Gunakan backoff:

```text
30 detik
60 detik
```

Contoh konseptual:

```php
public function backoff(): array
{
    return [30, 60];
}
```

Jangan melakukan retry tak terbatas.

---

# 19. Queue Retry dan `retry_after`

Current `config/queue.php` menggunakan:

```text
DB_QUEUE_RETRY_AFTER = 90
```

sementara job Google Maps saat ini memiliki timeout:

```text
240
```

Konfigurasi ini tidak ideal.

Jika `retry_after` lebih kecil daripada waktu maksimum job, queue worker dapat menganggap job masih dapat diambil kembali ketika job lama belum selesai.

Untuk RF ini:

```env
DB_QUEUE_RETRY_AFTER=960
```

atau nilai lain yang secara pasti:

```text
retry_after > longest_job_timeout + safety margin
```

Target konfigurasi:

```text
Google Maps job timeout ≈ 900 sec
YouTube job timeout ≈ 600 sec
retry_after ≈ 960 sec
```

Nilai ini harus diletakkan pada environment/config, bukan hardcoded di banyak tempat.

---

# 20. Worker

Local development harus menggunakan:

```bash
php artisan queue:work
```

Worker harus benar-benar berjalan agar job dieksekusi.

Flow:

```text
Browser
   ↓
POST /collect
   ↓
jobs table
   ↓
queue:work
   ↓
job execution
```

Tanpa worker:

```text
run = pending
```

dan tidak akan berubah menjadi:

```text
running
```

---

# 21. Production Worker

Untuk deployment nyata, worker harus dijalankan sebagai proses managed.

Pilihan dapat berupa:

```text
Supervisor
systemd
container process manager
platform worker
```

Tidak diwajibkan menggunakan Redis untuk RF ini.

Database queue cukup untuk MVP dan deployment awal.

Redis hanya boleh diperkenalkan jika kebutuhan concurrency benar-benar meningkat.

---

# 22. Jangan Menaikkan `max_execution_time` sebagai Solusi Utama

Jangan menyelesaikan masalah dengan:

```text
30 sec → 300 sec
```

pada HTTP request.

Problem tetap:

```text
Browser menunggu
```

Target RF:

```text
HTTP request
≈ cepat

Queue job
≈ boleh lama
```

`max_execution_time` bukan mekanisme collection scaling.

---

# 23. `DashboardController@collect` Baru

Controller tidak boleh lagi memanggil:

```php
$this->collectionService->execute(...)
```

langsung.

Flow yang diinginkan:

```text
validate input
↓
find/create target
↓
for each selected source:
    queueRun(...)
↓
return 202 + run IDs
```

Contoh hasil JSON:

```json
{
    "message": "Collection berhasil dimasukkan ke queue.",
    "runs": [
        {
            "id": 12,
            "source_type": "google_maps",
            "status": "pending"
        },
        {
            "id": 13,
            "source_type": "youtube",
            "status": "pending"
        }
    ]
}
```

Gunakan:

```text
HTTP 202 Accepted
```

untuk request asynchronous.

---

# 24. Jangan Memanggil API Eksternal Saat Dashboard Dibuka

Tetap pertahankan aturan:

```text
GET /
```

hanya membaca database.

Tidak boleh:

```text
GET /
 ↓
YouTube API
 ↓
Google Maps API
```

External API hanya dijalankan ketika user menekan:

```text
Search / Collect
```

Status polling hanya membaca database lokal.

---

# 25. Status Endpoint

Tambahkan endpoint internal:

```text
GET /collection-runs/status
```

dengan query:

```text
?ids[]=12&ids[]=13
```

Contoh:

```text
GET /collection-runs/status?ids[]=12&ids[]=13
```

Response:

```json
{
    "runs": [
        {
            "id": 12,
            "source_type": "google_maps",
            "status": "running",
            "phase": "collecting",
            "progress_current": 0,
            "progress_total": null,
            "items_found": 0,
            "items_saved": 0,
            "items_duplicate": 0,
            "items_relevant": 0,
            "items_irrelevant": 0,
            "items_uncertain": 0
        },
        {
            "id": 13,
            "source_type": "youtube",
            "status": "pending",
            "phase": "queued"
        }
    ]
}
```

Satu endpoint digunakan untuk beberapa run sekaligus.

Jangan membuat browser memanggil:

```text
Google Maps status
YouTube status
```

secara terpisah.

Satu polling request cukup.

---

# 26. Polling UI

Tidak perlu WebSocket.

Gunakan JavaScript polling sederhana.

Rekomendasi:

```text
interval ≈ 1500–2000 ms
```

Flow:

```text
User submit
   ↓
fetch POST /collect
   ↓
dapat run IDs
   ↓
tampilkan loading
   ↓
GET /collection-runs/status
   ↓
update UI
   ↓
ulang
```

Stop polling jika seluruh run:

```text
success
```

atau:

```text
failed
```

Setelah semua selesai:

```text
refresh feed + indicators
```

cukup dengan:

```javascript
window.location.reload();
```

Tidak perlu membangun live feed WebSocket.

---

# 27. UI Loading

Setelah tombol Search ditekan:

```text
button disabled
```

ubah menjadi:

```text
Mengumpulkan...
```

Tampilkan status:

```text
Google Maps
● Sedang mengambil data...

YouTube
◌ Menunggu worker...
```

Contoh:

```text
Collection
────────────────────────
Google Maps
Sedang mengambil data dari Apify...
27 opini ditemukan

YouTube
Sedang mengambil komentar...
2 / 5 video diproses
```

Status harus berasal dari database, bukan simulasi timer.

Jangan membuat:

```text
10%
20%
30%
```

hanya dengan `setTimeout`.

---

# 28. Jika User Menutup Browser

Collection harus tetap berjalan.

Contoh:

```text
User klik Search
↓
job masuk queue
↓
user menutup browser
↓
worker tetap berjalan
↓
data tetap tersimpan
```

Ini merupakan keuntungan utama queue.

Ketika user kembali membuka dashboard, data yang sudah selesai akan tersedia.

---

# 29. Progressive Persistence

Ini merupakan bagian penting.

Data tidak harus menunggu seluruh source selesai sebelum masuk database.

## Google Maps

Current Actor workflow:

```text
Start Actor
↓
poll
↓
Actor selesai
↓
download dataset
↓
persist dataset
```

Karena Apify Actor bekerja sebagai pekerjaan eksternal yang dikelola Apify, persistence dapat dilakukan setelah dataset tersedia.

Jangan memaksakan review-by-review streaming jika Actor tidak memberikan mekanisme tersebut pada implementasi sekarang.

## YouTube

Gunakan progressive persistence:

```text
search videos
↓
video 1
   ↓
comments
   ↓
persist
↓
video 2
   ↓
comments
   ↓
persist
↓
video 3
```

Jangan menunggu semua video selesai baru membuat record.

---

# 30. Perubahan `YouTubeService`

Current:

```text
collect()
    ↓
searchVideos()
    ↓
getVideoComments() x N
    ↓
return semua hasil
```

Ubah menjadi mekanisme yang memungkinkan persistence per video.

Implementasi dapat menggunakan callback:

```php
collect(
    keyword: ...,
    location: ...,
    maxVideos: ...,
    maxCommentsPerVideo: ...,
    onVideoCollected: function (array $video) {
        ...
    }
);
```

Flow:

```text
searchVideos()
↓
foreach video
    ↓
getVideoComments()
    ↓
onVideoCollected(video)
```

Callback akan dipakai `CollectionService`.

Tidak perlu membuat temporary giant array berisi seluruh collection.

---

# 31. Memory Safety

Target:

```text
1 video
→ comments
→ normalize
→ persist
→ release memory
```

bukan:

```text
100 video
→ 10.000 comments
→ giant PHP array
→ baru persist
```

Hal ini penting ketika dataset meningkat.

---

# 32. YouTube Pagination

Pertahankan pagination `nextPageToken`.

Tetapi pagination harus dibatasi oleh:

```text
maxOpinions
```

dan bukan:

```text
while(nextPageToken)
```

tanpa batas.

Contoh:

```text
maxComments = 50

page 1 → 20
page 2 → 20
page 3 → 10
STOP
```

Tidak boleh mengambil page tambahan setelah limit terpenuhi.

---

# 33. Controlled YouTube Collection

Parameter:

```text
maxVideos
maxCommentsPerVideo
```

tetap menjadi batas utama.

Nilai default MVP dapat tetap konservatif, misalnya:

```text
maxVideos = 2–3
maxCommentsPerVideo = 5–10
```

User dapat meningkatkan limit ketika ingin mengumpulkan dataset lebih besar.

Jangan menghapus limit hanya karena queue sudah digunakan.

Queue menyelesaikan masalah waktu request.

Queue tidak menghilangkan:

```text
API quota
network cost
storage
processing cost
```

---

# 34. Relevance Classification

Tambahkan service baru:

```text
app/Services/RelevanceService.php
```

Responsibility:

```text
comment
+
target context
+
video context
↓
relevance result
```

Output konseptual:

```php
[
    'status' => 'relevant',
    'score' => 5,
    'method' => 'rule_based',
    'reason' => 'keyword_match',
]
```

---

# 35. Relevance Status

Tambahkan pada `opinions`:

```text
relevance_status
```

Nilai:

```text
pending
relevant
uncertain
irrelevant
```

Makna:

### pending

Belum dilakukan relevance classification.

### relevant

Komentar dianggap membahas produk/objek yang dipantau.

### uncertain

Komentar mungkin relevan tetapi bukti tidak cukup.

### irrelevant

Komentar jelas tidak membahas objek yang dipantau.

---

# 36. Relevance Score

Tambahkan:

```text
relevance_score
```

Gunakan integer sederhana.

Score tidak dimaksudkan sebagai probabilitas machine learning.

Contoh:

```text
+4 direct keyword match
+2 target keyword token
+2 video context token
+1 product/context attribute
-3 creator/video discussion
-2 generic conversation
```

Score hanya alat bantu rule-based.

---

# 37. Relevance Method

Tambahkan:

```text
relevance_method
```

Untuk RF ini:

```text
rule_based
source_native
```

Google Maps dapat menggunakan:

```text
source_native
```

karena review Google Maps secara inheren berasal dari halaman bisnis yang sedang dipantau.

YouTube menggunakan:

```text
rule_based
```

---

# 38. Relevance Reason

Tambahkan:

```text
relevance_reason
```

Gunakan code yang pendek dan konsisten.

Contoh:

```text
keyword_match
context_match
attribute_match
creator_only
video_only
generic_comment
ambiguous
google_maps_review
```

Jangan menyimpan paragraf panjang sebagai reason.

---

# 39. Database Fields `opinions`

Tambahkan:

```text
relevance_status     VARCHAR(20)
relevance_score      SMALLINT NULL
relevance_method     VARCHAR(30) NULL
relevance_reason     VARCHAR(50) NULL
```

Tambahkan index:

```text
index(relevance_status)
```

Tidak perlu index pada semua field relevance.

---

# 40. Backfill Existing Data

Migration harus mempertimbangkan data yang sudah ada.

Untuk existing Google Maps opinions:

```text
relevance_status = relevant
relevance_method = source_native
relevance_reason = google_maps_review
```

Untuk existing YouTube opinions:

```text
relevance_status = pending
relevance_method = NULL
relevance_reason = NULL
```

Tujuannya agar data YouTube lama tidak otomatis dianggap relevan.

Data YouTube lama kemudian dapat diproses melalui relevance reprocessing.

---

# 41. Relevance Logic

`RelevanceService` menerima:

```text
comment content
target keyword
target location
video title
video description
source name
```

Context utama:

```text
target keyword
video title
video description
```

Location dapat menjadi context tambahan, bukan bukti utama.

---

# 42. Normalization Text

Sebelum scoring:

```text
lowercase
↓
normalize whitespace
↓
remove unnecessary punctuation
↓
tokenize
```

Contoh:

```text
"Martabak ABC!!! Enak banget."
```

menjadi bentuk yang dapat dibandingkan dengan:

```text
martabak
abc
enak
banget
```

---

# 43. Target Keyword Matching

Misalnya:

```text
keyword = martabak
```

Komentar:

```text
"Martabaknya enak."
```

harus dianggap cocok walaupun suffix berubah.

Normalisasi boleh menggunakan pendekatan sederhana seperti:

```text
martabak
martabaknya
martabaknya
```

tanpa harus membuat Indonesian stemming engine kompleks.

Untuk MVP, lakukan phrase/token matching yang sederhana dan dapat dipahami.

---

# 44. Context Matching

Misalnya video:

```text
Review Martabak ABC Semarang
```

Komentar:

```text
"Harganya memang agak mahal."
```

Tidak ada kata:

```text
martabak
```

tetapi memiliki konteks:

```text
harga
```

Maka:

```text
score = rendah/menengah
status = uncertain
```

Jangan langsung dipastikan relevant jika bukti belum cukup.

---

# 45. Direct Product Match

Contoh:

```text
"Martabak ABC enak banget."
```

memiliki:

```text
keyword match
+
product attribute
```

maka:

```text
status = relevant
```

---

# 46. Creator/Video Detection

Komentar seperti:

```text
"Bang editingnya keren."
"Videonya bagus."
"Thumbnailnya lucu."
"Kameranya pakai apa?"
```

harus mendapatkan penalti.

Contoh terms:

```text
video
videonya
editing
edit
kamera
thumbnail
channel
creator
subscribe
konten
```

Daftar dapat dikembangkan tetapi jangan terlalu panjang.

---

# 47. Generic Conversation Detection

Komentar seperti:

```text
wkwk
haha
first
hadir
siapa yang nonton
yang dari sini mana
```

dapat diberi penalti.

Tujuannya bukan mengenali seluruh bahasa internet.

Tujuannya hanya menangkap noise yang sangat jelas.

---

# 48. Relevance Threshold

Gunakan threshold sederhana.

Contoh baseline:

```text
score >= 3
→ relevant

score 1–2
→ uncertain

score <= 0
→ irrelevant
```

Threshold harus dibuat sebagai konfigurasi/service constant agar mudah disesuaikan.

Jangan menyebarkan angka:

```text
3
2
0
```

di banyak file.

---

# 49. Contoh Relevance

### Case A

```text
comment:
"Martabak ABC enak banget."
```

hasil:

```text
keyword_match
score tinggi
relevant
```

### Case B

```text
comment:
"Bang kameranya bagus."
```

hasil:

```text
creator/video discussion
irrelevant
```

### Case C

```text
comment:
"Harganya mahal sekarang."
```

hasil:

```text
product attribute
uncertain
```

### Case D

```text
comment:
"Martabak ABC mahal banget."
```

hasil:

```text
keyword match
attribute
relevant
```

### Case E

```text
comment:
"Wkwkwk lucu banget videonya."
```

hasil:

```text
video discussion
irrelevant
```

---

# 50. Jangan Menghapus `irrelevant`

Komentar irrelevant jangan langsung dihapus.

Simpan:

```text
opinions
```

dengan:

```text
relevance_status = irrelevant
```

Alasan:

1. dataset mentah tetap dapat diaudit;
2. relevance rule dapat diperbaiki;
3. komentar dapat diklasifikasikan ulang;
4. collection ulang dari YouTube tidak perlu.

---

# 51. Feed Default

Feed utama harus hanya menampilkan:

```text
relevance_status = relevant
```

Dengan demikian user tidak melihat noise YouTube.

Current query:

```php
Opinion::with('source')
```

harus direvisi menjadi secara konseptual:

```php
Opinion::with('source')
    ->where('relevance_status', 'relevant')
```

Filter source dan sentiment tetap bekerja setelah filter relevance.

---

# 52. Indicator

Indicator utama juga harus menggunakan:

```text
relevance_status = relevant
```

Contoh:

```text
Total Opinions
Google Maps
YouTube
Positive
Neutral
Negative
```

tidak boleh menghitung:

```text
irrelevant
```

atau:

```text
uncertain
```

sebagai opini produk.

---

# 53. Relevance Data untuk Evaluasi

Meskipun tidak perlu ditampilkan sebagai fitur utama, collection run harus mengetahui:

```text
berapa relevant
berapa irrelevant
berapa uncertain
```

Ini membantu mengevaluasi kualitas source YouTube.

Contoh:

```text
YouTube:
100 found
65 irrelevant
20 uncertain
15 relevant
```

Artinya query/video selection menghasilkan banyak noise.

---

# 54. Sentiment Harus Setelah Relevance

Pipeline yang wajib:

```text
Collect
 ↓
Normalize
 ↓
Deduplicate
 ↓
Relevance
 ↓
Sentiment
```

Bukan:

```text
Collect
 ↓
Sentiment
 ↓
Relevance
```

Karena sentiment terhadap komentar:

```text
"Videonya bagus"
```

tidak berguna untuk sentiment produk.

---

# 55. Google Maps Relevance

Google Maps review dari source bisnis dianggap:

```text
relevance_status = relevant
```

karena context source sudah merupakan bisnis yang dicari.

Kemudian:

```text
relevance_method = source_native
```

dan:

```text
relevance_reason = google_maps_review
```

Tidak perlu menjalankan scoring rule YouTube terhadap Google Maps.

---

# 56. SentimentService

`SentimentService` tetap digunakan.

Namun:

```php
processBatch()
```

default harus hanya memproses:

```text
relevance_status = relevant
```

Komentar:

```text
irrelevant
uncertain
```

tidak boleh diberi sentiment yang digunakan oleh dashboard.

---

# 57. Reprocess Sentiment

Endpoint:

```text
POST /sentiment/reprocess
```

tetap tersedia.

Tetapi query hanya:

```text
relevance_status = relevant
```

Jika sentiment model/rule diperbarui:

```text
reprocess
```

tidak boleh membuat opinion baru.

---

# 58. Sentiment Processing dalam Queue

Collection worker dapat melakukan:

```text
persist relevant opinions
↓
sentiment
```

karena sentiment rule-based saat ini sangat ringan.

Jangan kembali melakukan:

```text
global processBatch()
```

pada HTTP request setelah collection.

Itulah salah satu hal yang harus dihapus dari flow controller.

---

# 59. `DashboardController@collect` Tidak Boleh Lagi Memanggil Sentiment

Controller tidak boleh melakukan:

```php
$this->sentimentService->processBatch(...)
```

setelah collection.

Sentiment harus terjadi di worker.

Jadi:

```text
Controller:
validate + queue

Worker:
collect + persist + relevance + sentiment
```

---

# 60. Incremental YouTube Persistence

Untuk setiap video:

```text
video
↓
comments
↓
for comment:
    normalize
    deduplicate
    relevance
    if relevant:
        sentiment
    persist
↓
next video
```

Setelah video selesai:

```text
progress_current += 1
```

Contoh:

```text
Video 1 / 5
```

kemudian:

```text
Video 2 / 5
```

---

# 61. Deduplication Tetap Menggunakan Constraint Lama

Pertahankan:

```text
UNIQUE(source_type, external_id)
```

untuk `opinions`.

Pertahankan juga:

```text
UNIQUE(source_type, external_id)
```

untuk `sources`.

Ini sangat penting untuk retry.

Contoh worker crash setelah video 2:

```text
video 1 saved
video 2 saved
worker failed
```

Retry akan mengambil video tersebut lagi.

Database harus menghasilkan:

```text
new → saved
existing → duplicate
```

bukan duplicate records.

---

# 62. Jangan Mengandalkan Pre-check Saja

Current code melakukan:

```php
Opinion::where(...)->first();
```

sebelum create.

Tetap boleh digunakan untuk counter.

Tetapi unique database constraint tetap merupakan source of truth.

Alasannya:

```text
worker A
worker B
```

dapat memeriksa record bersamaan.

Maka final protection harus tetap:

```text
UNIQUE(source_type, external_id)
```

Jika terjadi race condition, tangani duplicate database exception dengan aman.

---

# 63. Active Run Protection

User dapat menekan Search berkali-kali.

Jangan mengizinkan:

```text
search
search
search
```

membuat banyak job identik.

Backend harus memeriksa:

```text
target
+
source_type
+
status in [pending, running]
```

Jika run aktif sudah ada:

```text
jangan membuat run baru
```

Kembalikan run aktif tersebut.

---

# 64. Frontend Double-Submit Protection

Tambahkan:

```text
button.disabled = true
```

sesaat setelah submit.

Tampilkan:

```text
Mengumpulkan...
```

dan restore jika request gagal.

Namun frontend protection bukan satu-satunya protection.

Backend tetap wajib melakukan active run check.

---

# 65. Job Uniqueness

Job dapat menggunakan:

```text
ShouldBeUnique
```

atau mekanisme unique job equivalent.

Unique identifier:

```text
collection_run_id
```

Tujuan:

```text
run #123
→ hanya satu job aktif
```

Jangan menggunakan target saja untuk unique job karena satu target secara sah dapat dijalankan lagi setelah run sebelumnya selesai.

---

# 66. Error Handling

Error eksternal harus dibedakan secara konsep:

### Retryable

Contoh:

```text
temporary network error
timeout eksternal
5xx API
temporary connection problem
```

boleh retry.

### Non-retryable

Contoh:

```text
invalid API key
invalid input
quota/access error yang tidak akan berubah dengan retry
comments disabled
```

tidak boleh diulang tanpa batas.

---

# 67. YouTube `commentsDisabled`

Current implementation sudah menangani:

```text
commentsDisabled
```

secara graceful.

Pertahankan.

Artinya:

```text
video comments disabled
↓
skip video
↓
lanjut video berikutnya
```

Jangan membuat seluruh run gagal hanya karena satu video menonaktifkan komentar.

---

# 68. YouTube 403

Current implementation memperlakukan 403 sebagai error.

Pertahankan prinsip tersebut tetapi bedakan message:

```text
quotaExceeded
forbidden
commentsDisabled
```

Jangan melakukan retry agresif terhadap quota error.

---

# 69. HTTP Retry

HTTP client boleh menggunakan retry terbatas untuk:

```text
408
429
5xx
temporary network failure
```

Jangan otomatis retry semua response.

Terutama jangan retry:

```text
401
403
invalid key
invalid request
```

tanpa klasifikasi.

---

# 70. Google Maps Actor Polling

Current `GoogleMapsService` hanya polling sekitar:

```text
35 attempts
×
4 seconds
```

yang sekitar 2 menit lebih.

Untuk arsitektur baru, limit polling tidak boleh lagi dirancang berdasarkan HTTP request 30 detik.

Tambahkan config:

```env
APIFY_POLL_INTERVAL_SECONDS=5
APIFY_POLL_TIMEOUT_SECONDS=600
```

atau nilai yang sesuai environment.

---

# 71. Google Maps Polling Baru

Flow:

```text
start Apify run
↓
save external_run_id
↓
phase = collecting
↓
poll status
↓
while RUNNING/READY
↓
sleep
↓
poll
↓
SUCCEEDED
↓
fetch dataset
```

Jika timeout polling tercapai:

```text
attempt best-effort abort/cancel
↓
throw exception
```

jangan diam-diam menganggap success.

---

# 72. Google Maps Run ID

Tetap simpan:

```text
collection_runs.external_run_id
```

untuk Google Maps.

Ini penting untuk:

```text
debugging
tracking
manual inspection
future cancellation/recovery
```

YouTube tetap dapat menggunakan:

```text
NULL
```

karena tidak memiliki external run seperti Apify.

---

# 73. API Token Handling

Saat melakukan refactor pada `GoogleMapsService`, jangan menambah logging yang mencetak URL dengan token.

Current style:

```text
?token=...
```

sebaiknya diganti ke mekanisme authentication header jika didukung oleh endpoint yang digunakan.

Prinsip wajib:

```text
token tidak boleh masuk log
token tidak boleh masuk exception message
token tidak boleh masuk response browser
```

Smoke test juga tidak boleh mencetak full token.

---

# 74. Collection Configuration

Jangan menaruh limit di banyak tempat.

Disarankan membuat:

```text
config/collection.php
```

untuk nilai:

```text
defaults
limits
queue timeout
poll interval
poll timeout
relevance threshold
```

Contoh konseptual:

```php
return [

    'defaults' => [
        'max_items' => 2,
        'max_opinions' => 5,
    ],

    'limits' => [
        'max_items' => 10,
        'max_opinions' => 100,
    ],

    'queue' => [
        'google_maps_timeout' => 900,
        'youtube_timeout' => 600,
    ],

    'apify' => [
        'poll_interval' => 5,
        'poll_timeout' => 600,
    ],

    'youtube' => [
        'max_page_size' => 100,
    ],

    'relevance' => [
        'relevant_threshold' => 3,
        'uncertain_threshold' => 1,
    ],
];
```

Nilai harus disesuaikan dengan kondisi aktual setelah implementasi.

Jangan menyebarkan magic number ke controller/service/job.

---

# 75. Environment

`.env.example` perlu memuat konfigurasi yang relevan.

Contoh:

```env
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=960

APIFY_TOKEN=
YOUTUBE_API_KEY=

APIFY_POLL_INTERVAL_SECONDS=5
APIFY_POLL_TIMEOUT_SECONDS=600
```

Timeout job sebaiknya dibaca melalui config, bukan langsung dari `.env` di setiap job.

---

# 76. Queue Connection

Pertahankan:

```env
QUEUE_CONNECTION=database
```

untuk MVP.

Pastikan migration:

```text
jobs
job_batches
failed_jobs
```

tersedia.

Tidak perlu menambahkan Redis sebagai dependency wajib pada RF ini.

---

# 77. Route

Current:

```text
GET /
POST /collect
POST /sentiment/reprocess
```

Pertahankan route tersebut dan tambahkan:

```text
GET /collection-runs/status
```

Contoh:

```php
Route::get('/collection-runs/status', ...)
    ->name('collection-runs.status');
```

`POST /collect` dapat menggunakan throttle ringan.

Contoh konsep:

```text
throttle:10,1
```

Tidak perlu menerapkan throttle yang mengganggu local development.

---

# 78. Status Endpoint Tidak Boleh Memanggil API Eksternal

Ini sangat penting.

Endpoint:

```text
GET /collection-runs/status
```

hanya:

```text
database query
```

Tidak boleh:

```text
YouTube API
Apify API
```

Status worker sudah disimpan di database.

---

# 79. Dashboard Index

`DashboardController@index()` tetap:

```text
database only
```

Tambahkan data yang diperlukan untuk UI:

```text
recentRuns
active runs
indicators
opinions
```

Tidak melakukan external collection.

---

# 80. Feed Query

Feed default:

```text
relevance_status = relevant
```

Filter existing:

```text
source
sentiment
keyword
```

tetap dapat digunakan.

Urutan:

```text
published_at DESC
```

tetap dipertahankan.

---

# 81. Dashboard Status UI

Recent runs harus menampilkan:

```text
source
status
phase
items found
items saved
relevant
irrelevant
uncertain
```

Contoh:

```text
YouTube
Running
Collecting comments
2 / 5 videos

Found: 40
Relevant: 12
Irrelevant: 21
Uncertain: 7
```

---

# 82. Flash Message Lama

Current dashboard menggunakan flash message:

```text
Pengumpulan data selesai!
```

Jangan menggunakan message tersebut sebagai indikator utama lagi.

Pesan baru:

```text
Collection dimasukkan ke queue.
```

Kemudian progress dilihat dari run status.

---

# 83. Non-JavaScript Fallback

Jika form tetap mendukung submit biasa:

```text
POST /collect
```

backend dapat mengembalikan redirect dengan:

```text
Collection berhasil dimasukkan ke queue.
```

Namun frontend utama harus menggunakan asynchronous fetch agar loading langsung muncul.

---

# 84. Frontend Request Flow

JS:

```text
submit event
↓
preventDefault
↓
disable button
↓
POST /collect
↓
receive run IDs
↓
render run status cards
↓
start polling
```

Contoh pseudo:

```javascript
const response = await fetch('/collect', {
    method: 'POST',
    headers: {
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrfToken,
    },
    body: new FormData(form),
});

const payload = await response.json();

startPolling(payload.runs.map(run => run.id));
```

---

# 85. Polling Function

Pseudo:

```javascript
async function pollRuns(runIds) {
    const params = new URLSearchParams();

    runIds.forEach(id => {
        params.append('ids[]', id);
    });

    const response = await fetch(
        `/collection-runs/status?${params.toString()}`
    );

    const payload = await response.json();

    renderRuns(payload.runs);

    const unfinished = payload.runs.some(
        run => !['success', 'failed'].includes(run.status)
    );

    if (unfinished) {
        setTimeout(() => pollRuns(runIds), 2000);
    } else {
        window.location.reload();
    }
}
```

Tidak perlu library frontend baru.

---

# 86. UI States

Minimum:

```text
idle
queued
running
success
failed
```

Contoh:

### Queued

```text
Menunggu worker...
```

### Running

```text
Sedang mengumpulkan...
```

### Success

```text
Selesai
27 baru
3 duplikat
```

### Failed

```text
Gagal
Cek detail error
```

---

# 87. Error Message pada UI

Jangan menampilkan stack trace.

Tampilkan:

```text
YouTube API gagal: quota/access error
```

bukan:

```text
/path/to/vendor/... CurlFactory.php:3069
```

Detail lengkap tetap dicatat di log server.

---

# 88. Collection Run Failure

Ketika queue job gagal final:

```text
status = failed
phase = failed
finished_at = now()
error_message = sanitized error
```

Jika gagal pada attempt pertama dan akan retry:

```text
status = running
```

tetap dapat digunakan sampai job benar-benar final gagal.

Jangan menandai run sebagai final failed terlalu awal jika masih akan retry.

---

# 89. `failed()` Job Hook

Gunakan:

```php
public function failed(\Throwable $exception): void
```

untuk memastikan run menjadi:

```text
failed
```

setelah queue menyatakan job final gagal.

Ini penting ketika exception keluar dari worker.

---

# 90. Exception Harus Tidak Ditelan

Current `CollectionService::execute()` menangkap exception dan mengembalikan `CollectionRun`.

Untuk queue architecture, jangan sepenuhnya menelan exception.

Pattern yang diinginkan:

```text
catch Throwable
    ↓
mark run failed/intermediate state jika diperlukan
    ↓
log
    ↓
throw
```

Dengan demikian Laravel queue dapat menjalankan retry.

Jika exception ditelan:

```text
job dianggap success
```

padahal collection gagal.

---

# 91. Transaction

Persistence per batch tetap menggunakan transaction.

Untuk Google Maps:

```text
dataset
↓
transaction
↓
persist sources/opinions
↓
sentiment
```

Untuk YouTube:

```text
video
↓
transaction
↓
persist video source/comments
↓
commit
↓
next video
```

Jangan membuat transaction mencakup:

```text
HTTP API call
sleep
polling
```

Transaction hanya untuk persistence.

---

# 92. Jangan Menahan Database Transaction Saat API Berjalan

Tidak boleh:

```text
DB::transaction(function () {
    call YouTube API;
    call Apify API;
    sleep();
    save();
});
```

Ini akan membuat transaction terlalu panjang dan berpotensi menyebabkan locking.

Yang benar:

```text
API
↓
data ready
↓
DB transaction
↓
save
↓
commit
```

---

# 93. YouTube Source Persistence

Untuk setiap video:

```text
Source::updateOrCreate(
    source_type = youtube,
    external_id = video_id
)
```

Metadata tetap menyimpan:

```text
channel_name
channel_id
published_at
description
```

---

# 94. YouTube Comment Persistence

Untuk setiap comment:

```text
external_id = comment ID
source_parent_id = video ID
source_id = video source
source_type = youtube
```

Kemudian:

```text
relevance
sentiment
```

baru disimpan.

---

# 95. YouTube Replies

RF ini tetap menggunakan top-level comments seperti implementation saat ini.

Tidak perlu memperluas menjadi:

```text
comment replies
```

atau discussion tree.

Ini merupakan future enhancement dan bukan bagian wajib RF-10.

---

# 96. Relevance Reprocessing

Tambahkan mekanisme service:

```text
reprocessRelevance()
```

atau command/service equivalent.

Tujuannya:

```text
rule relevance berubah
↓
YouTube opinions lama
↓
recalculate
```

Tanpa collection ulang.

Minimal dapat diimplementasikan sebagai method service yang memproses batch.

Tidak perlu membuat UI khusus pada tahap pertama kecuali dibutuhkan untuk testing.

---

# 97. Relevance Tidak Mengubah External ID

Reprocessing relevance hanya boleh mengubah:

```text
relevance_status
relevance_score
relevance_method
relevance_reason
```

Tidak boleh mengubah:

```text
external_id
source_id
source_type
content
published_at
```

---

# 98. Sentiment Tidak Mengubah Identity

Reprocessing sentiment hanya boleh mengubah:

```text
sentiment
```

dan tidak boleh membuat opinion baru.

---

# 99. Data Lifecycle Baru

Data collection:

```text
External Source
     ↓
Normalized Candidate
     ↓
Deduplication
     ↓
Opinion Record
     ↓
Relevance
     ↓
Sentiment
     ↓
Dashboard
```

Status internal:

```text
pending
   ↓
running / collecting
   ↓
running / persisting
   ↓
running / analyzing
   ↓
success / completed
```

Failure:

```text
running
   ↓
retry
   ↓
success
```

atau:

```text
running
   ↓
retry
   ↓
failed
```

---

# 100. File yang Harus Diubah

## Existing files

Minimal evaluasi dan kemungkinan perubahan pada:

```text
app/Http/Controllers/DashboardController.php
app/Services/CollectionService.php
app/Services/YouTubeService.php
app/Services/GoogleMapsService.php
app/Services/SentimentService.php
app/Services/IndicatorService.php

app/Jobs/CollectGoogleMapsJob.php
app/Jobs/CollectYouTubeJob.php

app/Models/CollectionRun.php
app/Models/Opinion.php

resources/views/dashboard.blade.php
routes/web.php

config/queue.php
.env.example
```

---

# 101. File Baru

Tambahkan:

```text
app/Services/RelevanceService.php
```

dan migration baru:

```text
database/migrations/xxxx_xx_xx_xxxxxx_add_async_progress_and_relevance_fields.php
```

Nama timestamp migration mengikuti timestamp aktual saat dibuat.

Test baru juga diperlukan.

---

# 102. File Documentation yang Harus Disinkronkan

Setelah implementasi berhasil, update bagian relevan:

```text
docs/MVP.md
docs/DATA_MODEL.md
docs/DEVELOPMENT.md
docs/TRACKER.md
```

Jangan menghapus informasi baseline yang masih benar.

Yang harus berubah:

```text
synchronous collection
```

menjadi:

```text
queued asynchronous collection
```

dan:

```text
YouTube comments → sentiment
```

menjadi:

```text
YouTube comments
→ relevance
→ sentiment
```

---

# 103. `docs/MVP.md` Changes

Bagian collection harus menjelaskan:

```text
User click Search
↓
Create collection runs
↓
Dispatch queue jobs
↓
Return immediately
↓
Worker performs collection
```

Live feed tetap tidak berarti WebSocket.

Namun MVP sekarang boleh menggunakan:

```text
lightweight status polling
```

untuk collection progress.

Polling hanya untuk status internal dan bukan continuous data streaming.

---

# 104. `docs/DATA_MODEL.md` Changes

Tambahkan:

```text
collection_runs.phase
collection_runs.progress_current
collection_runs.progress_total
collection_runs.items_relevant
collection_runs.items_irrelevant
collection_runs.items_uncertain
```

dan:

```text
opinions.relevance_status
opinions.relevance_score
opinions.relevance_method
opinions.relevance_reason
```

---

# 105. `docs/DEVELOPMENT.md` Changes

Jelaskan worker:

```bash
php artisan queue:work
```

dan aturan:

```text
HTTP controller tidak boleh mengeksekusi collection langsung.
```

Collection harus:

```text
create run
→ dispatch
→ worker
```

---

# 106. `docs/TRACKER.md` Changes

Tracker tidak boleh menyatakan:

```text
Queue dispatching DONE
```

jika controller masih synchronous.

Acceptance baru harus memverifikasi:

```text
POST /collect
→ response cepat
→ jobs table bertambah
→ worker menjalankan job
```

dan:

```text
YouTube relevance
→ relevant / uncertain / irrelevant
```

benar-benar bekerja.

---

# 107. Tests — Controller

Tambahkan/ubah feature test:

### Test 1

Submit collection tidak menjalankan external service langsung.

Gunakan:

```text
Queue::fake()
```

Expected:

```text
HTTP 202
```

dan:

```text
CollectGoogleMapsJob pushed
CollectYouTubeJob pushed
```

---

# 108. Tests — Run Creation

Setelah POST:

```text
collection_runs:
2 records
```

jika dua source dipilih.

Status awal:

```text
pending
```

Phase:

```text
queued
```

`started_at` harus tetap `NULL` sampai worker mulai.

---

# 109. Tests — Job Execution

Jalankan job menggunakan mocked services.

Expected:

```text
pending
→ running
→ success
```

dan:

```text
started_at != null
finished_at != null
```

---

# 110. Tests — Job Failure

Simulasikan exception:

```text
YouTube API exception
```

Expected setelah final failure:

```text
status = failed
phase = failed
finished_at != null
error_message != null
```

---

# 111. Tests — Retry

Simulasikan:

```text
attempt 1 → fail
attempt 2 → success
```

Expected final:

```text
status = success
```

Tidak boleh ada duplicate opinions.

---

# 112. Tests — Deduplication After Retry

Simulasikan:

```text
first attempt:
video 1 saved

failure

retry:
video 1 returned again
```

Expected:

```text
1 opinion
```

bukan:

```text
2 opinions
```

Counter duplicate harus mencerminkan hasil kedua processing.

---

# 113. Tests — Relevance

Buat unit tests untuk minimal:

```text
direct product mention
creator discussion
video discussion
generic comment
ambiguous product-context comment
negative product comment
```

Contoh assertion:

```text
"Martabak ABC enak"
→ relevant
```

```text
"Bang editingnya bagus"
→ irrelevant
```

```text
"Harganya mahal"
→ uncertain
```

```text
"Martabak ABC mahal"
→ relevant
```

---

# 114. Tests — Sentiment Relevance Boundary

Test:

```text
irrelevant comment
```

tidak diproses sebagai sentiment dashboard.

Test:

```text
uncertain comment
```

tidak ikut aggregate sentiment.

Test:

```text
relevant comment
```

diproses sentiment.

---

# 115. Tests — Dashboard Feed

Pastikan:

```text
relevant
```

muncul.

```text
irrelevant
```

tidak muncul.

```text
uncertain
```

tidak muncul dalam feed utama.

---

# 116. Tests — Indicators

Pastikan indicators hanya menghitung:

```text
relevance_status = relevant
```

Contoh:

```text
10 total comments
6 irrelevant
2 uncertain
2 relevant
```

dashboard:

```text
Total opinions = 2
```

bukan:

```text
10
```

---

# 117. Tests — Status Endpoint

Test:

```text
GET /collection-runs/status?ids[]=1&ids[]=2
```

Expected:

```json
{
  "runs": [...]
}
```

Tidak ada external API call.

---

# 118. Tests — Dashboard Page Load

Pastikan:

```text
GET /
```

tidak memanggil:

```text
YouTube API
Apify
```

Ini harus tetap menjadi invariant MVP.

---

# 119. Tests — Double Submit

Simulasikan dua request identik.

Expected:

```text
tidak ada dua active runs untuk source yang sama
```

Atau request kedua mendapatkan active run yang sama.

---

# 120. Manual End-to-End Test

Prerequisite:

```bash
php artisan migrate:fresh
php artisan queue:work
```

Environment:

```text
APIFY_TOKEN
YOUTUBE_API_KEY
```

kemudian:

```text
Dashboard
↓
keyword
↓
location
↓
Search
```

Expected:

```text
response langsung
loading muncul
```

tanpa menunggu collection selesai.

---

# 121. Manual Test Google Maps

Contoh:

```text
keyword = martabak
location = Semarang
```

Expected:

```text
pending
↓
running
↓
collecting
↓
persisting
↓
analyzing
↓
success
```

Tidak boleh ada:

```text
PHP Maximum execution time exceeded
```

hanya karena proses collection membutuhkan lebih dari 30 detik.

---

# 122. Manual Test YouTube

Gunakan query yang memiliki banyak jenis komentar.

Contoh:

```text
martabak Semarang
```

Verifikasi setidaknya:

```text
product comment
creator comment
video comment
generic comment
```

Hasil harus menunjukkan:

```text
relevant
irrelevant
uncertain
```

dengan klasifikasi yang masuk akal berdasarkan rules.

---

# 123. Manual Test Progressive Persistence

Gunakan:

```text
3 video
```

dan komentar yang cukup banyak.

Saat worker masih berjalan, periksa database.

Expected:

```text
video 1 comments
```

sudah dapat masuk database sebelum:

```text
video 2
video 3
```

selesai.

---

# 124. Manual Test Browser Closure

```text
klik Search
↓
loading muncul
↓
tutup browser
```

Worker harus tetap berjalan.

Kemudian buka dashboard lagi.

Data collection yang selesai harus sudah tersedia.

---

# 125. Manual Test Queue Down

Matikan worker.

Klik Search.

Expected:

```text
HTTP response tetap cepat
run = pending
```

bukan:

```text
500
```

Kemudian jalankan:

```bash
php artisan queue:work
```

dan run harus mulai:

```text
pending
→ running
```

---

# 126. Manual Test Retry

Simulasikan error sementara pada API.

Expected:

```text
attempt 1 failed
↓
retry
↓
success
```

Tidak boleh ada:

```text
duplicate opinions
```

---

# 127. Manual Test Failed Job

Simulasikan error permanen.

Expected:

```text
pending
→ running
→ retry
→ failed
```

Dashboard harus menunjukkan:

```text
Failed
```

dan tidak stuck:

```text
Running
```

selamanya.

---

# 128. Stale Run Handling

Jika worker mati secara paksa, run dapat tertinggal dalam:

```text
running
```

Karena itu implementasi harus mempertimbangkan stale detection.

Untuk MVP:

```text
do not silently treat old running run as success
```

UI dapat menampilkan run tersebut sebagai:

```text
Running / needs worker
```

Future enhancement dapat membuat recovery command khusus.

Jangan membuat automatic recovery yang berpotensi menjalankan collection dua kali tanpa idempotency.

---

# 129. Idempotency

Idempotency harus berdasarkan:

```text
source_type + external_id
```

bukan:

```text
run_id
```

Run ID hanya mengidentifikasi satu proses collection.

External ID mengidentifikasi data sumber.

---

# 130. Scaling Strategy

Tahapan scaling:

### MVP

```text
Database Queue
1 worker
small collection limit
```

### Small production

```text
Database Queue
2–4 workers
larger collection limit
```

### Higher scale

Baru pertimbangkan:

```text
Redis
Horizon
multiple queue priorities
batching
parallel per-video jobs
```

Jangan langsung memasang semua komponen tersebut pada RF ini.

---

# 131. Future YouTube Scaling

Jika volume YouTube semakin besar, arsitektur dapat berkembang:

```text
YouTube Search Job
       ↓
Video IDs
       ↓
dispatch one job per video
       ↓
Video Comment Jobs
       ↓
normalize
       ↓
relevance
       ↓
sentiment
```

Namun RF-10 tidak wajib menggunakan satu job per video.

Untuk tahap sekarang:

```text
1 YouTube collection job
→ process video by video
→ persist setiap video
```

sudah cukup.

---

# 132. Mengapa Tidak Langsung Per-Video Job?

Karena saat ini:

```text
maxVideos kecil
```

dan project masih MVP.

Per-video job akan menambah:

```text
job orchestration
batch tracking
partial failure handling
```

yang belum diperlukan untuk demonstrasi saat ini.

Arsitektur sekarang sengaja dibuat kompatibel dengan per-video jobs di masa depan.

---

# 133. Collection Request vs Collection Run

Tetap gunakan:

```text
CollectionRun
```

sebagai unit eksekusi per source.

Contoh satu user request:

```text
Search
 ├── Google Maps Run #21
 └── YouTube Run #22
```

Tidak perlu membuat entity baru:

```text
CollectionRequest
```

untuk RF-10.

Run IDs sudah cukup untuk status polling.

---

# 134. Tidak Ada WebSocket

Jangan menambahkan:

```text
Pusher
WebSocket
Laravel Reverb
SSE
```

sebagai bagian wajib RF-10.

Status cukup:

```text
polling 1.5–2 detik
```

karena volume status request kecil dan data status berasal dari database.

---

# 135. Tidak Ada External API Saat Polling

Polling:

```text
GET /collection-runs/status
```

hanya query:

```text
collection_runs
```

Tidak pernah bertanya langsung ke:

```text
YouTube API
Apify API
```

Status external service cukup dilaporkan oleh worker.

---

# 136. Security Constraint

`POST /collect` harus mendapatkan protection terhadap spam.

Minimum:

```text
validation
throttle
active-run check
```

API keys:

```text
never expose to browser
never log
never save into database
```

---

# 137. Public Deployment Note

Saat ini aplikasi belum mempunyai authentication pada route collection.

Hal tersebut masih dapat diterima untuk local/class demonstration.

Sebelum public deployment, minimal perlu:

```text
authentication
authorization
strong rate limit
collection quotas
```

RF-10 tidak perlu membangun authentication penuh kecuali diminta.

---

# 138. Definition of Correctness

RF-10 dianggap benar jika:

```text
User click Search
↓
HTTP response cepat
↓
runs dibuat
↓
jobs masuk queue
↓
worker menjalankan jobs
↓
data disimpan
↓
YouTube comments difilter relevance
↓
sentiment hanya untuk relevant
↓
dashboard menampilkan progress
↓
run menjadi success/failed
```

---

# 139. Acceptance Criteria — Async

### AC-01

`POST /collect` tidak menjalankan API collection secara synchronous.

### AC-02

Response user tidak bergantung pada lama Apify atau YouTube.

### AC-03

Minimal dua job dapat di-dispatch:

```text
Google Maps
YouTube
```

### AC-04

Run dibuat sebelum job dispatch.

### AC-05

Run initial state:

```text
pending / queued
```

### AC-06

Worker mengubah:

```text
pending → running
```

### AC-07

Worker final success:

```text
running → success
```

### AC-08

Final queue failure:

```text
running → failed
```

### AC-09

Retry tidak menghasilkan duplicate opinion.

---

# 140. Acceptance Criteria — Progress

### AC-10

Dashboard menunjukkan run yang baru dibuat.

### AC-11

Dashboard dapat polling status internal.

### AC-12

Polling berhenti setelah semua run terminal.

### AC-13

Page load tidak memanggil external API.

### AC-14

Data dapat selesai walaupun browser ditutup.

---

# 141. Acceptance Criteria — YouTube Relevance

### AC-15

YouTube comment memiliki:

```text
relevance_status
relevance_score
relevance_method
relevance_reason
```

### AC-16

Komentar jelas tentang creator/video dapat ditandai:

```text
irrelevant
```

### AC-17

Komentar jelas tentang produk dapat ditandai:

```text
relevant
```

### AC-18

Komentar ambigu dapat ditandai:

```text
uncertain
```

### AC-19

Sentiment hanya dijalankan pada:

```text
relevant
```

### AC-20

Feed utama tidak menampilkan:

```text
irrelevant
uncertain
```

---

# 142. Acceptance Criteria — Progressive Persistence

### AC-21

YouTube tidak menyimpan seluruh collection hanya setelah semua video selesai.

### AC-22

Setiap video dapat dipersist setelah selesai diproses.

### AC-23

Jika worker gagal setelah video 1, retry tetap aman.

### AC-24

Google Maps tetap menggunakan Apify Actor yang sudah ada.

---

# 143. Acceptance Criteria — Queue Safety

### AC-25

Queue `retry_after` lebih besar dari maximum job timeout.

### AC-26

Duplicate active run dicegah.

### AC-27

Job timeout tidak menggunakan 30 detik.

### AC-28

Exception tidak ditelan sehingga queue retry dapat berjalan.

### AC-29

Final failure ditulis ke `collection_runs`.

---

# 144. Urutan Implementasi

Agent wajib mengerjakan RF secara bertahap.

## RF-10.1 — Database

Implement:

```text
collection_runs phase/progress/relevance counters
opinions relevance fields
```

Migration baru.

Update model.

Test migration.

---

## RF-10.2 — CollectionService Refactor

Pisahkan:

```text
createRun
queueRun
executeRun
```

Pastikan tidak ada external API pada `queueRun`.

Test lifecycle.

---

## RF-10.3 — Queue Jobs

Ubah:

```text
CollectGoogleMapsJob
CollectYouTubeJob
```

agar menerima:

```text
CollectionRun
options
```

Tambahkan:

```text
tries
backoff
timeout
failed()
```

Test queue dispatch.

---

## RF-10.4 — Dashboard Controller

Ubah `/collect` agar:

```text
create run
dispatch jobs
return 202
```

Jangan:

```text
execute()
```

langsung.

Hapus sentiment processing dari controller.

---

## RF-10.5 — Status Endpoint

Implement:

```text
GET /collection-runs/status
```

Return:

```text
status
phase
progress
counters
error
```

Test endpoint.

---

## RF-10.6 — Dashboard Polling

Ubah `dashboard.blade.php`:

```text
submit via fetch
loading state
run cards
polling
reload on completion
```

Tidak menggunakan frontend library baru.

---

## RF-10.7 — YouTube Progressive Persistence

Refactor:

```text
YouTubeService
```

agar video dapat diproses satu per satu.

Persist setelah setiap video selesai.

---

## RF-10.8 — RelevanceService

Implement:

```text
rule-based
score
threshold
reason
```

Tambahkan unit tests.

---

## RF-10.9 — Integrasi Relevance + Sentiment

Pipeline:

```text
YouTube
↓
normalize
↓
deduplicate
↓
relevance
↓
sentiment if relevant
↓
database
```

Google Maps:

```text
source_native relevant
↓
sentiment
```

---

## RF-10.10 — Indicators & Feed

Update:

```text
DashboardController@index
IndicatorService
SentimentService
```

agar hanya menggunakan:

```text
relevance_status = relevant
```

---

## RF-10.11 — Queue Configuration

Update:

```text
.env.example
config/queue.php
Google Maps polling config
```

Pastikan:

```text
retry_after > job timeout
```

---

## RF-10.12 — Tests

Jalankan:

```text
unit
feature
queue
relevance
deduplication
status endpoint
```

kemudian:

```text
live integration
```

hanya setelah mocked tests lulus.

---

# 145. File Dependency Map

Perubahan hubungan file:

```text
DashboardController
        │
        ▼
CollectionService
        │
        ├──────────────┐
        ▼              ▼
Create/Queue Run   Execute Run
                         │
               ┌─────────┴──────────┐
               ▼                    ▼
        GoogleMapsService      YouTubeService
               │                    │
               ▼                    ▼
          normalize             normalize
               │                    │
               ▼                    ▼
           persist              relevance
                                    │
                                    ▼
                                sentiment
```

Queue:

```text
CollectionService
      │
      ├── CollectGoogleMapsJob
      └── CollectYouTubeJob
```

---

# 146. Invariants

Agent tidak boleh melanggar aturan berikut.

### Invariant 1

`GET /` tidak memanggil external API.

### Invariant 2

`POST /collect` tidak menunggu external API.

### Invariant 3

`CollectionRun` dibuat sebelum dispatch.

### Invariant 4

`status` tetap:

```text
pending
running
success
failed
```

### Invariant 5

Unique constraint tetap:

```text
(source_type, external_id)
```

### Invariant 6

Sentiment bukan dasar untuk menentukan relevance.

### Invariant 7

Relevance dilakukan sebelum sentiment.

### Invariant 8

Irrelevant data tidak dihapus.

### Invariant 9

Queue retry tidak boleh membuat duplicate opinion.

### Invariant 10

API credential tidak pernah dikirim ke browser.

---

# 147. Hal yang Jangan Dilakukan Agent

Jangan:

```text
menambah Redis hanya karena queue
```

Jangan:

```text
membuat WebSocket
```

Jangan:

```text
membuat microservice
```

Jangan:

```text
memindahkan collection ke Python
```

Jangan:

```text
mengganti Apify Actor
```

Jangan:

```text
menggunakan LLM untuk setiap komentar
```

Jangan:

```text
mengambil ribuan komentar tanpa batas
```

Jangan:

```text
menghapus irrelevant comments
```

Jangan:

```text
menjalankan sentiment dari controller
```

Jangan:

```text
menaikkan max_execution_time sebagai solusi arsitektur
```

Jangan:

```text
menjalankan API setiap dashboard dibuka
```

---

# 148. Future Enhancement

Hal berikut bukan bagian RF-10:

```text
Redis
Laravel Horizon
WebSocket / SSE
per-video YouTube jobs
ML relevance classifier
embedding similarity
LLM relevance classifier
automatic relevance feedback
scheduled collection
historical trend
```

Namun struktur RF-10 harus memungkinkan fitur tersebut ditambahkan kemudian tanpa mengganti model dasar.

---

# 149. Target Architecture Setelah RF-10

Hasil akhir:

```text
                       USER
                         │
                         ▼
                  SEARCH / COLLECT
                         │
                         ▼
                  Laravel Controller
                         │
                 ┌───────┴────────┐
                 ▼                ▼
          Create Google Run   Create YouTube Run
                 │                │
                 ▼                ▼
           Queue Job           Queue Job
                 │                │
                 ▼                ▼
              Worker           Worker
                 │                │
           ┌─────┘                └─────┐
           ▼                            ▼
       Apify Actor                 YouTube API
           │                            │
           ▼                            ▼
       Dataset                    Video → Comments
           │                            │
           ▼                            ▼
      Normalize                   Normalize
           │                            │
           ▼                            ▼
       Persist                    Relevance
           │                            │
           ▼                            ▼
      Sentiment                  Sentiment
           │                            │
           └──────────────┬─────────────┘
                          ▼
                      Database
                          │
                          ▼
                    Status Endpoint
                          │
                          ▼
                      Dashboard
                          │
                          ▼
                   Feed + Indicators
```

---

# 150. Prinsip Akhir

Arsitektur baru harus mengikuti prinsip:

> Jangan membuat browser menunggu pekerjaan yang sebenarnya bisa dilakukan worker.

Dan untuk YouTube:

> Jangan menganggap semua komentar sebagai opini terhadap produk hanya karena komentar tersebut berasal dari video yang relevan.

Pipeline final:

```text
USER REQUEST
    ↓
QUEUE
    ↓
COLLECTION
    ↓
NORMALIZATION
    ↓
DEDUPLICATION
    ↓
RELEVANCE
    ↓
SENTIMENT
    ↓
DATABASE
    ↓
FEED / INDICATORS
```

Dengan perubahan ini, sistem mendapatkan dua kemampuan penting sekaligus:

```text
1. Collection dapat berlangsung lebih dari 30 detik tanpa membuat HTTP request gagal.
2. Data YouTube tidak langsung dianggap sebagai opini produk sebelum diperiksa relevansinya.
```

Arsitektur tetap cukup sederhana untuk MVP:

```text
Laravel
+
MySQL
+
Database Queue
+
Apify
+
YouTube Data API
+
Rule-based relevance
+
Rule-based sentiment
```

dan tetap dapat dikembangkan ke:

```text
Redis
multiple workers
per-video jobs
ML relevance
embedding
```

tanpa mengganti fondasi data model.
