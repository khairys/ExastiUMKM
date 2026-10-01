# MVP Specification — Pemantau Sentimen Inovasi UMKM

## 1. Tujuan Dokumen

Dokumen ini mendefinisikan ruang lingkup, tujuan, alur utama, teknologi, batasan, tahapan implementasi, dan kriteria penerimaan untuk MVP proyek **Pemantau Sentimen Inovasi UMKM**.

Dokumen ini menjadi **single source of truth untuk scope MVP**.

Semua implementasi harus mengacu pada dokumen ini. Perubahan scope, teknologi, struktur proses, atau penambahan fitur yang tidak tercantum di sini harus memiliki alasan yang jelas dan tidak boleh dilakukan hanya karena dianggap "lebih baik" oleh coding agent.

Tujuan utama MVP adalah membuktikan bahwa sistem dapat:

1. menerima keyword dan lokasi dari pengguna;
2. mengumpulkan opini publik dari Google Maps dan YouTube;
3. melakukan normalisasi data dari kedua sumber;
4. menyimpan data secara terstruktur dan tidak duplikat;
5. menampilkan opini dalam bentuk timeline/feed;
6. menghasilkan indikator dasar dari opini yang terkumpul;
7. melakukan klasifikasi sentimen sederhana sebagai dasar fitur pemantauan sentimen.

MVP tidak ditujukan untuk menjadi sistem scraping skala besar atau sistem machine learning produksi.

---

# 2. Latar Belakang Studi Kasus

Studi kasus:

**Pemantau Sentimen Inovasi UMKM**

UMKM membutuhkan informasi mengenai opini publik untuk memahami tanggapan pasar terhadap produk atau layanan mereka. Data opini dapat berasal dari platform publik seperti Google Maps dan YouTube.

Masalah yang ingin diselesaikan:

* opini tersebar di berbagai platform;
* data memiliki struktur yang berbeda antarplatform;
* pengumpulan opini secara manual tidak efisien;
* opini yang terkumpul sulit dipantau jika tidak disatukan;
* jumlah opini dan kecenderungan sentimen sulit dilihat secara cepat.

Sistem yang dibangun akan menggabungkan data dari dua sumber ke dalam satu feed sehingga opini dapat dipantau dari satu tempat.

---

# 3. Definisi MVP

MVP adalah aplikasi web yang memungkinkan pengguna memasukkan:

* keyword;
* lokasi.

Kemudian sistem melakukan:

```text
Keyword + Lokasi
       ↓
 Submit Form → HTTP 202 Accepted
       ↓
 Queue Jobs (Database Queue)
       ↓
 Worker Execution (Google Maps & YouTube)
       ↓
 Normalization & Deduplication
       ↓
 Relevance Filtering (YouTube rule-based, Maps source_native)
       ↓
 Sentiment Analysis (hanya untuk opini relevan)
       ↓
 MySQL Persistence (Progressive per video)
       ↓
 Status Polling (GET /collection-runs/status)
       ↓
 Timeline / Feed & Basic Indicators (Hanya Relevan)
```

MVP harus dapat menjalankan satu alur lengkap dari input hingga opini muncul pada feed.

---

# 4. Target Penggunaan

Contoh penggunaan:

```text
Keyword : kopi
Lokasi  : Semarang
```

Sistem kemudian:

1. mencari bisnis yang relevan di Google Maps;
2. mengambil review Google Maps;
3. mencari video YouTube yang relevan dengan keyword;
4. mengambil komentar dari video;
5. mengubah kedua jenis data menjadi format opini yang seragam;
6. menyimpan opini;
7. menghindari penyimpanan opini yang sama lebih dari sekali;
8. menampilkan opini dalam timeline;
9. menghitung indikator dasar;
10. mengklasifikasikan opini ke sentimen positif, netral, atau negatif.

---

# 5. Scope MVP

## 5.1 Fitur Wajib

### A. Input pencarian

Pengguna dapat memasukkan:

* keyword;
* lokasi.

Contoh:

```text
Keyword: kopi
Lokasi: Semarang
```

Sistem harus melakukan validasi input dasar dan menolak input kosong.

---

### B. Google Maps Collection

Google Maps menggunakan satu Apify Actor:

```text
Actor:
compass/crawler-google-places
```

Actor digunakan untuk mencari bisnis berdasarkan keyword/lokasi dan mengambil informasi review.

Actor saat ini mendukung pencarian berdasarkan search term dan lokasi, pembatasan jumlah tempat melalui `maxCrawledPlacesPerSearch`, serta pengambilan review melalui `maxReviews`. Output review menyediakan field seperti review text, published date, stars, review ID, dan review URL.

Untuk MVP, sistem hanya menggunakan data yang benar-benar dibutuhkan.

Data bisnis minimum:

```text
place_id
business_name
category
address
google_maps_url
rating
review_count
```

Data review minimum:

```text
review_id
reviewer_name
review_text
rating
published_at
review_url
owner_response
```

Field lain dari Actor tidak perlu diproses kecuali dibutuhkan oleh fitur MVP.

Jangan mengaktifkan enrichment seperti email bisnis, social media, lead enrichment, atau fitur tambahan lain yang tidak berhubungan dengan studi kasus.

---

### C. YouTube Collection

YouTube menggunakan:

```text
YouTube Data API v3
```

Pipeline:

```text
Keyword
   ↓
search.list
   ↓
Video IDs
   ↓
commentThreads.list
   ↓
Comments
```

`search.list` digunakan untuk menemukan video berdasarkan query dan dapat dibatasi menggunakan `maxResults`. `commentThreads.list` digunakan untuk mendapatkan komentar dari video tertentu dan mendukung pagination menggunakan `nextPageToken`.

Data video minimum:

```text
video_id
title
channel_name
published_at
video_url
```

Data komentar minimum:

```text
comment_id
video_id
author_name
content
published_at
like_count
```

Lokasi untuk YouTube tidak dianggap sebagai geographic filter yang identik dengan Google Maps.

Contoh:

```text
keyword = kopi
location = Semarang
```

dapat diterjemahkan menjadi query:

```text
"Kopi Semarang"
```

Hal ini karena hasil pencarian YouTube tidak otomatis terbatas pada bisnis atau wilayah administratif tertentu hanya karena sebuah lokasi dimasukkan ke interface aplikasi.

---

# 6. Arti "Live Feed"

Istilah "live feed" dalam MVP ini **tidak berarti WebSocket atau real-time streaming**.

Live feed berarti:

> feed menampilkan data opini terbaru yang sudah berhasil dikumpulkan oleh sistem dan dapat diperbarui setiap kali collection selesai.

Contoh:

```text
User melakukan collection
        ↓
Google Maps + YouTube
        ↓
Data masuk database
        ↓
Feed diperbarui
```

Tidak diperlukan:

```text
WebSocket
Pusher
SSE
live polling setiap detik
```

pada MVP.

---

# 7. Normalisasi Data

Google Maps dan YouTube memiliki format data berbeda.

Keduanya harus diubah menjadi satu struktur opini.

Format konseptual:

```text
Opinion
├── source
├── external_id
├── source_parent_id
├── author_name
├── content
├── rating
├── published_at
├── collected_at
└── metadata
```

Contoh Google Maps:

```text
source = google_maps
external_id = review_id
source_parent_id = place_id
author_name = Budi
content = "Kopinya enak dan tempatnya nyaman"
rating = 5
```

Contoh YouTube:

```text
source = youtube
external_id = comment_id
source_parent_id = video_id
author_name = Andi
content = "Produknya menurut saya semakin bagus"
rating = null
```

Field `rating` untuk YouTube bernilai `null`.

Normalisasi harus dilakukan sebelum data masuk ke tabel opini.

---

# 8. Deduplication

Deduplication merupakan fitur wajib.

Jika collection dilakukan dua kali terhadap sumber yang sama, opini yang sudah tersimpan tidak boleh dibuat ulang.

Contoh:

```text
Collection #1
→ Review A
→ Review B
→ Review C

Collection #2
→ Review A
→ Review B
→ Review C
```

Database tetap:

```text
Review A
Review B
Review C
```

bukan:

```text
Review A
Review B
Review C
Review A
Review B
Review C
```

Gunakan identifier asli dari sumber sebagai dasar deduplikasi jika tersedia.

Prioritas:

```text
Google Maps:
review_id

YouTube:
comment_id
```

Jangan menggunakan isi teks sebagai satu-satunya identifier karena dua opini berbeda dapat memiliki teks yang sama.

---

# 9. Collection Status

Setiap proses pengumpulan harus memiliki status.

Status minimum:

```text
pending
running
success
failed
```

Flow:

```text
pending
   ↓
running
   ↓
success
```

atau:

```text
pending
   ↓
running
   ↓
failed
```

Informasi minimum yang dicatat:

```text
source
keyword
location
status
started_at
finished_at
error_message
```

Tujuannya adalah agar kegagalan collection dapat diketahui dan tidak dianggap sebagai tidak adanya data.

---

# 10. Sentiment

Sentiment merupakan bagian dari target akhir MVP, tetapi **bukan bagian dari tahap awal data collection**.

Sentiment hanya diproses setelah:

```text
collection
→ normalization
→ deduplication
→ storage
```

berhasil.

Output minimum:

```text
positive
neutral
negative
```

Sentiment harus disimpan pada opini atau tabel terkait yang jelas hubungannya dengan opini.

Untuk MVP:

* tidak perlu melatih model deep learning sendiri;
* tidak perlu membuat pipeline NLP yang kompleks;
* tidak perlu LLM jika belum diperlukan;
* sistem harus menggunakan pendekatan yang sederhana, dapat diuji, dan cukup untuk demo.

Metode sentiment yang digunakan harus ditetapkan kemudian berdasarkan keterbatasan waktu, data, bahasa Indonesia, dan kebutuhan kompetisi.

Jangan membangun sentiment system sebelum collection dan feed stabil.

---

# 11. Indikator Dasar

Sistem harus menyediakan indikator sederhana dari data yang telah dikumpulkan.

Minimum:

```text
Total opinions
Google Maps opinions
YouTube opinions
Positive opinions
Neutral opinions
Negative opinions
```

Indikator keyword juga dapat dihitung dari opini yang terkumpul.

Contoh:

```text
Keyword paling sering:
kopi
pelayanan
harga
tempat
rasa
```

Tujuan indikator bukan membuat sistem BI lengkap.

Tidak perlu membuat:

```text
dashboard enterprise
dozens of charts
complex forecasting
predictive analytics
```

---

# 12. Timeline / Feed

Feed menjadi tampilan utama setelah collection.

Setiap opini minimal menampilkan:

```text
source
author
content
published_at
rating (jika tersedia)
sentiment (jika sudah diproses)
```

Contoh:

```text
Google Maps
★★★★★

"Kopinya enak dan tempatnya nyaman."

Budi
2 hari lalu
Positive
```

atau:

```text
YouTube

"Menurut saya produknya semakin bagus."

Andi
3 hari lalu
Positive
```

Feed minimum mendukung:

```text
Semua
Google Maps
YouTube
```

Pengurutan default:

```text
published_at DESC
```

Data terbaru ditampilkan terlebih dahulu.

---

# 13. Arsitektur MVP

Arsitektur yang digunakan:

```text
                     User
                       │
                       ▼
                Laravel Application
                       │
          ┌────────────┴────────────┐
          │                         │
          ▼                         ▼
      Google Maps                YouTube
          │                         │
      Apify API              YouTube Data API
          │                         │
          ▼                         ▼
 Google Maps Scraper      Search + Comments
          │                         │
          └────────────┬────────────┘
                       ▼
                  Normalizer
                       │
                       ▼
                  Deduplication
                       │
                       ▼
                     MySQL
                       │
           ┌───────────┴───────────┐
           ▼                       ▼
         Feed                  Sentiment
```

Google Maps tetap menggunakan satu Actor:

```text
compass/crawler-google-places
```

Actor dapat dijalankan dan dipantau melalui Apify API sehingga Laravel dapat menggunakannya sebagai sumber data eksternal.

Tidak diperlukan Python collector terpisah.

---

# 14. Teknologi

## Backend

```text
Laravel
```

Laravel bertanggung jawab terhadap:

* input pengguna;
* collection orchestration;
* API integration;
* normalization;
* database;
* feed;
* sentiment processing;
* error handling.

## Database

```text
MySQL
```

## Google Maps

```text
Apify API
Actor: compass/crawler-google-places
```

## YouTube

```text
YouTube Data API v3
```

## Frontend

Gunakan stack frontend yang telah tersedia di repository.

Jangan melakukan migrasi frontend hanya untuk MVP apabila stack yang ada sudah dapat digunakan.

---

# 15. Struktur Data Konseptual

MVP menggunakan entitas utama berikut:

```text
CollectionTarget
CollectionRun
Source
Opinion
```

Relasi konseptual:

```text
CollectionTarget
       │
       └── CollectionRun

Source
       │
       └── Opinion
```

`Opinion` merupakan entitas utama untuk feed dan sentiment.

Detail field dan migration dibahas pada:

```text
docs/DATA_MODEL.md
```

Jangan membuat struktur database yang bertentangan dengan dokumen tersebut.

---

# 16. Batas Data untuk MVP

MVP harus menggunakan batas collection yang kecil.

Default awal:

```text
Google Maps:
3–5 bisnis per collection
10–20 review per bisnis

YouTube:
3–5 video per collection
10–20 komentar per video
```

Nilai tersebut merupakan batas pengujian awal dan dapat disesuaikan setelah biaya serta stabilitas collection diketahui.

Untuk Google Maps, `maxCrawledPlacesPerSearch` membatasi jumlah tempat per search term, sedangkan `maxReviews` membatasi jumlah review per tempat. Pengambilan review merupakan fitur berbayar tambahan pada Actor sehingga konfigurasi harus tetap konservatif.

Jangan mengambil ribuan review hanya karena Actor mampu melakukannya.

---

# 17. Batas YouTube API

Penggunaan YouTube harus memperhatikan quota.

`search.list` merupakan operasi yang perlu dibatasi dan setiap request dapat mengonsumsi quota. `commentThreads.list` memiliki biaya quota 1 unit per request. YouTube juga menerapkan pagination sehingga mengambil banyak halaman berarti menambah request.

Implementasi harus:

* membatasi jumlah video;
* membatasi jumlah halaman komentar;
* tidak melakukan pagination tanpa batas;
* menyimpan hasil yang sudah diperoleh;
* menghindari request yang tidak diperlukan.

Default quota dan aturan quota harus dianggap sebagai constraint eksternal yang dapat berubah. Karena itu, nilai quota tidak boleh ditanamkan sebagai business rule yang sulit diubah.

---

# 18. Tahapan Implementasi

Implementasi harus dilakukan bertahap.

## Phase 0 — Repository & Scope Verification

Tujuan:

Memastikan agent memahami project yang sebenarnya sebelum melakukan perubahan.

Aktivitas:

* membaca `AGENTS.md`;
* membaca dokumentasi project;
* membaca structure repository;
* mengecek stack yang sudah ada;
* memastikan tidak ada implementasi existing yang perlu dipertahankan;
* menentukan file yang perlu dibuat atau diubah.

Output:

```text
implementation plan
```

Belum melakukan refactor besar.

---

## Phase 1 — Database Foundation

Membangun:

```text
CollectionTarget
CollectionRun
Source
Opinion
```

Mencakup:

* migration;
* model;
* relationships;
* unique constraints;
* cast JSON/date jika diperlukan.

Pengujian:

* insert data;
* relationship;
* deduplication constraint.

Belum memanggil API eksternal.

---

## Phase 2 — Google Maps Collection

Mengintegrasikan:

```text
compass/crawler-google-places
```

Flow:

```text
keyword + location
       ↓
Apify
       ↓
businesses
       ↓
reviews
       ↓
normalize
       ↓
database
```

Pengujian awal harus menggunakan collection kecil.

Target:

```text
1 keyword
1 location
2–3 businesses
5–10 reviews/business
```

Jangan langsung menggunakan batas maksimum.

---

## Phase 3 — YouTube Collection

Implement:

```text
search.list
       ↓
video IDs
       ↓
commentThreads.list
       ↓
comments
       ↓
normalize
       ↓
database
```

Pengujian:

```text
1 keyword
3 videos
10 comments/video
```

Pastikan comment ID dan video ID disimpan.

---

## Phase 4 — Collection Status & Retry

Implement:

```text
pending
running
success
failed
```

Tambahkan retry terbatas hanya untuk error yang memang layak dicoba ulang.

Jangan melakukan retry tak terbatas.

Jangan menjalankan Actor baru jika run sebelumnya masih berjalan kecuali memang diperlukan.

---

## Phase 5 — Deduplication

Jalankan collection yang sama minimal dua kali.

Expected:

```text
Run 1 → data bertambah
Run 2 → data lama tidak diduplikasi
```

Pengujian ini merupakan salah satu acceptance test utama.

---

## Phase 6 — Feed

Buat halaman feed yang menampilkan data dari `opinions`.

Minimum:

```text
All
Google Maps
YouTube
```

Sort:

```text
newest first
```

Pastikan feed menggunakan data database, bukan langsung mengambil data dari API eksternal pada setiap page load.

---

## Phase 7 — Indicators

Tambahkan:

```text
total opinions
opinions by source
sentiment distribution
keyword frequency
```

Hanya indikator yang benar-benar dibutuhkan.

---

## Phase 8 — Sentiment

Implementasi sentiment setelah collection stabil.

Pipeline:

```text
Opinion
   ↓
Sentiment Processor
   ↓
positive / neutral / negative
   ↓
database
   ↓
feed / dashboard
```

Sentiment processor harus dapat dijalankan ulang tanpa merusak data opinion.

---

## Phase 9 — End-to-End Validation

Uji skenario:

```text
keyword + location
       ↓
Google Maps
       ↓
YouTube
       ↓
database
       ↓
feed
       ↓
sentiment
       ↓
indicators
```

MVP hanya dianggap selesai setelah satu skenario end-to-end berhasil.

---

# 19. Fitur yang Tidak Termasuk MVP

Coding agent **tidak boleh menambahkan fitur berikut kecuali diminta secara eksplisit**:

```text
Microservices
Python scraping service
Redis wajib
Kafka
Elasticsearch
Vector database
RAG
LLM chatbot
Complex recommendation system
Real-time WebSocket
Real-time streaming
Advanced authentication
Multi-tenant architecture
Subscription/billing
Mobile application
Admin panel kompleks
Advanced notification system
Automatic scraping setiap menit
Large-scale crawling
Complex ML training pipeline
```

Fitur tambahan yang tidak dibutuhkan untuk memenuhi studi kasus dapat ditunda.

---

# 20. Aturan Anti-Overengineering

Coding agent harus mengikuti prinsip berikut:

1. Gunakan komponen dan struktur yang sudah ada sebelum membuat yang baru.
2. Pilih implementasi paling sederhana yang memenuhi requirement.
3. Jangan membuat abstraction hanya untuk kemungkinan kebutuhan masa depan.
4. Jangan melakukan refactor pada kode yang tidak berhubungan dengan MVP.
5. Jangan mengganti framework atau library utama tanpa alasan kuat.
6. Jangan membuat service tambahan apabila service yang ada dapat digunakan.
7. Jangan mengubah database yang sudah ada tanpa memeriksa dependensinya.
8. Jangan menambahkan dependency hanya untuk menyelesaikan masalah kecil yang dapat diselesaikan dengan fitur framework.
9. Jangan menambah dokumentasi baru jika informasi tersebut dapat dimasukkan ke dokumentasi yang sudah ada.
10. Jika requirement ambigu, gunakan scope MVP ini sebagai batasan dan dokumentasikan asumsi.

---

# 21. Aturan Keamanan Credential

Credential eksternal tidak boleh ditulis langsung ke source code.

Minimum environment variables:

```text
APIFY_TOKEN=
YOUTUBE_API_KEY=
```

Credential harus:

* berada di `.env`;
* tidak di-commit;
* tidak ditulis dalam source code;
* tidak ditulis di dokumentasi publik;
* tidak dimasukkan ke sample code dalam bentuk credential asli.

---

# 22. Penanganan Error

Sistem harus membedakan setidaknya:

```text
Validation Error
External API Error
Quota / Limit Error
Empty Result
Processing Error
Database Error
```

Contoh:

```text
Apify gagal
→ collection_run = failed
→ error_message disimpan
→ user melihat status gagal
```

Jangan menganggap:

```text
API berhasil tetapi hasil kosong
```

sebagai error teknis.

Hasil kosong dan API failure merupakan dua kondisi berbeda.

---

# 23. Kriteria Penerimaan MVP

MVP dinyatakan berhasil jika:

### Collection

* [ ] pengguna dapat memasukkan keyword;
* [ ] pengguna dapat memasukkan lokasi;
* [ ] Google Maps collection berhasil dijalankan;
* [ ] Google Maps menghasilkan business data;
* [ ] Google Maps menghasilkan review text;
* [ ] YouTube dapat mencari video berdasarkan keyword;
* [ ] YouTube dapat mengambil komentar;
* [ ] kedua sumber dapat disimpan ke database.

### Data

* [ ] kedua sumber menggunakan format opini yang ter-normalisasi;
* [ ] review memiliki identifier sumber;
* [ ] komentar YouTube memiliki identifier sumber;
* [ ] duplicate opinion tidak dibuat saat collection dijalankan ulang;
* [ ] `published_at` dan `collected_at` dibedakan.

### Collection Management

* [ ] collection memiliki status;
* [ ] failure tercatat;
* [ ] retry tidak dilakukan tanpa batas;
* [ ] run sebelumnya tidak dijalankan ulang secara tidak sengaja.

### Feed

* [ ] opini ditampilkan dalam timeline;
* [ ] opini dapat difilter berdasarkan sumber;
* [ ] opini terbaru tampil lebih dahulu;
* [ ] Google Maps dan YouTube dapat dibedakan dengan jelas.

### Sentiment

* [ ] opini dapat diberi label positive, neutral, atau negative;
* [ ] sentiment dapat ditampilkan di feed;
* [ ] distribusi sentiment dapat dihitung.

### Indicator

* [ ] total opini dapat dihitung;
* [ ] opini per sumber dapat dihitung;
* [ ] distribusi sentiment dapat dihitung;
* [ ] indikator keyword dasar dapat dihitung.

---

# 24. Definition of Done

MVP dianggap selesai apabila:

```text
User
 ↓
masukkan keyword + lokasi
 ↓
Google Maps collection ─────┐
                            │
YouTube collection ─────────┤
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
```

seluruh alur di atas dapat dijalankan tanpa intervensi manual pada database.

Developer tidak perlu melakukan scraping secara manual melalui Apify Console sebagai bagian dari alur normal aplikasi.

Apify Console hanya digunakan untuk verifikasi Actor, debugging, dan pemeriksaan run jika diperlukan.

---

# 25. Prioritas Implementasi

Urutan prioritas adalah:

```text
P0
Database
Collection
Normalization
Deduplication

P1
Collection status
Feed

P2
Sentiment
Indicators

P3
Polishing UI
Additional filters
Additional analytics
```

Jika waktu development terbatas, selesaikan seluruh P0 sebelum mengerjakan P1.

Jangan memindahkan pekerjaan P2 atau P3 ke depan hanya karena terlihat lebih menarik secara visual.

---

# 26. Prinsip Utama untuk Coding Agent

Agent harus selalu mempertahankan prinsip:

> **Data collection yang benar lebih penting daripada dashboard yang kompleks.**

Urutan prioritas:

```text
Data benar
    >
Data tersimpan
    >
Data tidak duplikat
    >
Data dapat ditampilkan
    >
Sentiment bekerja
    >
Visualisasi
    >
Fitur tambahan
```

Jika terdapat konflik antara menambah fitur baru dan menstabilkan collection, prioritaskan stabilitas collection.

Jika sebuah perubahan tidak membantu memenuhi acceptance criteria MVP, perubahan tersebut sebaiknya tidak dilakukan.

---

# 27. Status Dokumen

Dokumen ini mendefinisikan target MVP.

Dokumen teknis berikutnya memiliki tanggung jawab yang berbeda:

```text
docs/DATA_SOURCES.md
→ detail sumber data dan API/Actor

docs/DATA_MODEL.md
→ detail struktur database

docs/DEVELOPMENT.md
→ cara setup dan development

docs/TRACKER.md
→ status pekerjaan dan task
```

`AGENTS.md` berisi aturan umum untuk coding agent dan tidak menggantikan scope yang ditetapkan dalam dokumen ini.

Apabila terdapat konflik:

```text
AGENTS.md
→ aturan perilaku agent

docs/MVP.md
→ scope produk

docs/DATA_SOURCES.md
→ detail teknis sumber data

docs/DATA_MODEL.md
→ detail data model

docs/DEVELOPMENT.md
→ workflow development

docs/TRACKER.md
→ status implementasi
```

Perubahan terhadap keputusan inti dalam dokumen ini harus dilakukan secara eksplisit, bukan secara diam-diam saat coding.
