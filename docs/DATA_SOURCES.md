# Data Sources

## 1. Tujuan Dokumen

Dokumen ini mendefinisikan seluruh sumber data eksternal yang digunakan oleh MVP **Pemantau Sentimen Inovasi UMKM**.

Dokumen ini menjadi acuan teknis untuk:

* Google Maps collection;
* YouTube collection;
* input API;
* output API;
* field yang digunakan aplikasi;
* batas jumlah data;
* quota dan biaya;
* error handling;
* normalisasi awal;
* aturan penggunaan data;
* integrasi dengan Laravel.

Coding agent **tidak boleh mengarang nama field, parameter API, Actor ID, atau struktur output**. Jika implementasi berbeda dengan dokumen resmi sumber data, agent harus memeriksa dokumentasi sumber terlebih dahulu sebelum mengubah implementasi.

---

# 2. Sumber Data MVP

MVP menggunakan dua sumber utama:

```text
1. Google Maps
   Provider: Apify
   Actor: compass/crawler-google-places

2. YouTube
   Provider: YouTube Data API v3
```

Tidak ada sumber lain dalam MVP.

Jangan menambahkan:

* Instagram;
* TikTok;
* Facebook;
* Reddit;
* Google Places API;
* scraper tambahan;

kecuali scope MVP diubah secara eksplisit.

---

# 3. Google Maps

## 3.1 Actor

Actor yang digunakan:

```text
compass/crawler-google-places
```

Nama:

```text
Google Maps Scraper
```

Developer:

```text
Compass
```

Actor ini dapat digunakan melalui Apify API dan menyediakan data Google Maps termasuk data bisnis serta review. Output review dapat berisi teks review, tanggal publikasi, rating bintang, review ID, review URL, dan respons pemilik.

Halaman resmi Actor dan schema harus dianggap sebagai referensi utama apabila terdapat perubahan pada input/output.

---

# 4. Tujuan Penggunaan Google Maps Actor

Dalam MVP, Actor digunakan untuk satu pipeline:

```text
keyword + location
        ↓
Google Maps search
        ↓
businesses
        ↓
reviews
        ↓
normalization
        ↓
database
```

Actor ini **dipilih sebagai satu-satunya Actor Google Maps**.

Tidak perlu menggunakan:

```text
compass/google-maps-reviews-scraper
```

untuk MVP kecuali kemudian ditemukan bahwa kebutuhan teknis tertentu tidak dapat dipenuhi oleh `crawler-google-places`.

`crawler-google-places` sendiri sudah mendukung ekstraksi review. Dokumentasi resminya menyebut review text, published date, stars, review ID, review URL, dan owner response sebagai bagian dari data yang dapat diperoleh.

---

# 5. Google Maps Input Minimum

Input minimum yang harus disediakan aplikasi:

```text
keyword
location
```

Konfigurasi Actor yang relevan untuk MVP:

```text
searchStringsArray
location
maxCrawledPlacesPerSearch
maxReviews
reviewsSort
reviewsOrigin
```

Beberapa opsi tambahan tersedia di Actor, tetapi hanya digunakan apabila memang diperlukan.

---

# 6. Google Maps Keyword

Contoh:

```text
kopi
```

atau:

```text
kedai kopi
```

Keyword digunakan sebagai search term di Google Maps.

Contoh konseptual:

```json
{
    "searchStringsArray": [
        "kedai kopi"
    ]
}
```

Format JSON aktual harus mengikuti schema Actor pada saat implementasi.

Jangan menulis request HTTP secara manual berdasarkan asumsi. Gunakan input schema Actor yang resmi.

---

# 7. Google Maps Location

Contoh:

```text
Semarang, Indonesia
```

Lokasi digunakan untuk membatasi area pencarian Google Maps.

Contoh konsep:

```json
{
    "location": "Semarang, Indonesia"
}
```

Nilai aktual harus mengikuti input schema Actor yang sedang tersedia.

---

# 8. Batas Jumlah Bisnis

Gunakan:

```text
maxCrawledPlacesPerSearch
```

untuk membatasi jumlah bisnis yang diproses dari setiap search term.

Default MVP:

```text
3–5 bisnis per keyword + location
```

Contoh:

```text
keyword = kedai kopi
location = Semarang
maxCrawledPlacesPerSearch = 5
```

Jangan menggunakan jumlah sangat besar selama tahap development.

Tujuan batas ini:

* menghemat biaya;
* mempercepat testing;
* memudahkan debugging;
* mengurangi volume data yang tidak diperlukan.

---

# 9. Google Maps Review Collection

Actor menyediakan opsi:

```text
maxReviews
```

untuk membatasi jumlah review yang dikumpulkan per tempat.

Default MVP:

```text
10–20 review per bisnis
```

Contoh:

```text
5 bisnis × 10 review
≈ maksimal 50 review
```

Jumlah aktual dapat lebih rendah apabila bisnis memiliki review yang lebih sedikit atau filter diterapkan.

---

# 10. Urutan Review

Gunakan:

```text
reviewsSort = newest
```

untuk MVP.

Alasan:

MVP berfokus pada pemantauan opini yang relatif baru dan feed sebaiknya menampilkan opini terbaru.

Actor juga mendukung opsi lain seperti:

```text
newest
mostRelevant
highestRanking
lowestRanking
```

Pilihan default MVP tetap:

```text
newest
```

---

# 11. Filter Tanggal Google Maps

Actor menyediakan:

```text
reviewsStartDate
```

untuk mengambil review sejak tanggal tertentu.

Fitur ini **tidak wajib pada tahap awal MVP**.

Jangan menambah filter waktu ke UI apabila belum diperlukan.

Jika nanti digunakan:

```text
reviewsStartDate
```

harus dipasangkan dengan sorting `newest`, sesuai dokumentasi Actor.

---

# 12. Filter Review Berdasarkan Keyword

Actor mendukung:

```text
reviewsFilterString
```

yang dapat membatasi review berdasarkan keyword tertentu.

Fitur ini **tidak digunakan pada baseline MVP**.

Alasan:

Keyword utama digunakan untuk menemukan bisnis, sedangkan seluruh review dari bisnis yang ditemukan merupakan kandidat opini.

Filtering opini dilakukan setelah data berhasil dikumpulkan apabila memang dibutuhkan.

---

# 13. Review Origin

Actor menyediakan:

```text
reviewsOrigin
```

yang dapat digunakan untuk memilih sumber review.

Untuk MVP:

```text
reviewsOrigin = google
```

Tujuannya agar data yang masuk benar-benar berasal dari Google.

Actor juga dapat menangani sumber lain dalam output tertentu, tetapi sumber non-Google tidak diperlukan dalam studi kasus ini.

---

# 14. Data Pribadi Reviewer

Actor memiliki opsi:

```text
scrapeReviewsPersonalData
```

yang dapat mengambil data seperti:

* reviewer ID;
* reviewer name;
* reviewer URL;
* reviewer photo URL.

Namun data personal reviewer tidak menjadi kebutuhan inti MVP.

Baseline MVP:

```text
scrapeReviewsPersonalData = false
```

Jika nama reviewer diperlukan untuk UI, hanya aktifkan field yang memang diperlukan dan pastikan penggunaannya memiliki alasan yang jelas.

Review ID tetap tersedia dan merupakan identifier yang dibutuhkan untuk deduplikasi. Dokumentasi Actor menjelaskan bahwa `reviewId` tetap tersedia meskipun pengambilan personal data reviewer dinonaktifkan.

---

# 15. Google Maps Output yang Digunakan

Actor dapat menghasilkan banyak field.

MVP hanya memerlukan subset berikut.

## Business

```text
placeId
title / business name
categoryName
address
url
totalScore
reviewsCount
```

Nama field harus disesuaikan dengan output schema Actor yang aktual ketika integrasi dibuat.

---

## Review

Field minimum:

```text
reviewId
text
publishedAtDate
stars
reviewUrl
responseFromOwnerText
responseFromOwnerDate
```

Jika dibutuhkan:

```text
name
reviewerId
reviewerUrl
likesCount
reviewImageUrls
reviewContext
reviewDetailedRating
```

Output schema resmi Actor mendokumentasikan `text`, `publishedAtDate`, `reviewId`, `reviewUrl`, `stars`, owner response, reviewer information, serta beberapa field tambahan review.

---

# 16. Google Maps Field Mapping

Gunakan mapping berikut ke model internal.

```text
Google Maps
    ↓
Opinion

reviewId
    → external_id

placeId
    → source_parent_id

text
    → content

name
    → author_name

stars
    → rating

publishedAtDate
    → published_at

reviewUrl
    → source_url

collected time
    → collected_at
```

Untuk feed, `text` adalah field opini utama.

`stars` digunakan sebagai rating.

`reviewDetailedRating` tidak wajib disimpan pada baseline MVP.

---

# 17. Google Maps Raw Metadata

Field yang tidak masuk kolom utama boleh disimpan dalam:

```text
metadata
```

dengan tipe JSON.

Contoh:

```json
{
    "reviewerId": "...",
    "likesCount": 3,
    "reviewContext": {},
    "reviewDetailedRating": {
        "Food": 5,
        "Service": 4
    }
}
```

Jangan menyimpan semua output Actor ke kolom terpisah.

Jangan membuat migration baru untuk setiap field Actor.

---

# 18. Google Maps Pricing Constraint

Actor `compass/crawler-google-places` saat ini menampilkan harga mulai sekitar:

```text
US$1.50 / 1,000 scraped places
```

Namun beberapa fitur detail memiliki konsekuensi pemrosesan/biaya tambahan. Misalnya `scrapePlaceDetailPage` membuka detail setiap tempat dan diperlukan untuk fitur tertentu.

Karena itu:

* jangan mengaktifkan detail page tanpa kebutuhan;
* jangan mengambil ribuan tempat;
* jangan mengaktifkan enrichment;
* batasi `maxCrawledPlacesPerSearch`;
* batasi `maxReviews`.

Harga Actor harus dianggap sebagai informasi yang dapat berubah.

Sebelum deployment atau demo, verifikasi kembali tab Pricing di Apify Console.

---

# 19. Google Maps Collection Default

Konfigurasi baseline:

```text
searchStringsArray
→ 1 keyword

location
→ 1 location

maxCrawledPlacesPerSearch
→ 5

maxReviews
→ 10

reviewsSort
→ newest

reviewsOrigin
→ google
```

Nilai tersebut adalah baseline development, bukan nilai permanen.

Tujuannya adalah menjaga collection kecil saat testing.

---

# 20. Google Maps Empty Result

Jika tidak ada bisnis ditemukan:

```text
collection status = success
business count = 0
opinion count = 0
```

Jangan mengubah kondisi tersebut menjadi `failed`.

`failed` digunakan ketika proses teknis mengalami kegagalan.

---

# 21. Google Maps API Failure

Jika Actor gagal dijalankan atau dataset gagal diambil:

```text
collection status = failed
```

Simpan:

```text
error_message
```

dan, jika tersedia:

```text
apify_run_id
```

Jangan membuat Actor run baru secara otomatis tanpa batas.

Retry maksimum baseline:

```text
2 attempts
```

Retry hanya untuk kegagalan sementara.

---

# 22. YouTube Data API

YouTube menggunakan:

```text
YouTube Data API v3
```

Tidak menggunakan Apify.

Dua endpoint utama:

```text
search.list
commentThreads.list
```

`search.list` digunakan untuk menemukan video berdasarkan query.

`commentThreads.list` digunakan untuk mengambil komentar dari video.

---

# 23. YouTube Search

Input utama:

```text
keyword
location
```

Karena lokasi pada aplikasi bukan otomatis berarti geographic filter YouTube, baseline MVP menggunakan kombinasi keyword dan lokasi sebagai query.

Contoh:

```text
keyword = kopi
location = Semarang
```

menjadi:

```text
q = "kopi Semarang"
```

Pendekatan ini dipilih agar MVP tidak membutuhkan proses geocoding tambahan.

YouTube API juga mempunyai parameter geografis `location` dan `locationRadius`, tetapi penggunaan parameter tersebut memerlukan kombinasi parameter yang sesuai dan hanya berlaku pada pencarian `video`. Fitur tersebut tidak digunakan pada baseline MVP.

---

# 24. YouTube Search Input

Konfigurasi baseline:

```text
part = snippet
type = video
q = "{keyword} {location}"
maxResults = 5
```

`maxResults` mendukung nilai sampai 50 dan default API adalah 5.

MVP menggunakan:

```text
maxResults = 3–5
```

Jangan mengambil 50 video secara default.

---

# 25. YouTube Video Data

Dari hasil `search.list`, simpan minimum:

```text
video_id
title
channel_title
published_at
```

URL dapat dibentuk:

```text
https://www.youtube.com/watch?v={video_id}
```

Jangan melakukan request tambahan hanya untuk mendapatkan field yang tidak digunakan.

---

# 26. YouTube Comments

Gunakan:

```text
commentThreads.list
```

Minimum parameter:

```text
part = snippet
videoId = {video_id}
maxResults = 20
```

Parameter pagination:

```text
pageToken
```

dapat digunakan untuk mengambil halaman berikutnya.

MVP tidak melakukan pagination tanpa batas.

Baseline:

```text
10–20 komentar per video
```

atau jumlah kecil yang cukup untuk demo.

`commentThreads.list` memiliki quota cost 1 unit per request.

---

# 27. YouTube Comment Data

Data minimum:

```text
comment_id
video_id
author_name
text
published_at
like_count
```

Mapping:

```text
comment_id
    → external_id

video_id
    → source_parent_id

author_name
    → author_name

text
    → content

published_at
    → published_at

like_count
    → metadata.likes_count
```

Rating:

```text
NULL
```

YouTube comment tidak memiliki rating bintang seperti Google Maps.

---

# 28. YouTube Replies

Comment thread dapat memiliki replies.

Replies **tidak wajib** untuk MVP.

Baseline:

```text
ambil top-level comments
```

Jangan membuat logic tambahan untuk mengambil semua reply kecuali diperlukan setelah collection inti berhasil.

Tujuan MVP adalah mengumpulkan opini, bukan membangun seluruh struktur percakapan YouTube.

---

# 29. YouTube Comments Disabled

Beberapa video dapat tidak memiliki komentar yang dapat diambil.

Kondisi tersebut bukan technical failure.

Contoh:

```text
video ditemukan
commentThreads.list
→ komentar tidak tersedia
```

Sistem mencatat:

```text
comment count = 0
```

dan melanjutkan video berikutnya.

Jangan membuat seluruh collection menjadi gagal hanya karena satu video tidak memiliki komentar.

---

# 30. YouTube Quota

YouTube Data API menggunakan sistem quota.

Dokumentasi Google saat ini menyebut default allocation sebesar 10.000 unit per hari untuk API secara keseluruhan, dengan `search.list` memiliki bucket dan aturan usage tersendiri; setiap request API minimal mengenakan satu unit quota.

Karena aturan quota dapat berubah, nilai quota tidak boleh di-hardcode sebagai asumsi produk.

Yang harus dilakukan aplikasi:

* membatasi jumlah search;
* membatasi jumlah video;
* membatasi jumlah halaman komentar;
* menyimpan hasil yang telah diperoleh;
* menghindari request duplikat;
* menangani quota error dengan jelas.

---

# 31. Estimasi Request YouTube

Contoh konfigurasi:

```text
1 search
5 videos
1 comment request per video
```

membutuhkan sekitar:

```text
1 search request
+
5 comment requests
=
6 requests
```

Jika setiap video membutuhkan 3 halaman komentar:

```text
1 search
+
15 comment requests
=
16 requests
```

Pagination harus dikendalikan agar tidak menghabiskan quota tanpa batas.

Perhitungan ini hanya menggambarkan jumlah request, bukan keseluruhan penggunaan quota apabila parameter atau endpoint lain digunakan.

---

# 32. YouTube API Error

Error minimum yang harus dibedakan:

```text
invalid API key
quota exceeded
video not found
comments disabled
network error
unexpected API response
```

`quota exceeded` tidak boleh otomatis di-retry berkali-kali karena retry justru dapat menambah request yang gagal.

---

# 33. YouTube Empty Result

Jika pencarian tidak menemukan video:

```text
collection status = success
video count = 0
comment count = 0
```

Bukan `failed`.

Jika API berhasil tetapi hasil kosong, proses teknis tetap dianggap berhasil.

---

# 34. Data Source Identification

Setiap opini harus memiliki:

```text
source
```

Nilai yang diizinkan:

```text
google_maps
youtube
```

Jangan menggunakan variasi:

```text
google
gmap
youtube_comment
maps_review
yt
```

untuk field source utama.

Gunakan dua nilai konsisten tersebut di seluruh backend dan frontend.

---

# 35. External Identifier

Setiap opini harus menyimpan:

```text
external_id
```

Aturan:

Google Maps:

```text
external_id = reviewId
```

YouTube:

```text
external_id = comment_id
```

External ID digunakan sebagai dasar deduplication.

Jangan menggunakan:

```text
content
author_name
published_at
```

sebagai unique identifier utama.

---

# 36. Source Parent Identifier

Setiap opini juga menyimpan:

```text
source_parent_id
```

Nilainya:

Google Maps:

```text
placeId
```

YouTube:

```text
video_id
```

Tujuannya agar sistem mengetahui opini tersebut berasal dari entitas apa.

---

# 37. Published Time vs Collection Time

Kedua waktu harus dibedakan.

```text
published_at
```

berarti kapan opini dipublikasikan di platform.

```text
collected_at
```

berarti kapan aplikasi memperoleh data tersebut.

Contoh:

```text
Review published:
2026-09-20

Collected:
2026-10-01
```

Jangan menyamakan kedua timestamp tersebut.

---

# 38. Language

Untuk MVP, aplikasi tidak perlu menerjemahkan data secara otomatis.

Google Maps dapat menyediakan:

```text
text
textTranslated
originalLanguage
translatedLanguage
```

tetapi baseline menggunakan:

```text
text
```

sebagai isi opini utama.

Jika Actor memberikan `textTranslated`, jangan menggantikan teks asli secara diam-diam.

Simpan hasil terjemahan hanya jika memang diperlukan.

---

# 39. Raw Data

Raw response dari external source tidak wajib disimpan seluruhnya.

Baseline:

```text
metadata JSON
```

hanya digunakan untuk field tambahan yang relevan.

Tujuan:

* debugging;
* audit sederhana;
* menyimpan informasi tambahan tanpa migration baru.

Jangan membuat database menjadi dump penuh response API.

---

# 40. Aturan Integrasi

External API tidak boleh dipanggil langsung dari Blade/View.

Jangan:

```text
View
  ↓
Apify
```

atau:

```text
View
  ↓
YouTube API
```

Gunakan:

```text
Controller / Job
        ↓
Service
        ↓
External API
        ↓
Normalizer
        ↓
Database
```

---

# 41. Apify Integration

Gunakan satu service:

```text
ApifyService
```

Tanggung jawab minimal:

```text
start actor run
check run status
retrieve dataset
handle API error
```

Logic khusus Google Maps tetap berada pada service atau job Google Maps, bukan disebarkan ke controller.

Contoh arsitektur:

```text
CollectionController
        ↓
CollectGoogleMaps Job
        ↓
GoogleMapsService
        ↓
ApifyService
        ↓
Apify API
```

---

# 42. YouTube Integration

Gunakan:

```text
YouTubeService
```

Tanggung jawab:

```text
search videos
retrieve comments
handle pagination
handle API errors
```

Jangan menempatkan logic YouTube langsung di controller.

Arsitektur:

```text
CollectionController
        ↓
CollectYouTube Job
        ↓
YouTubeService
        ↓
YouTube Data API
```

---

# 43. Collection Jobs

Pengambilan data eksternal sebaiknya diproses melalui Laravel Job agar HTTP request utama tidak menunggu proses scraping yang panjang.

Google Maps:

```text
CollectGoogleMaps
```

YouTube:

```text
CollectYouTube
```

Job harus dapat:

* mencatat status;
* menjalankan service;
* melakukan normalisasi;
* menyimpan data;
* menangani error;
* mencatat hasil akhir.

---

# 44. Normalization Rule

Semua external response harus melalui normalizer sebelum masuk ke database.

Google Maps:

```text
Google Review
      ↓
GoogleMapsReviewNormalizer
      ↓
Opinion attributes
```

YouTube:

```text
YouTube Comment
      ↓
YouTubeCommentNormalizer
      ↓
Opinion attributes
```

Jangan langsung memasukkan external response ke model database.

---

# 45. Minimum Opinion Contract

Semua normalizer harus menghasilkan struktur konseptual:

```text
source
external_id
source_parent_id
author_name
content
rating
published_at
collected_at
metadata
```

Contoh Google Maps:

```json
{
    "source": "google_maps",
    "external_id": "review-id",
    "source_parent_id": "place-id",
    "author_name": "User",
    "content": "Kopinya enak",
    "rating": 5,
    "published_at": "2026-09-20T10:00:00Z"
}
```

Contoh YouTube:

```json
{
    "source": "youtube",
    "external_id": "comment-id",
    "source_parent_id": "video-id",
    "author_name": "User",
    "content": "Produknya bagus",
    "rating": null,
    "published_at": "2026-09-20T10:00:00Z"
}
```

---

# 46. Data Validation

Sebelum menyimpan opini:

Wajib:

```text
source
external_id
content
```

`content` kosong dapat dilewati apabila sumber benar-benar tidak menyediakan teks.

`rating` bersifat nullable.

`published_at` bersifat nullable jika tanggal tidak tersedia.

Data yang invalid tidak boleh membuat seluruh collection gagal kecuali error tersebut menunjukkan kerusakan pada keseluruhan response.

---

# 47. Data Quality

Collection dianggap berhasil secara teknis apabila:

```text
API berhasil
AND
response berhasil diproses
```

Tidak harus selalu menghasilkan opini.

Contoh:

```text
API success
0 reviews
```

adalah:

```text
successful empty collection
```

bukan:

```text
failed collection
```

---

# 48. Compliance dan Personal Data

Data publik tetap harus diperlakukan sebagai data eksternal yang memiliki aturan penggunaan.

Untuk MVP:

* ambil hanya data yang diperlukan;
* jangan mengaktifkan reviewer personal data jika tidak diperlukan;
* jangan menyimpan informasi personal yang tidak digunakan;
* jangan melakukan enrichment reviewer;
* patuhi ketentuan layanan sumber dan Actor.

Apify sendiri memberikan peringatan pada input schema mengenai pengambilan personal data reviewer dan kewajiban mempertimbangkan dasar penggunaan data tersebut.

---

# 49. Testing Data Source

Sebelum implementasi penuh, setiap sumber harus melalui smoke test.

## Google Maps

Test:

```text
1 keyword
1 location
2–3 businesses
5–10 reviews/business
```

Validasi:

* business ditemukan;
* review ditemukan;
* `reviewId` tersedia;
* review text tersedia;
* rating tersedia;
* tanggal tersedia;
* output dapat diparsing.

---

## YouTube

Test:

```text
1 keyword
3 videos
10 comments/video
```

Validasi:

* video ditemukan;
* video ID tersedia;
* komentar tersedia;
* comment ID tersedia;
* content tersedia;
* tanggal tersedia.

---

# 50. Definition of Done — Data Sources

Dokumen sumber data dianggap telah terimplementasi apabila:

```text
Google Maps
✓ Actor dapat dijalankan melalui API
✓ keyword + location dapat dikirim
✓ business results dapat diterima
✓ review text dapat diterima
✓ review ID dapat diterima
✓ rating dapat diterima
✓ published date dapat diterima

YouTube
✓ search.list dapat digunakan
✓ video ID dapat diperoleh
✓ commentThreads.list dapat digunakan
✓ comment ID dapat diperoleh
✓ comment text dapat diperoleh
✓ pagination terbatas
✓ quota error ditangani

Integration
✓ external response dinormalisasi
✓ external ID disimpan
✓ duplicate dapat dicegah
✓ credential tidak hardcoded
✓ external API tidak dipanggil dari View
```

---

# 51. Aturan untuk Coding Agent

Saat mengerjakan integration data source:

1. Jangan mengarang nama parameter.
2. Jangan mengarang output field.
3. Jangan menggunakan Actor lain tanpa perubahan scope.
4. Jangan menambahkan scraper Python.
5. Jangan menambahkan Google Places API.
6. Jangan melakukan scraping dari browser Laravel secara langsung.
7. Jangan mengambil seluruh data yang tersedia jika hanya sebagian yang dibutuhkan.
8. Jangan melakukan retry terhadap quota exhaustion secara agresif.
9. Jangan menyimpan personal data reviewer yang tidak dibutuhkan.
10. Jangan mengubah normalized opinion contract tanpa memperbarui `DATA_MODEL.md`.
11. Jika schema Actor berubah, periksa dokumentasi Actor terlebih dahulu.
12. Jika API tidak menyediakan field tertentu, simpan `null`; jangan membuat data sintetis.
13. Jika terdapat hasil kosong, jangan menganggapnya sebagai technical failure.
14. Jangan membuat fallback scraper tanpa requirement eksplisit.

---

# 52. Sumber Referensi Teknis

Referensi utama yang harus diperiksa ulang saat implementasi:

Google Maps:

* Apify `compass/crawler-google-places`
* Apify input schema `compass/crawler-google-places`
* Apify output schema yang tersedia dari Actor

YouTube:

* YouTube Data API v3 `search.list`
* YouTube Data API v3 `commentThreads.list`
* YouTube Data API quota documentation

Dokumentasi eksternal dapat berubah. Karena itu, source of truth untuk detail parameter adalah dokumentasi resmi yang berlaku ketika implementasi dilakukan.

---

# 53. Kesimpulan

MVP menggunakan dua sumber:

```text
Google Maps
    ↓
Apify
    ↓
compass/crawler-google-places

YouTube
    ↓
YouTube Data API v3
    ↓
search.list
    ↓
commentThreads.list
```

Keduanya menghasilkan:

```text
Business / Video
       ↓
Review / Comment
       ↓
Normalization
       ↓
Opinion
       ↓
Database
```

Prioritas utama bukan mengambil sebanyak mungkin data.

Prioritasnya adalah:

```text
data relevan
    >
data benar
    >
data tidak duplikat
    >
biaya terkendali
    >
collection dapat diulang
```

Implementasi harus dimulai dari smoke test kecil sebelum collection diperbesar.
