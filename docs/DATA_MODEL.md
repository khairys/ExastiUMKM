# Data Model

## 1. Tujuan Dokumen

Dokumen ini mendefinisikan struktur data internal untuk MVP **Pemantau Sentimen Inovasi UMKM**.

Dokumen ini menjadi acuan untuk:

* migration database;
* model Eloquent;
* relationship;
* field wajib dan nullable;
* unique constraint;
* deduplication;
* status collection;
* penyimpanan metadata;
* penyimpanan sentiment;
* indexing;
* data lifecycle.

Dokumen ini harus digunakan bersama:

```text
docs/MVP.md
docs/DATA_SOURCES.md
docs/DEVELOPMENT.md
docs/TRACKER.md
```

Jika ada kebutuhan baru yang belum didefinisikan di dokumen ini, jangan langsung menambahkan tabel atau kolom. Evaluasi terlebih dahulu apakah kebutuhan tersebut benar-benar diperlukan untuk MVP.

---

# 2. Prinsip Data Model

Data model menggunakan prinsip:

1. sesederhana mungkin;
2. semua opini dari berbagai sumber memiliki contract yang sama;
3. identifier asli dari sumber digunakan untuk deduplication;
4. data sumber dan data opini dipisahkan;
5. status collection disimpan terpisah dari hasil collection;
6. metadata tambahan menggunakan JSON jika tidak diperlukan untuk query;
7. jangan menyimpan data eksternal yang tidak digunakan;
8. jangan membuat relasi yang tidak diperlukan oleh MVP.

Struktur inti:

```text id="w7mhy7"
collection_targets
        │
        └──── collection_runs

sources
        │
        └──── opinions
```

Tidak ada direct foreign key:

```text id="fn9w0t"
collection_targets → sources
collection_targets → opinions
```

pada baseline MVP.

Alasan: satu sumber dapat ditemukan melalui beberapa pencarian berbeda. Menjadikan target pencarian sebagai parent langsung dari sumber atau opini dapat menyebabkan duplikasi dan coupling yang tidak diperlukan.

---

# 3. Entitas Utama

MVP memiliki empat entitas inti:

```text id="pt4gzx"
1. CollectionTarget
2. CollectionRun
3. Source
4. Opinion
```

## CollectionTarget

Menyimpan konfigurasi pencarian yang diminta pengguna.

## CollectionRun

Menyimpan satu eksekusi collection.

## Source

Menyimpan entitas tempat opini berasal.

Contoh:

```text
Google Maps → business
YouTube → video
```

## Opinion

Menyimpan opini publik.

Contoh:

```text
Google Maps → review
YouTube → comment
```

---

# 4. Entity Relationship

Relasi konseptual:

```text id="a7xvcp"
CollectionTarget
       │
       │ 1:N
       ▼
CollectionRun


Source
       │
       │ 1:N
       ▼
Opinion
```

Penjelasan:

Satu `CollectionTarget` dapat memiliki banyak `CollectionRun`.

Satu `Source` dapat memiliki banyak `Opinion`.

Contoh:

```text id="b3k7y7"
Business Google Maps
        │
        ├── Review 1
        ├── Review 2
        ├── Review 3
        └── Review 4
```

dan:

```text id="2fyblw"
YouTube Video
        │
        ├── Comment 1
        ├── Comment 2
        └── Comment 3
```

---

# 5. Table: `collection_targets`

## Tujuan

Menyimpan permintaan pencarian yang dimasukkan pengguna.

Contoh:

```text id="ujgbiy"
keyword = "kedai kopi"
location = "Semarang, Indonesia"
```

Satu target dapat dijalankan berkali-kali.

Contoh:

```text id="z8cf4i"
Target #1
"Kedai kopi" + "Semarang"

Run #1
Run #2
Run #3
```

---

## Field

| Field        | Type            | Null | Default | Keterangan        |
| ------------ | --------------- | ---: | ------- | ----------------- |
| `id`         | BIGINT UNSIGNED |   No | auto    | Primary key       |
| `keyword`    | VARCHAR(255)    |   No | -       | Keyword pencarian |
| `location`   | VARCHAR(255)    |  Yes | NULL    | Lokasi pencarian  |
| `created_at` | TIMESTAMP       |   No | -       | Laravel timestamp |
| `updated_at` | TIMESTAMP       |   No | -       | Laravel timestamp |

---

## Keyword

`keyword` harus berisi input pencarian yang digunakan pengguna.

Contoh:

```text
kopi
```

atau:

```text
kedai kopi
```

Jangan menyimpan query YouTube yang sudah dimodifikasi sebagai keyword utama.

Contoh:

```text
Benar:
keyword = "kopi"

Tidak:
keyword = "kopi Semarang site:youtube.com"
```

Query turunan dapat dibuat oleh service.

---

## Location

`location` nullable karena YouTube tidak memerlukan geographic filter dengan cara yang sama seperti Google Maps.

Contoh:

```text
Semarang, Indonesia
```

Untuk Google Maps, location digunakan sebagai lokasi pencarian.

Untuk YouTube, aplikasi dapat menggabungkan:

```text
keyword + location
```

menjadi query pencarian.

---

# 6. Table: `collection_runs`

## Tujuan

Menyimpan satu eksekusi pengumpulan data.

Satu target dapat mempunyai banyak run.

Contoh:

```text id="5w52yz"
Target:
"Kopi" + "Semarang"

Run #1:
Google Maps

Run #2:
YouTube

Run #3:
Google Maps
```

---

## Field

| Field                  | Type            | Null | Default   | Keterangan                                  |
| ---------------------- | --------------- | ---: | --------- | ------------------------------------------- |
| `id`                   | BIGINT UNSIGNED |   No | auto      | Primary key                                 |
| `collection_target_id` | BIGINT UNSIGNED |   No | -         | FK ke `collection_targets`                  |
| `source_type`          | VARCHAR(30)     |   No | -         | `google_maps` atau `youtube`                |
| `status`               | VARCHAR(20)     |   No | `pending` | Status run (`pending`, `running`, `success`, `failed`) |
| `phase`                | VARCHAR(30)     |   No | `queued`  | Aktivitas run (`queued`, `collecting`, `persisting`, `analyzing`, `completed`, `failed`) |
| `external_run_id`      | VARCHAR(255)    |  Yes | NULL      | ID run eksternal, mis. Apify run ID         |
| `items_found`          | INT UNSIGNED    |   No | 0         | Jumlah item yang ditemukan                  |
| `items_saved`          | INT UNSIGNED    |   No | 0         | Jumlah item baru yang disimpan              |
| `items_duplicate`      | INT UNSIGNED    |   No | 0         | Jumlah item yang diabaikan karena duplicate |
| `progress_current`     | INT UNSIGNED    |   No | 0         | Progress entitas (mis. video diproses)      |
| `progress_total`       | INT UNSIGNED    |  Yes | NULL      | Total entitas yang akan diproses            |
| `items_relevant`       | INT UNSIGNED    |   No | 0         | Jumlah item dengan status relevant          |
| `items_irrelevant`     | INT UNSIGNED    |   No | 0         | Jumlah item dengan status irrelevant        |
| `items_uncertain`      | INT UNSIGNED    |   No | 0         | Jumlah item dengan status uncertain         |
| `started_at`           | TIMESTAMP       |  Yes | NULL      | Waktu mulai                                 |
| `finished_at`          | TIMESTAMP       |  Yes | NULL      | Waktu selesai                               |
| `error_message`        | TEXT            |  Yes | NULL      | Pesan error bila gagal                      |
| `created_at`           | TIMESTAMP       |   No | -         | Laravel timestamp                           |
| `updated_at`           | TIMESTAMP       |   No | -         | Laravel timestamp                           |

---

# 7. `collection_runs.source_type`

Nilai yang diperbolehkan:

```text
google_maps
youtube
```

Jangan membuat variasi nama seperti:

```text
google
gmap
maps
youtube_comment
yt
```

Gunakan nilai konsisten di database, backend, dan frontend.

Untuk MVP tidak perlu membuat tabel `sources_types`.

---

# 8. `collection_runs.status`

Status yang diperbolehkan:

```text
pending
running
success
failed
```

Flow normal:

```text
pending
   ↓
running
   ↓
success
```

Flow gagal:

```text
pending
   ↓
running
   ↓
failed
```

Status `success` berarti proses eksternal berhasil diproses oleh aplikasi.

`success` tidak selalu berarti ditemukan data.

Contoh:

```text
API berhasil
0 businesses
0 reviews
```

tetap:

```text
status = success
```

---

# 9. `external_run_id`

Field ini digunakan untuk menyimpan identifier dari proses eksternal.

Untuk Google Maps:

```text
external_run_id = Apify run ID
```

Untuk YouTube:

```text
external_run_id = NULL
```

kecuali sistem menggunakan identifier eksternal lain.

Tujuan utama field ini adalah debugging dan tracking.

Contoh:

```text
Apify Run:
abc123xyz
```

disimpan di:

```text
collection_runs.external_run_id
```

Jangan menggunakan `external_run_id` sebagai primary key aplikasi.

---

# 10. Collection Counters

Gunakan tiga counter:

```text
items_found
items_saved
items_duplicate
```

Contoh:

```text
items_found = 50
items_saved = 42
items_duplicate = 8
```

Tujuannya agar halaman status dapat menjelaskan hasil collection tanpa harus menghitung ulang seluruh database.

Counter adalah informasi hasil run, bukan source of truth untuk data.

Data actual tetap berada di `sources` dan `opinions`.

---

# 11. Table: `sources`

## Tujuan

Menyimpan entitas yang menjadi sumber opini.

Google Maps:

```text
source_type = google_maps
external_id = placeId
name = Nama bisnis
```

YouTube:

```text
source_type = youtube
external_id = videoId
name = Judul video
```

---

## Field

| Field         | Type            | Null | Default | Keterangan                   |
| ------------- | --------------- | ---: | ------- | ---------------------------- |
| `id`          | BIGINT UNSIGNED |   No | auto    | Primary key                  |
| `source_type` | VARCHAR(30)     |   No | -       | `google_maps` / `youtube`    |
| `external_id` | VARCHAR(255)    |   No | -       | ID asli sumber               |
| `name`        | VARCHAR(500)    |   No | -       | Nama bisnis atau judul video |
| `url`         | TEXT            |  Yes | NULL    | URL sumber                   |
| `metadata`    | JSON            |  Yes | NULL    | Data tambahan                |
| `created_at`  | TIMESTAMP       |   No | -       | Laravel timestamp            |
| `updated_at`  | TIMESTAMP       |   No | -       | Laravel timestamp            |

---

# 12. Source Identity

Satu source diidentifikasi dengan kombinasi:

```text
source_type + external_id
```

Contoh:

```text
google_maps + ChIJ123
```

atau:

```text
youtube + dQw4w9WgXcQ
```

Buat unique constraint:

```text
UNIQUE(source_type, external_id)
```

Ini penting agar bisnis/video yang ditemukan melalui collection berbeda tidak dibuat menjadi dua record.

---

# 13. Google Maps Source

Contoh:

```text
source_type:
google_maps

external_id:
ChIJxxxxxxxx

name:
Kedai Kopi ABC

url:
https://www.google.com/maps/...
```

`external_id` berasal dari `placeId` atau identifier stabil yang diberikan Actor.

Field tambahan dapat ditempatkan di `metadata`.

Contoh:

```json
{
    "category": "Cafe",
    "address": "Semarang",
    "rating": 4.7,
    "review_count": 123
}
```

---

# 14. YouTube Source

Contoh:

```text
source_type:
youtube

external_id:
abc123xyz

name:
Review Kopi Lokal Semarang

url:
https://www.youtube.com/watch?v=abc123xyz
```

Metadata dapat berisi:

```json
{
    "channel_name": "Example Channel",
    "published_at": "2026-09-20T10:00:00Z"
}
```

Jangan membuat tabel terpisah `youtube_videos` hanya untuk menyimpan informasi tersebut.

---

# 15. Table: `opinions`

## Tujuan

`opinions` adalah tabel inti sistem.

Semua review Google Maps dan komentar YouTube dinormalisasi ke tabel yang sama.

Contoh:

```text
Google Maps review
       ↓
opinions

YouTube comment
       ↓
opinions
```

---

# 16. Field `opinions`

| Field              | Type             | Null | Default | Keterangan                        |
| ------------------ | ---------------- | ---: | ------- | --------------------------------- |
| `id`               | BIGINT UNSIGNED  |   No | auto    | Primary key                       |
| `source_id`        | BIGINT UNSIGNED  |   No | -       | FK ke `sources`                   |
| `source_type`      | VARCHAR(30)      |   No | -       | `google_maps` / `youtube`         |
| `external_id`      | VARCHAR(255)     |   No | -       | ID review/comment asli            |
| `source_parent_id` | VARCHAR(255)     |  Yes | NULL    | Place ID / video ID               |
| `author_name`      | VARCHAR(255)     |  Yes | NULL    | Nama penulis                      |
| `content`          | TEXT             |   No | -       | Isi opini                         |
| `rating`           | TINYINT UNSIGNED |  Yes | NULL    | Rating 1–5 untuk Google Maps      |
| `published_at`     | TIMESTAMP        |  Yes | NULL    | Waktu publikasi opini             |
| `collected_at`     | TIMESTAMP        |   No | -       | Waktu data dikumpulkan            |
| `sentiment`        | VARCHAR(20)      |  Yes | NULL    | `positive`, `neutral`, `negative` |
| `relevance_status` | VARCHAR(20)      |   No | `pending` | `pending`, `relevant`, `uncertain`, `irrelevant` |
| `relevance_score`  | SMALLINT         |  Yes | NULL    | Skor numerik rule-based relevance |
| `relevance_method` | VARCHAR(30)      |  Yes | NULL    | `rule_based`, `source_native`     |
| `relevance_reason` | VARCHAR(50)      |  Yes | NULL    | Alasan kode relevansi             |
| `metadata`         | JSON             |  Yes | NULL    | Data tambahan                     |
| `created_at`       | TIMESTAMP        |   No | -       | Laravel timestamp                 |
| `updated_at`       | TIMESTAMP        |   No | -       | Laravel timestamp                 |

---

# 17. `opinions.source_id`

`source_id` adalah foreign key ke:

```text
sources.id
```

Contoh:

```text
sources
id = 15
source_type = google_maps
external_id = ChIJ123
```

Maka seluruh review bisnis tersebut dapat:

```text
opinions.source_id = 15
```

Dengan demikian:

```text
Source
  ↓
Opinion
```

menjadi relationship utama untuk feed.

---

# 18. `opinions.source_type`

Walaupun `source_id` sudah menunjukkan parent source, `source_type` tetap disimpan pada opinion.

Alasan:

* filtering lebih sederhana;
* query feed lebih mudah;
* source type tersedia tanpa join;
* validasi source dapat dilakukan saat normalisasi.

Nilai:

```text
google_maps
youtube
```

harus konsisten dengan `collection_runs.source_type` dan `sources.source_type`.

---

# 19. `opinions.external_id`

Identifier asli opini.

Google Maps:

```text
reviewId
```

YouTube:

```text
commentId
```

Unique constraint:

```text
UNIQUE(source_type, external_id)
```

Ini merupakan constraint utama untuk deduplication.

Contoh:

```text
google_maps + review123
```

tidak boleh muncul dua kali.

Begitu juga:

```text
youtube + comment123
```

---

# 20. `source_parent_id`

Field ini menyimpan identifier parent dari sumber opini.

Google Maps:

```text
placeId
```

YouTube:

```text
videoId
```

Contoh:

```text
Google Maps:
source_parent_id = ChIJ123

YouTube:
source_parent_id = abc123
```

Field ini membantu filtering dan debugging.

`source_parent_id` tidak menjadi unique.

Satu bisnis dapat memiliki banyak review.

Satu video dapat memiliki banyak komentar.

---

# 21. `author_name`

Nama penulis opini.

Contoh:

```text
Budi
```

Field nullable karena tidak semua response eksternal harus menyediakan informasi author yang dapat digunakan.

Jangan membuat sistem gagal hanya karena `author_name` kosong.

Nama author bukan identifier.

Jangan membuat:

```text
UNIQUE(author_name)
```

karena satu user dapat menulis banyak opini.

---

# 22. `content`

Isi opini.

Contoh:

```text
Kopinya enak dan tempatnya nyaman.
```

Field wajib.

Jika sumber memiliki item tanpa teks:

```text
content = empty
```

maka item tersebut dapat dilewati dari `opinions` jika memang tidak memiliki nilai opini yang dapat dianalisis.

Jangan mengganti content dengan data sintetis.

---

# 23. `rating`

Rating hanya digunakan oleh sumber yang memang menyediakan rating.

Google Maps:

```text
1–5
```

YouTube:

```text
NULL
```

Constraint aplikasi:

```text
rating >= 1
rating <= 5
```

jika tidak null.

Tidak perlu membuat rating `0` untuk YouTube.

`NULL` memiliki arti:

> sumber tidak menyediakan rating.

---

# 24. `published_at`

Tanggal ketika opini dipublikasikan pada platform.

Contoh:

```text
2026-09-20 10:30:00
```

Nullable karena data eksternal tidak selalu dapat menyediakan waktu yang valid.

Jangan menggunakan `created_at` sebagai pengganti `published_at`.

---

# 25. `collected_at`

Timestamp ketika sistem memperoleh opini.

Contoh:

```text
published_at = 2026-09-20
collected_at = 2026-10-01
```

Perbedaan ini penting untuk:

* monitoring;
* historical collection;
* future incremental scraping.

---

# 26. `sentiment`

Field sentiment:

```text
positive
neutral
negative
```

Field nullable.

Sebelum sentiment processing:

```text
sentiment = NULL
```

Setelah processing:

```text
sentiment = positive
```

Jangan menggunakan string kosong untuk kondisi belum dianalisis.

---

# 27. Sentiment Reprocessing

Sentiment harus dapat dihitung ulang tanpa membuat opini baru.

Contoh:

```text
Opinion #100
sentiment = positive
```

Kemudian model sentiment diperbaiki.

Sistem boleh menjalankan:

```text
sentiment = neutral
```

tanpa mengubah:

```text
source
external_id
content
published_at
```

Artinya sentiment adalah atribut pemrosesan, bukan identitas opini.

---

# 28. `metadata`

`metadata` digunakan untuk field tambahan yang tidak dibutuhkan sebagai kolom utama.

Contoh Google Maps:

```json
{
    "review_url": "https://...",
    "owner_response": "Terima kasih...",
    "owner_response_date": "2026-09-21",
    "likes_count": 4
}
```

Contoh YouTube:

```json
{
    "like_count": 10
}
```

Jangan membuat kolom database baru setiap kali external source menambahkan field minor.

Namun field yang digunakan untuk:

* filtering;
* sorting;
* unique constraint;
* relationship;
* business logic utama;

harus menjadi kolom biasa, bukan disimpan hanya di JSON.

---

# 29. Foreign Keys

Gunakan foreign key:

```text
collection_runs.collection_target_id
    → collection_targets.id

opinions.source_id
    → sources.id
```

Relasi:

```text
CollectionTarget hasMany CollectionRuns

CollectionRun belongsTo CollectionTarget

Source hasMany Opinions

Opinion belongsTo Source
```

Tidak perlu cascading delete secara agresif.

---

# 30. Delete Behavior

Untuk MVP, gunakan behavior yang aman.

### `collection_targets`

Jika target dihapus dan masih memiliki collection runs, jangan otomatis menghapus data opini.

`collection_runs` dapat dihapus hanya jika memang diperlukan untuk cleanup.

### `sources`

Jangan menghapus source jika masih memiliki opinions.

### `opinions`

Opinion dapat dihapus secara eksplisit jika diperlukan.

Jangan menggunakan:

```text
ON DELETE CASCADE
```

secara sembarangan pada seluruh database.

Tujuannya untuk mencegah satu operasi delete kecil menghilangkan data collection yang sudah dikumpulkan.

---

# 31. Index

Gunakan index untuk query yang benar-benar umum.

## `collection_targets`

```text
index(keyword)
```

Jika aplikasi sering memfilter berdasarkan location:

```text
index(location)
```

---

## `collection_runs`

Gunakan:

```text
index(collection_target_id)
index(source_type)
index(status)
index(started_at)
```

---

## `sources`

Gunakan:

```text
unique(source_type, external_id)
```

dan jika diperlukan:

```text
index(source_type)
```

---

## `opinions`

Gunakan:

```text
unique(source_type, external_id)
index(source_id)
index(source_type)
index(published_at)
index(sentiment)
```

Tujuannya:

* deduplication;
* feed sorting;
* filter source;
* filter sentiment.

Jangan membuat index pada setiap kolom hanya karena tersedia.

---

# 32. Composite Unique Constraints

Constraint paling penting:

```text
sources:
UNIQUE(source_type, external_id)

opinions:
UNIQUE(source_type, external_id)
```

Contoh:

```text
source_type = google_maps
external_id = review123
```

tidak boleh ada dua record di `opinions`.

---

# 33. Mengapa `source_id` dan `source_type` Keduanya Disimpan?

Secara teori `source_type` dapat diketahui melalui relationship:

```text
opinions.source_id
    ↓
sources.source_type
```

Namun `source_type` disimpan langsung pada `opinions` untuk kebutuhan query yang sangat umum:

```text
GET /opinions?source=google_maps
```

dan:

```text
GET /opinions?source=youtube
```

Tanpa harus selalu melakukan join hanya untuk filtering source.

Namun aplikasi harus menjaga konsistensi:

```text
opinions.source_type
==
sources.source_type
```

Jika terjadi mismatch, data dianggap invalid dan harus diperbaiki di normalizer/service, bukan di UI.

---

# 34. Source Parent Validation

Sistem harus memastikan:

### Google Maps

```text
source_type = google_maps
source_parent_id = placeId
source_id → source Google Maps
```

### YouTube

```text
source_type = youtube
source_parent_id = videoId
source_id → source YouTube
```

Jangan mencampur:

```text
google_maps opinion
+
youtube source
```

---

# 35. Normalization Boundary

External response tidak boleh langsung dipersist.

Pipeline:

```text id="9fup3k"
External API
    ↓
Raw Response
    ↓
Normalizer
    ↓
Normalized Data
    ↓
Validation
    ↓
Model
    ↓
Database
```

Contoh:

```text
Google Maps `reviewId`
        ↓
Opinion `external_id`
```

dan:

```text
YouTube `commentId`
        ↓
Opinion `external_id`
```

---

# 36. Upsert vs Create

Collection harus menggunakan mekanisme yang aman terhadap duplicate.

Diperbolehkan menggunakan:

```text
updateOrCreate
```

atau:

```text
upsert
```

selama unique constraint database tetap ada.

Database constraint merupakan pengaman terakhir.

Jangan hanya mengandalkan:

```text
if exists(...)
```

di application code tanpa unique constraint.

Alasannya adalah race condition masih dapat menghasilkan duplicate.

---

# 37. Duplicate Handling

Jika item sudah ada:

```text
items_duplicate += 1
```

dan proses dilanjutkan.

Jangan menganggap duplicate sebagai error.

Contoh:

```text
50 items found
42 new
8 duplicate
```

Run tetap:

```text
success
```

---

# 38. Re-collection

Collection yang sama dapat dijalankan kembali.

Contoh:

```text
Target:
kopi + Semarang

Run 1:
50 items

Run 2:
50 existing + 5 new
```

Database menjadi:

```text
55 unique opinions
```

bukan:

```text
105 opinions
```

---

# 39. Target vs Source

`collection_targets` mewakili **apa yang ingin dicari**.

`sources` mewakili **entitas yang ditemukan**.

Contoh:

```text
Target:
"kopi" + "Semarang"

Source:
Kedai Kopi ABC
Source:
Kedai Kopi XYZ
Source:
Kopi DEF
```

Jangan membuat satu source baru hanya karena target yang berbeda menemukan entitas yang sama.

---

# 40. Target vs Opinion

`opinions` mewakili data opini yang benar-benar diperoleh.

Contoh:

```text
Target A:
"kopi" + "Semarang"

Target B:
"kedai kopi" + "Semarang"
```

Keduanya dapat menemukan:

```text
Kedai Kopi ABC
```

Review yang sama tetap hanya boleh muncul sekali di `opinions`.

MVP tidak perlu menyimpan tabel hubungan target-opinion.

Jika kebutuhan tersebut muncul kemudian, tambahkan secara eksplisit sebagai perubahan model.

---

# 41. Collection Run Isolation

Satu `collection_run` hanya mewakili satu source type.

Contoh:

```text
Run #10:
source_type = google_maps

Run #11:
source_type = youtube
```

Jangan:

```text
Run #10:
source_type = google_maps + youtube
```

pada field yang sama.

Ini membuat status dan error lebih mudah dilacak.

---

# 42. Data Retention

MVP tidak memiliki automatic deletion.

Data yang sudah dikumpulkan tetap disimpan sampai administrator atau developer menghapusnya secara sengaja.

Jangan membuat:

```text
auto delete setelah 30 hari
```

atau:

```text
automatic cleanup
```

tanpa requirement.

---

# 43. Timestamps

Semua tabel menggunakan Laravel timestamps:

```text
created_at
updated_at
```

Selain itu:

`collection_runs`:

```text
started_at
finished_at
```

`opinions`:

```text
published_at
collected_at
```

Perbedaan fungsi harus dipertahankan.

---

# 44. Timezone

Aplikasi menggunakan timezone project yang telah ditetapkan pada environment Laravel.

Database harus menyimpan timestamp secara konsisten.

Jangan melakukan timezone conversion berbeda untuk setiap source.

Conversion untuk display dilakukan pada application/presentation layer.

---

# 45. Enum vs String

Untuk MVP, field berikut dapat menggunakan string:

```text
source_type
status
sentiment
```

Daripada membuat database ENUM yang ketat.

Nilai valid tetap harus dikontrol oleh application layer.

Alasan:

* lebih mudah mengubah value;
* lebih portable;
* lebih mudah saat perkembangan MVP.

Namun application validation tetap wajib.

---

# 46. Model Eloquent

Model minimum:

```text id="v9ocj3"
CollectionTarget
CollectionRun
Source
Opinion
```

Relationship:

```php
CollectionTarget::hasMany(CollectionRun::class);

CollectionRun::belongsTo(CollectionTarget::class);

Source::hasMany(Opinion::class);

Opinion::belongsTo(Source::class);
```

Tidak perlu membuat model tambahan untuk:

```text
GoogleMapsReview
YouTubeComment
```

karena keduanya sudah dinormalisasi sebagai `Opinion`.

---

# 47. Attribute Casting

JSON:

```text
metadata → array
```

Date/time:

```text
created_at
updated_at
started_at
finished_at
published_at
collected_at
```

gunakan Laravel datetime casting.

Contoh:

```php
protected $casts = [
    'metadata' => 'array',
    'published_at' => 'datetime',
    'collected_at' => 'datetime',
];
```

Implementasi aktual harus mengikuti versi Laravel yang digunakan repository.

---

# 48. Query Feed

Feed utama mengambil:

```text
opinions
```

dan dapat eager load:

```text
source
```

Contoh konsep:

```text
Opinion
  ↓
Source
```

Query harus menghindari N+1 query.

Namun jangan membuat repository pattern atau query abstraction baru hanya untuk satu query feed.

---

# 49. Query Filter Minimum

Feed harus dapat difilter berdasarkan:

```text
source_type
sentiment
```

Jika dibutuhkan:

```text
published_at range
```

Query dasar:

```text
opinions
ORDER BY published_at DESC
```

---

# 50. Pagination

Feed menggunakan pagination.

Default:

```text
20 opinions per page
```

Nilai dapat berubah berdasarkan UI.

Jangan mengambil seluruh tabel `opinions` sekaligus apabila datanya sudah besar.

---

# 51. Data Statistics

Indikator dapat dihitung dari `opinions`.

Contoh:

```text
COUNT(*)
COUNT(source_type = google_maps)
COUNT(source_type = youtube)
COUNT(sentiment = positive)
COUNT(sentiment = neutral)
COUNT(sentiment = negative)
```

Untuk MVP, query sederhana sudah cukup.

Tidak perlu membuat data warehouse atau materialized statistics table.

---

# 52. Keyword Frequency

Frekuensi keyword dapat dihitung dari `content`.

MVP dapat menggunakan pemrosesan sederhana.

Jangan menambahkan full-text search engine hanya untuk keyword frequency.

Jika menggunakan MySQL full-text capabilities, implementasinya harus tetap sederhana dan tidak mengubah schema secara berlebihan.

---

# 53. Sentiment Data Lifecycle

Status:

```text
NULL
  ↓
positive / neutral / negative
```

Jika sentiment processor gagal:

```text
sentiment = NULL
```

Opini tetap tersimpan.

Jangan menghapus opini hanya karena sentiment gagal diproses.

Collection dan sentiment adalah dua proses yang terpisah.

---

# 54. Collection dan Sentiment Independence

Arsitektur:

```text
Collection
   ↓
Opinion
   ↓
Sentiment Processing
```

bukan:

```text
Collection
   ↓
Sentiment wajib berhasil
   ↓
baru simpan Opinion
```

Data collection harus tetap berhasil meskipun sentiment processing gagal.

Hal ini memungkinkan sentiment diproses ulang kemudian.

---

# 55. Migration Order

Migration harus dibuat dengan urutan:

```text
1. collection_targets
2. collection_runs
3. sources
4. opinions
```

Karena foreign key:

```text
collection_runs → collection_targets
opinions → sources
```

---

# 56. Migration Safety

Migration harus:

* menggunakan foreign key;
* menggunakan index yang dibutuhkan;
* menggunakan nullable sesuai model;
* memiliki unique constraint;
* tidak menghapus existing production data jika tidak diperlukan;
* dapat dijalankan dari environment baru.

Jangan memasukkan sample/API data ke migration.

Seed data dapat dibuat terpisah jika diperlukan untuk development.

---

# 57. Seeder Development

Optional seed:

```text
1 CollectionTarget
2 Sources
5 Opinions
```

digunakan untuk pengembangan UI.

Seed tidak boleh menggunakan:

* credential asli;
* data personal nyata;
* token;
* hasil scraping besar.

---

# 58. Sample Data

Contoh development:

```text
Target:
kopi
Semarang
```

Source:

```text
Google Maps:
Kedai Kopi ABC

YouTube:
Review Kopi Lokal Semarang
```

Opinions:

```text
Google Maps:
"Kopinya enak."
rating = 5

YouTube:
"Harganya menurut saya cukup murah."
rating = NULL
```

---

# 59. Data Integrity Rules

Database dan application layer harus menjamin:

1. `source_type` hanya bernilai valid.
2. `external_id` tidak kosong.
3. `opinions.source_id` menunjuk source yang valid.
4. `opinions.source_type` konsisten dengan source.
5. Google Maps rating berada pada 1–5 jika ada.
6. YouTube rating selalu NULL.
7. `published_at` tidak digunakan sebagai unique key.
8. `content` tidak boleh dibuat secara sintetis.
9. duplicate external ID tidak boleh disimpan.
10. sentiment hanya memiliki value valid jika tidak NULL.

---

# 60. Data Integrity Example

Valid:

```text
source:
google_maps
external_id:
review123

opinion:
source_type:
google_maps

external_id:
review123

rating:
5
```

Invalid:

```text
source:
youtube

opinion:
source_type:
google_maps
```

Invalid:

```text
source_type:
youtube

rating:
5
```

Invalid:

```text
source_type:
google_maps

external_id:
NULL
```

Invalid:

```text
sentiment:
very_positive
```

---

# 61. Definition of Done

Data model dianggap selesai apabila:

```text
✓ 4 migration utama tersedia
✓ Foreign key bekerja
✓ Source unique constraint bekerja
✓ Opinion unique constraint bekerja
✓ CollectionRun mempunyai target
✓ Opinion mempunyai source
✓ Google Maps dapat dipetakan ke Source + Opinion
✓ YouTube dapat dipetakan ke Source + Opinion
✓ Rating Google Maps dapat disimpan
✓ Rating YouTube dapat NULL
✓ Sentiment dapat NULL sebelum processing
✓ Metadata dapat menyimpan field tambahan
✓ Feed dapat melakukan pagination
✓ Feed dapat filter source
✓ Duplicate collection tidak membuat duplicate opinion
```

---

# 62. Hal yang Tidak Boleh Ditambahkan

Jangan menambahkan tabel berikut pada baseline MVP tanpa requirement baru:

```text
users
teams
organizations
subscriptions
payments
scraper_logs
api_usage_logs
google_maps_reviews
youtube_comments
keywords
sentiments
sentiment_models
topics
categories
tags
```

Beberapa kebutuhan tersebut memang mungkin relevan di versi lanjutan, tetapi belum diperlukan untuk MVP.

---

# 63. Perubahan Model di Masa Depan

Jika ternyata kebutuhan baru membutuhkan tabel tambahan, perubahan harus melalui langkah:

```text
Requirement
    ↓
Evaluasi kebutuhan
    ↓
Update docs/MVP.md
    ↓
Update docs/DATA_MODEL.md
    ↓
Migration
    ↓
Implementation
```

Jangan membuat schema baru hanya karena agent melihat kemungkinan future feature.

---

# 64. Single Source of Truth

Untuk struktur data:

```text
docs/DATA_MODEL.md
```

adalah sumber kebenaran utama.

Jika source API memiliki field baru:

```text
DATA_SOURCES.md
```

menjelaskan field eksternal.

Jika field tersebut perlu menjadi bagian dari database:

```text
DATA_MODEL.md
```

harus diperbarui terlebih dahulu sebelum migration dibuat.

---

# 65. Ringkasan Model

```text
┌──────────────────────┐
│  collection_targets  │
├──────────────────────┤
│ id                   │
│ keyword              │
│ location             │
│ created_at           │
│ updated_at           │
└──────────┬───────────┘
           │ 1:N
           ▼
┌──────────────────────┐
│   collection_runs    │
├──────────────────────┤
│ id                   │
│ collection_target_id │
│ source_type          │
│ status               │
│ external_run_id      │
│ items_found          │
│ items_saved          │
│ items_duplicate      │
│ started_at           │
│ finished_at          │
│ error_message        │
└──────────────────────┘


┌──────────────────────┐
│       sources        │
├──────────────────────┤
│ id                   │
│ source_type          │
│ external_id          │
│ name                 │
│ url                  │
│ metadata             │
└──────────┬───────────┘
           │ 1:N
           ▼
┌──────────────────────┐
│       opinions       │
├──────────────────────┤
│ id                   │
│ source_id            │
│ source_type          │
│ external_id          │
│ source_parent_id     │
│ author_name          │
│ content              │
│ rating               │
│ published_at         │
│ collected_at         │
│ sentiment            │
│ metadata             │
└──────────────────────┘
```

Model ini sengaja dibuat kecil tetapi sudah mencakup kebutuhan utama MVP:

```text
Collection
    ↓
Source
    ↓
Opinion
    ↓
Feed
    ↓
Sentiment
```

Tidak ada tabel tambahan yang dibutuhkan untuk alur dasar tersebut.
