# 🌿 BaleBibit - Arsitektur Modular & Component-Based Web Application

Aplikasi web e-commerce landing page modern untuk penjualan bibit pepaya California unggul (**BaleBibit**), dibangun dengan standar **Best Practice Clean Architecture**, modular komponen yang mudah di-maintenance, backend **PHP 8+**, database **MySQL/MariaDB**, serta frontend responsive **HTML5, CSS3, Bootstrap 5, dan Modern JavaScript**.

---

## 📑 Daftar Isi
1. [Hasil Analisis Projek](#-hasil-analisis-projek)
2. [Struktur Folder Best Practice](#-struktur-folder-best-practice)
3. [Daftar Komponen & Fungsinya](#-daftar-komponen--fungsinya)
4. [Backend API & Database MySQL](#-backend-api--database-mysql)
5. [Panduan Menjalankan Projek](#-panduan-menjalankan-projek)
6. [Fitur Unggulan](#-fitur-unggulan)

---

## 🔍 Hasil Analisis Projek

### Sebelum Refactoring (Kondisi Awal)
* **Monolitik Statis:** Seluruh konten (670+ baris) berada dalam satu file `index.html`.
* **CSS & JS Bertumpuk:** `style.css` (1.700+ baris) dan `script.js` (600 baris) bercampur di root folder bersama seluruh file aset gambar.
* **Tidak Ada Backend Server & Database:** Data pesanan dan ulasan hanya disimpan di `localStorage` peramban (browser) masing-masing user. Jika user berganti perangkat atau menghapus cache, riwayat hilang dan pengelola toko tidak memiliki rekaman data di server.
* **Sulit Di-maintenance:** Perubahan pada navbar, produk, atau footer harus mengedit kode HTML panjang yang rawan merusak struktur tampilan.

### Sesudah Refactoring (Arsitektur Baru)
* **Component-Based Architecture:** Halaman utama dipecah menjadi komponen-komponen mandiri di folder `components/` (`navbar.php`, `hero.php`, `products.php`, `order-form.php`, dll).
* **Organized Assets:** CSS, JS, dan Gambar dipindahkan ke `assets/css/`, `assets/js/`, dan `assets/images/` secara terstruktur.
* **Backend Ready (PHP & MySQL):**
  * Koneksi database terpusat dengan PDO (`config/database.php`) yang aman dari ancaman SQL Injection.
  * Endpoint REST API mandiri di `api/` (`order.php`, `review.php`, `history.php`).
  * Skema database terstruktur (`database/schema.sql`) untuk tabel `products`, `orders`, dan `reviews`.
  * **Graceful Degradation / Fallback:** Jika database MySQL sedang offline atau belum diimpor, aplikasi tetap berjalan lancar menggunakan fallback dataset tanpa menimbulkan *fatal error* / layar putih.

---

## 📂 Struktur Folder Best Practice

```
d:\RPL\
│
├── admin/                         # Modul Dashboard Pengelola (Admin Panel)
│   ├── auth_check.php             # Middleware proteksi sesi login admin
│   ├── index.php                  # Ringkasan statistik, omset & peringatan stok
│   ├── inventory.php              # Manajemen Stok Otomatis, Tambah/Edit Stok & Riwayat Log
│   ├── login.php                  # Halaman otentikasi admin
│   ├── logout.php                 # Hapus sesi login
│   ├── orders.php                 # Manajemen pesanan, ubah status & kontak WA
│   ├── products.php               # CRUD lengkap paket bibit & upload gambar
│   ├── reviews.php                # Moderasi ulasan & persetujuan tayang
│   └── components/                # Komponen modular admin (header, sidebar, navbar, footer)
│
├── api/                           # Endpoint Backend API (JSON Response)
│   ├── order.php                  # API pencatatan pesanan & pemotongan stok otomatis (concurrency safe)
│   ├── review.php                 # API ulasan & upload foto panen pelanggan
│   └── stock.php                  # API pemeriksaan status stok real-time (live stock)
│
├── assets/                        # Seluruh aset statis aplikasi
│   ├── css/
│   │   └── style.css              # Custom styling & themes BaleBibit
│   ├── js/
│   │   └── script.js              # Interaktivitas, async fetch API & kalkulasi
│   └── images/
│       ├── LOGO BIBIT NEW.png
│       ├── hero-bg-updated.jpg
│       ├── kualitas-terjamin.jpg
│       ├── qris.jpg
│       ├── panen-1.jpg .. panen-4.jpg
│       └── uploads/               # Direktori upload foto ulasan pelanggan
│
├── components/                    # Komponen modular reusable (View Components)
│   ├── header.php                 # Meta tags, CDN Bootstrap 5, FontAwesome, Fonts
│   ├── navbar.php                 # Navigation bar & action buttons
│   ├── hero.php                   # Hero section banner & CTA
│   ├── products.php               # Katalog produk (dinamis dari MySQL + status stok)
│   ├── details.php                # Spesifikasi bibit pepaya unggul
│   ├── pricing.php                # Tabel harga & informasi promo
│   ├── benefits.php               # Manfaat tanaman & buah pepaya
│   ├── procedure.php              # Panduan tahapan tanam & jadwal pupuk
│   ├── testimonials.php           # Bagian ulasan pelanggan & galeri panen
│   ├── order-form.php             # Form order interaktif (Transfer Bank, QRIS, COD)
│   ├── payment-modal.php          # Modal pembayaran terpadu (Bank, QRIS, COD & Upload Bukti)
│   ├── stock-modal.php            # Modal konfirmasi / notifikasi stok habis/kurang
│   ├── reviews-modal.php          # Modal baca & kirim ulasan + rating bintang
│   ├── lightbox.php               # Modal lightbox pratinjau foto
│   └── footer.php                 # Footer, kontak, Google Maps, script loaders
│
├── config/
│   └── database.php               # Konfigurasi koneksi MySQL PDO aman & terpusat
│
├── database/
│   └── schema.sql                 # DDL skrip database, tabel, dan seed data awal
│
├── services/
│   └── WhatsAppService.php        # Integrasi Gateway WhatsApp (Fonnte, Wablas, Meta)
│
├── storage/
│   └── bukti_pembayaran/          # Direktori penyimpanan bukti transfer & QRIS
│
├── index.php                      # Entry point utama aplikasi yang memanggil komponen
└── README.md                      # Dokumentasi teknis proyek
```

---

## 🧩 Daftar Komponen & Fungsinya

| Komponen | Path File | Deskripsi & Tanggung Jawab |
|---|---|---|
| **Header** | `components/header.php` | Tag `<head>`, meta responsive, Bootstrap 5, Font Awesome, dan Outfit Google Font. |
| **Navbar** | `components/navbar.php` | Navigasi menu responsif, logo toko, tombol WhatsApp & Facebook, dan drawer menu mobile. |
| **Hero** | `components/hero.php` | Banner utama penawaran produk dengan tombol CTA order langsung. |
| **Products** | `components/products.php` | Menampilkan varian bibit. Mengambil otomatis dari tabel `products` di database atau fallback array. |
| **Details** | `components/details.php` | Informasi keunggulan bibit (bebas penyakit, varietas teruji, usia ideal). |
| **Pricing** | `components/pricing.php` | Tabel paket 100 pohon, diskon, dan promo ongkir gratis wilayah Dames Damai. |
| **Benefits** | `components/benefits.php` | Edukasi manfaat buah, daun, biji, dan getah pepaya. |
| **Procedure** | `components/procedure.php` | 4 fase penanaman & tabel ringkasan pemupukan. |
| **Testimonials** | `components/testimonials.php` | Trigger modal ulasan dan galeri foto hasil panen. |
| **Order Form** | `components/order-form.php` | Formulir pemesanan 3 metode pembayaran (Transfer Bank, QRIS, COD minimal 30 bibit). |
| **Payment Modal** | `components/payment-modal.php` | Modal interaktif untuk Transfer Bank (salin norek), QRIS (unduh QR), COD, upload bukti transfer, & konfirmasi WA. |
| **Reviews Modal** | `components/reviews-modal.php` | Modal interaktif untuk submit rating 1-5 bintang & upload foto hasil panen. |
| **Stock Modal** | `components/stock-modal.php` | Pop-up konfirmasi ketika stok habis atau jumlah pesanan melebihi stok. |
| **Lightbox** | `components/lightbox.php` | Pratinjau gambar layar penuh saat mengklik foto ulasan atau panen. |
| **Footer** | `components/footer.php` | Informasi kontak, embed Google Maps lokasi kebun, floating WhatsApp, dan penutup tag `<body>`. |

---

## 💾 Backend API & Database MySQL

### 1. Skema Tabel Database (`database/schema.sql`)
1. **`admins`**: Menyimpan akun otentikasi administrator.
2. **`products`**: Menyimpan master paket bibit (`name`, `category`, `price`, `stock`, `badge`, `features`, `image_url`).
3. **`stock_logs`**: Mencatat riwayat mutasi stok masuk (`in`), keluar (`out`), dan koreksi (`adjustment`).
4. **`orders`**: Menyimpan transaksi pemesanan (`order_code`, nama, nomor WhatsApp, alamat, produk, jumlah pohon, harga satuan, ongkir, total pembayaran, metode pembayaran, status pembayaran, status pesanan, verifikator).
5. **`metode_pembayaran`**: Konfigurasi metode Transfer Bank, QRIS, dan COD (nomor rekening, nama bank, nama pemilik, gambar QRIS, status aktif).
6. **`bukti_pembayaran`**: Menyimpan bukti transfer/QRIS pelanggan (`id_pesanan`, nominal, nama file, path file, tipe file, status verifikasi, catatan admin, verifikator).
7. **`notifikasi_whatsapp`**: Log pengiriman notifikasi WhatsApp otomatis kepada pelanggan (`id_pesanan`, nomor tujuan, jenis notifikasi, isi pesan, status kirim).
8. **`reviews`**: Menyimpan ulasan mitra tani (nama, rating bintang 1-5, komentar ulasan, URL foto hasil panen).
9. **`settings`**: Pengaturan gateway WhatsApp (Fonnte/Wablas/Meta, API token, sender phone).

### 2. Endpoint REST API
* `POST /api/order.php` : Menerima pesanan pelanggan dengan locking stok MySQL (`FOR UPDATE`), validasi ketat COD min. 30 bibit, mencatat ke `orders` & `stock_logs`, dan mengembalikan `order_code`.
* `POST /api/payment_proof.php` : Menerima upload bukti pembayaran (JPG/PNG/WEBP/PDF maks 5MB), memvalidasi berkas, menyimpan ke `storage/bukti_pembayaran/`, mencatat ke `bukti_pembayaran`, dan mengupdate status pesanan menjadi `Menunggu Verifikasi`.
* `GET /api/stock.php` : Mengembalikan status ketersediaan stok seluruh produk secara real-time.
* `GET /api/review.php` : Mengambil ulasan yang telah terverifikasi dari database.
* `POST /api/review.php`: Mengunggah ulasan baru beserta foto panen ke server.

---

## 🚀 Panduan Menjalankan Projek

### Menggunakan XAMPP (Rekomendasi)
1. Buka aplikasi **XAMPP Control Panel**.
2. Klik tombol **Start** pada modul **Apache** dan **MySQL**.
3. Buat database:
   * Buka browser ke `http://localhost/phpmyadmin`.
   * Buat database baru bernama `balebibit`.
   * Masuk ke tab **Import**, pilih file `d:\RPL\database\schema.sql`, lalu klik **Import / Go**.
4. Pindahkan folder proyek ke `C:\xampp\htdocs\balebibit` atau buat symbolic link / virtual host mengarah ke `d:\RPL`.
5. Akses website melalui browser di:
   * **Website Utama:** `http://localhost/balebibit/`
   * **Dashboard Admin:** `http://localhost/balebibit/admin/`
     * **Username:** `admin`
     * **Password:** `admin123`

### Menjalankan via PHP Built-in Server (Cepat)
Jika menggunakan terminal / Command Prompt:
```powershell
cd d:\RPL
C:\xampp\php\php.exe -S localhost:8000
```
Buka browser dan akses: `http://localhost:8000`

---

## 🌟 Keuntungan Arsitektur Ini untuk Perawatan (Maintenance)

1. **Prinsip Single Responsibility:** Ingin mengubah tarif harga paket? Cukup buka `components/pricing.php` atau ubah data di tabel `products` MySQL tanpa menyentuh bagian lain.
2. **Keamanan Data:** Query database menggunakan PDO Prepared Statements sehingga terlindung dari serangan SQL Injection.
3. **Penyimpanan Ganda (Dual Persistence):** Pesanan otomatis tercatat di server database pengelola dan tetap membuka obrolan konfirmasi WhatsApp ke pembeli.
4. **Desain Responsif Teruji:** Didukung framework Bootstrap 5 dan CSS modern yang fleksibel untuk perangkat smartphone, tablet, maupun desktop.

