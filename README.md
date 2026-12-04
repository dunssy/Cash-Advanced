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

Jika ingin mengaktifkan tombol **Masuk dengan Google**, isi kredensial dari Google Cloud Console pada `.env` (atau langsung melalui menu **Pengaturan Global** di aplikasi):

```env
GOOGLE_CLIENT_ID=your-google-client-id.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=your-google-client-secret
GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"
```

> Catatan: Hanya pengguna yang email-nya sudah terdaftar dan berstatus **Aktif** di database yang diizinkan masuk via Google OAuth.

---

### 3. Migrasi Database, Seeder, & Storage Link

Jalankan migrasi sekaligus seeder awal (membuat pengaturan sistem default, akun Admin IT, Finance, Direktur, Atasan, dan Karyawan):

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

## Akun Bawaan Hasil Seeder

Setelah menjalankan `php artisan migrate --seed`, akun berikut tersedia untuk pengujian awal:

| Peran (`role`) | Email | Password Default |
| :--- | :--- | :--- |
| **Super Admin (Admin IT)** | `admin.it@technodrives.co.id` | `admin123` |
| **Finance** | `finance@technodrives.co.id` | `finance123` |
| **Direktur** | `dwi.haryanto@technodrives.co.id` | `dwi123` |
| **Atasan** | `feby.irawan@technodrives.co.id` | `feby123` |
| **Atasan** | `ell.cezar@technodrives.co.id` | `cezar123` |

> **Penting**: Segera ubah seluruh password bawaan atau nonaktifkan akun demo sebelum aplikasi digunakan di lingkungan produksi. Daftar lengkap struktur akun seeder dapat dilihat di [DatabaseSeeder.php](file:///C:/xampp/htdocs/Cash-Advanced/database/seeders/DatabaseSeeder.php) dan [EmployeeHierarchySeeder.php](file:///C:/xampp/htdocs/Cash-Advanced/database/seeders/EmployeeHierarchySeeder.php).

---

## Pengaturan Global & Integrasi

Setelah masuk sebagai **Super Admin**, buka menu **Pengaturan Global** (`/admin/settings`) untuk mengatur parameter operasional tanpa mengubah kode:

- **Kebijakan Cash Advance & Top-Up**:
  - `max_ca_duration_days` (default `60` hari)
  - `topup_nominal_threshold` (default `5000000`)
  - `topup_percent_threshold` (default `50`%)
  - `topup_max_times_before_direktur` (default `2` kali)
  - `low_balance_warning_percent` (default `20`%)
  - `settlement_deadline_days` (default `3` hari kerja)
  - `late_expense_threshold_days` (default `1` hari)
- **Rekening Refund Perusahaan**: `company_bank_name`, `company_bank_account`, `company_bank_holder` (ditampilkan ke karyawan saat status `NEED_SETTLEMENT`).
- **Google OAuth**: `google_oauth_enabled`, `google_oauth_client_id`, `google_oauth_client_secret`, `google_oauth_redirect_uri` (opsional menimpa `.env`).
- **Bot WhatsApp Lokal**: `whatsapp_enabled`, `whatsapp_api_url` (default `http://127.0.0.1:3001/send`), `whatsapp_api_token` (dikirim via header `x-api-token` dengan metode fail-open jika bot lokal tidak aktif).

---

## Ringkasan Peran & Alur Bisnis

### Peran Pengguna
1. **Karyawan**: Mengajukan CA (draf atau submit), mencatat pengeluaran + unggah struk, mengajukan Top-Up, menyelesaikan proyek, dan mengunggah bukti refund sisa dana.
2. **Atasan**: Meninjau & mengedit RAB bawahan, menyetujui/menolak CA tahap 1 dan Top-Up tahap 1, menyetujui pernyataan tanpa struk fisik bawahan, serta mengelola tag divisi bawahan.
3. **Finance**: Menyetujui Top-Up tahap 2, mencairkan Top-Up, memverifikasi/void struk pengeluaran, menutup CA (`CLOSED`), serta mengakses laporan & arsip soft delete.
4. **Direktur**: Persetujuan akhir CA (tahap 2), mengunggah bukti transfer pencairan CA, persetujuan Top-Up bernilai besar/eskalasi, membuka gembok pengecualian (*override*), verifikasi/penutupan CA, dan mengakses laporan/arsip/audit log.
5. **Super Admin**: Mengelola data pengguna (`/admin/users`), pengaturan global (`/admin/settings`), arsip soft delete, dan audit log.

### Siklus Status Cash Advance
1. **Kebijakan Gembok (1 CA = 1 Buku Saldo)**: Setiap pengguna hanya boleh memiliki 1 CA berjalan (kecuali Direktur membuka gembok pengecualian pada CA berjalan milik orang lain).
2. `DRAFT` → draf disimpan sementara sebelum dikirim.
3. `PENDING_APPROVAL` → ditinjau Atasan (bila pemohon Karyawan) dan Direktur. Atasan/Direktur dapat menyesuaikan baris RAB sebelum menyetujui.
4. `ACTIVE` → Direktur mengirim bukti transfer pencairan dana; saldo aktif terbuka untuk pencatatan struk (`expenses`) dan pengajuan `top-ups`.
5. `NEED_SETTLEMENT` → saat proyek ditandai selesai dan masih ada sisa saldo (`current_balance > 0`), karyawan wajib mentransfer sisa dana ke rekening perusahaan dan mengunggah bukti refund.
6. `PENDING_VERIFICATION` → bukti refund diunggah (atau saldo sudah Rp 0 saat proyek selesai); menunggu Finance/Direktur memverifikasi semua struk (`VALID`).
7. `CLOSED` → seluruh transaksi valid dan sisa saldo bersih Rp 0; CA dikunci permanen dan gembok pengajuan baru untuk karyawan terbuka kembali.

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
