D-STOKIN - Web Inventaris dan Prediksi Stok
============================================================

Cara menjalankan utama:
1. Pastikan Apache/MySQL XAMPP aktif, atau minimal MySQL aktif jika menjalankan lewat py app.py.
2. Buka terminal pada folder inventaris:
   cd C:\xampp\htdocs\inventaris
3. Install library Python:
   py -m pip install -r requirements.txt
4. Jalankan aplikasi:
   py app.py
5. Buka:
   http://127.0.0.1:8888/login.php

Login demo:
- username: admin
- password: password

Catatan struktur folder baru:
- app/config/koneksi.php          : koneksi database, auto-migration, helper role, helper multi-tenant
- app/includes/header.php         : sidebar dan navigasi
- app/includes/footer.php         : penutup layout
- app/helpers/fungsi_prediksi.php : integrasi PHP ke Python AI Forecast API
- app/helpers/import_transaksi.php : validasi dan penyimpanan impor CSV/Excel berdasarkan SKU
- public/                         : semua halaman yang diakses browser
- public/assets/                  : CSS dan JavaScript frontend
- database/inventaris.sql         : skema database awal
- scripts/                        : launcher tambahan Windows/macOS
- app.py                          : launcher web PHP + AI Forecast API
- requirements.txt                : dependency Python

Akses aplikasi:
- Jika memakai py app.py:
  http://127.0.0.1:8888/login.php
- Jika memakai Apache XAMPP langsung:
  http://localhost/inventaris/public/login.php

Role dan hak akses:
1. Platform Admin / superadmin
   - Mengelola seluruh toko/client.
   - Membuat toko baru.
   - Membuat Owner UMKM dan Staff.
   - Melihat dashboard, data barang, transaksi, laporan, dan prediksi seluruh toko.
   - Tidak dikaitkan ke satu toko tertentu.

2. Owner UMKM / owner
   - Melihat dashboard toko sendiri.
   - Menambah, mengedit, dan menghapus barang toko sendiri.
   - Input barang masuk dan barang keluar toko sendiri.
   - Melihat laporan stok toko sendiri.
   - Melihat prediksi kebutuhan stok toko sendiri.
   - Mengelola staff di toko sendiri.
   - Tidak bisa mengakses data toko lain.
   - Tidak bisa membuat admin platform.

3. Staff / staff
   - Melihat dashboard toko sendiri.
   - Melihat data barang toko sendiri.
   - Input barang masuk dan barang keluar toko sendiri.
   - Tidak bisa melihat laporan.
   - Tidak bisa melihat prediksi AI.
   - Tidak bisa mengelola user/staff lain.
   - Tidak bisa mengakses data toko lain.
   - Tidak bisa menambah/edit/hapus master barang.
   - Dapat mengimpor riwayat barang masuk/keluar menggunakan SKU yang sudah didaftarkan Owner.

Multi-tenant:
- Setiap toko/client punya store_id sendiri.
- Tabel users, barang, barang_masuk, dan barang_keluar memakai store_id.
- Owner dan Staff hanya membaca/menulis data dengan store_id toko mereka sendiri.
- Data antar toko tidak bercampur.

Fitur AI:
- Python AI Forecast API berjalan di:
  http://127.0.0.1:5055/api/health
- Endpoint prediksi:
  http://127.0.0.1:5055/api/arima/forecast
- Prediksi menggunakan model deret waktu jika layanan analisis tersedia.
- Jika statsmodels belum tersedia atau data terlalu pendek, sistem memakai fallback moving average agar aplikasi tetap berjalan.

Database:
- Database default: inventaris
- Driver PHP: mysqli
- File app/config/koneksi.php akan melakukan auto-migration jika kolom/tabel belum tersedia.
- Untuk instalasi bersih, cukup import satu file database/inventaris.sql melalui phpMyAdmin. File tersebut sudah memuat struktur final, SKU, import_hash, akun awal, dan data demonstrasi.

Perubahan revisi ini:
- Mengubah label Pengguna UMKM menjadi Staff.
- Owner sekarang bisa mengelola staff pada toko sendiri.
- Staff tidak lagi melihat menu laporan dan prediksi AI.
- Staff tidak bisa membuka langsung laporan.php, prediksi.php, atau kelola_user.php.
- Staff dibuat read-only untuk master barang; input barang masuk/keluar tetap bisa.
- Struktur project dirapikan ke folder app, public, database, dan scripts.
- app.py sekarang menjalankan PHP server dari folder public agar URL tetap bersih: /login.php, /index.php, dan seterusnya.

AI Assistant provider-agnostic + mesin lokal:
- Menu AI Assistant tampil tepat di bawah Prediksi AI.
- Hanya Platform Admin dan Owner UMKM yang dapat membuka halaman maupun endpoint API.
- Owner hanya mendapatkan konteks store_id miliknya.
- Platform Admin wajib memilih satu toko agar data antar toko tidak tercampur.
- API key hanya dibaca backend dari environment atau file .env di root proyek.
- Konfigurasi memakai variabel general: AI_PROVIDER, AI_API_KEY, AI_BASE_URL, AI_MODEL, dan AI_TOKEN_PARAMETER.
- Provider dapat diganti tanpa mengubah source code selama mendukung OpenAI-compatible Chat Completions.
- Default contoh menggunakan Groq: https://api.groq.com/openai/v1/chat/completions.
- Pertanyaan rutin dijawab oleh D-Stokin Local Engine tanpa API key dan tanpa mengurangi kuota provider.
- Jika provider gagal atau terkena rate limit, sistem dapat menampilkan fallback lokal.
- Jangan menaruh API key di JavaScript, HTML, folder public, atau repository Git.
- Sistem dilengkapi CSRF protection, rate limiting, pembatas panjang input, validasi role, pembatas tenant, serta filter konteks dan keamanan.

Contoh konfigurasi Groq:
1. Duplikasi file .env.example menjadi .env.
2. Isi minimal:
   AI_PROVIDER=groq
   AI_API_KEY=gsk_api_key_anda
   AI_BASE_URL=https://api.groq.com/openai/v1
   AI_MODEL=meta-llama/llama-4-scout-17b-16e-instruct
   AI_TOKEN_PARAMETER=max_completion_tokens
3. Restart aplikasi setelah mengubah .env.
4. Login sebagai admin atau owner, lalu buka menu AI Assistant.

Mode lokal tanpa API:
- Set AI_LOCAL_ONLY=true atau biarkan AI_API_KEY kosong.
- Ringkasan stok, stok rendah, barang habis, barang cepat bergerak, prioritas restock, transaksi, rumus HPP/margin/BEP, dan rekomendasi produk dasar tetap dapat digunakan.

Input gambar AI Assistant:
- Model contoh Groq Llama 4 Scout menerima teks dan gambar.
- Aktifkan AI_VISION_ENABLED=true pada .env.
- Format yang diterima: JPG, PNG, dan WebP.
- Batas aplikasi default: 2 MB dan 20 megapiksel.
- Foto besar dikompres otomatis oleh browser sebelum dikirim.
- Backend memvalidasi MIME type, ukuran, resolusi, CSRF, role, dan tenant.
- Gambar tidak disimpan permanen oleh aplikasi.
- Analisis gambar selalu memakai provider eksternal, bukan mesin lokal.
- Hasil OCR, jumlah, harga, dan identifikasi barang harus diverifikasi pengguna.



============================================================
IMPORT RIWAYAT STOK BERDASARKAN SKU
============================================================

Alur penggunaan:
1. Owner mendaftarkan master barang melalui menu Data Barang:
   - SKU (wajib dan unik dalam satu toko)
   - Nama barang
   - Kategori
   Stok master baru selalu dimulai dari 0.
2. Owner atau Staff mengunduh template CSV/Excel pada menu Data Barang.
3. Isi riwayat Barang Masuk dan/atau Barang Keluar.
4. Unggah file melalui satu form "Upload Riwayat Barang Masuk & Keluar".
5. Sistem memvalidasi seluruh file sebelum menyimpan transaksi.
6. Setelah transaksi keluar berhasil masuk, data dapat langsung dipakai pada halaman Prediksi AI.

Susunan template:
- Baris kelompok: BARANG MASUK (kolom A-C) dan BARANG KELUAR (kolom D-F)
- Header: SKU, Jumlah, Tanggal, SKU, Jumlah, Tanggal
- Tanggal menerima d-m-yyyy, dd-mm-yyyy, d/m/yyyy, atau dd/mm/yyyy, contoh 5/1/2026 dan 05/01/2026.
- Jumlah wajib bilangan bulat lebih dari 0 tanpa titik, koma, spasi, atau huruf.
- SKU harus sudah terdaftar pada toko yang sedang digunakan.
- Bagian Barang Masuk atau Barang Keluar boleh dikosongkan seluruhnya pada satu baris.
- Data barang yang sama boleh dicatat pada tanggal berbeda.
- Banyak barang berbeda boleh dicatat pada tanggal yang sama.

Perlindungan impor:
- Bila SKU tidak ditemukan, sistem menampilkan pesan agar pengguna mendaftarkan barang atau memeriksa kembali SKU.
- Bila ada satu kesalahan format, seluruh impor dibatalkan; tidak ada stok yang berubah sebagian.
- Transaksi hasil impor diberi hash unik agar file yang sama tidak menggandakan stok.
- Perubahan stok disimpan dalam transaksi database dan dijalankan atomik menggunakan database transaction.
- Barang keluar yang menyebabkan stok menjadi negatif akan ditolak.
- Ukuran file maksimal 5 MB.

Perubahan database:
- Tabel barang memiliki kolom sku dan unique index (store_id, sku).
- Tabel barang_masuk dan barang_keluar memiliki kolom import_hash.
- Auto-migration dijalankan dari app/config/koneksi.php.
- Seluruh struktur database final sudah digabungkan dalam satu file database/inventaris.sql; tidak ada file migrasi terpisah.

Prediksi data historis:
- Prediksi tidak lagi bergantung hanya pada 30 hari sebelum tanggal komputer.
- Sistem mengambil maksimal 180 hari yang berakhir pada tanggal transaksi terakhir setiap barang.
- Dengan demikian, riwayat lama dari CSV tetap dapat langsung digunakan untuk prediksi.
