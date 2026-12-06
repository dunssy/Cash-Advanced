# Sistem Cash Advance & Settlement — PT Technodrives Indonesia

Aplikasi web internal berbasis **Laravel 13** untuk mengelola siklus lengkap pengajuan uang muka kerja (*Cash Advance*), persetujuan berjenjang, pencairan dana, pencatatan pengeluaran & struk lapangan, *Top-Up* saldo, *settlement* / *refund*, hingga pelaporan fiskal dan audit log.

---

## Teknologi Utama

- **Backend**: PHP `^8.3`, Laravel `^13.17`
- **Autentikasi**: Email/Password & Google OAuth (`laravel/socialite`)
- **Frontend**: Blade, Tailwind CSS v4 (`@tailwindcss/vite`, Vite `^8.0`), Alpine.js, CKEditor 5 (`ckeditor5`), Laravel Notify (`mckenziearts/laravel-notify`)
- **Ekspor Dokumen**: `phpoffice/phpword` (ekspor Word `.docx`)
- **Database**: MySQL / MariaDB (disarankan untuk produksi/XAMPP) atau SQLite (default `.env.example`)

---

## Prasyarat Sistem

- **PHP >= 8.3** dengan ekstensi standar Laravel (`pdo_mysql` atau `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`, `xml`, `zip`, `gd`)
- **Composer**
- **Node.js & NPM** (untuk kompilasi aset frontend via Vite)
- **Web Server / Database**: XAMPP / Laragon / Apache / Nginx + MySQL/MariaDB (atau `php artisan serve` untuk lokal)

---

## Langkah Instalasi & Konfigurasi `.env`

### 1. Masuk ke Direktori Proyek & Instal Dependensi

```bash
cd /path/to/Cash-Advanced
composer install
npm install
```

### 2. Salin & Konfigurasi Berkas `.env`

Salin `.env.example` menjadi `.env`:

```bash
cp .env.example .env
```

*(Di Windows Command Prompt gunakan `copy .env.example .env`)*

Lalu buat application key:

```bash
php artisan key:generate
```

Buka berkas `.env` dan sesuaikan pengaturan berikut:

#### a. Pengaturan Aplikasi Dasar

```env
APP_NAME="Cash Advance PT Technodrives"
APP_ENV=local
APP_KEY=base64:...   # otomatis terisi oleh php artisan key:generate
APP_DEBUG=true       # ubah ke false di produksi
APP_URL=http://localhost:8000
```

> Jika dijalankan lewat Virtual Host / subfolder XAMPP, sesuaikan `APP_URL` dengan URL yang diakses browser (misal `http://cash-advanced.test`).

#### b. Pengaturan Database

**Opsi 1 — MySQL / MariaDB (XAMPP / Produksi):**
Buat database kosong (misal `cash_advanced`) di phpMyAdmin/MySQL, lalu ubah bagian `DB_*` di `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=cash_advanced
DB_USERNAME=root
DB_PASSWORD=
```

**Opsi 2 — SQLite (Pengembangan Cepat):**
Pastikan ekstensi `pdo_sqlite` aktif di `php.ini`, buat file `database/database.sqlite`, dan gunakan:

```env
DB_CONNECTION=sqlite
```

#### c. Session, Cache, & Queue

Konfigurasi default di `.env.example` menggunakan driver `database`:

```env
SESSION_DRIVER=database
SESSION_LIFETIME=120
QUEUE_CONNECTION=database
CACHE_STORE=database
FILESYSTEM_DISK=local
```

#### d. Google OAuth / SSO (Opsional)

Jika ingin mengaktifkan tombol **Masuk dengan Google**, lengkapi variabel `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, dan `GOOGLE_REDIRECT_URI` pada berkas `.env` lokal Anda (jangan pernah menyimpan kredensial asli di repositori).

> Catatan: Hanya pengguna yang email-nya sudah terdaftar dan berstatus **Aktif** di database yang diizinkan masuk via Google OAuth.

---

### 3. Migrasi Database, Seeder, & Storage Link

Jalankan migrasi sekaligus seeder awal untuk membuat pengaturan sistem default dan data awal aplikasi:

```bash
php artisan migrate --seed
```

Buat symbolic link `public/storage` agar lampiran struk, bukti transfer, dan foto profil dapat diakses:

```bash
php artisan storage:link
```

### 4. Kompilasi Aset Frontend (Vite)

Untuk produksi / penggunaan normal:

```bash
npm run build
```

---

## Menjalankan Aplikasi

- **Menggunakan Artisan Server (Lokal):**
  ```bash
  php artisan serve
  ```
  Akses di `http://127.0.0.1:8000` (atau `http://localhost:8000`).

- **Mode Development (Server + Vite Watch):**
  ```bash
  composer run dev
  ```
  Atau jalankan `php artisan serve` dan `npm run dev` pada dua terminal terpisah.

- **Menggunakan XAMPP Apache:**
  Arahkan `DocumentRoot` Virtual Host ke folder `public/` milik proyek, lalu akses sesuai `APP_URL`.

---

## Pengaturan Global & Integrasi

Parameter operasional aplikasi dapat dikonfigurasi melalui menu **Pengaturan Global** pada panel administrasi tanpa mengubah kode, meliputi:

- **Kebijakan Cash Advance & Top-Up**: batas durasi CA, ambang batas persetujuan Top-Up, peringatan saldo menipis, serta tenggat *settlement* dan pencatatan struk.
- **Rekening Refund Perusahaan**: informasi bank resmi perusahaan yang ditampilkan saat status `NEED_SETTLEMENT`.
- **Integrasi Autentikasi & Notifikasi**: aktivasi dan konfigurasi layanan SSO (Google OAuth) serta layanan notifikasi internal (WhatsApp) melalui variabel lingkungan (`.env`) atau pengaturan panel admin.

---

## Ringkasan Alur Bisnis

### Siklus Status Cash Advance
1. **Kebijakan Gembok (1 CA = 1 Buku Saldo)**: Setiap pengguna hanya boleh memiliki 1 pengajuan aktif dalam satu waktu (kecuali ada pembukaan pengecualian resmi).
2. `DRAFT` → draf disimpan sementara sebelum dikirim.
3. `PENDING_APPROVAL` → menanti proses peninjauan dan persetujuan berjenjang. Rincian RAB dapat disesuaikan sebelum disetujui.
4. `ACTIVE` → dana telah dicairkan beserta bukti transfer; saldo aktif terbuka untuk pencatatan struk (`expenses`) dan pengajuan `top-ups`.
5. `NEED_SETTLEMENT` → saat proyek ditandai selesai dan masih ada sisa saldo (`current_balance > 0`), pemohon wajib mentransfer sisa dana ke rekening perusahaan dan mengunggah bukti refund.
6. `PENDING_VERIFICATION` → bukti refund diunggah (atau saldo sudah Rp 0 saat proyek selesai); menunggu proses verifikasi seluruh struk (`VALID`).
7. `CLOSED` → seluruh transaksi valid dan sisa saldo bersih Rp 0; pengajuan dikunci permanen dan pembatasan pengajuan baru terbuka kembali.

---

## Perintah Pemeliharaan Berguna

```bash
# Bersihkan dan cache ulang konfigurasi/view setelah update
php artisan config:clear
php artisan view:clear
php artisan view:cache

# Format kode PHP sesuai standar Laravel Pint
./vendor/bin/pint
```
