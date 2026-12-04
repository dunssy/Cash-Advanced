<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Seed Pengaturan Sistem Default (Idempoten, tidak menimpa pengaturan yang sudah diubah)
        $defaultSettings = [
            [
                'key' => 'max_ca_duration_days',
                'value' => '60',
                'type' => 'number',
                'label' => 'Durasi Maksimal Cash Advance (Hari)',
                'description' => 'Batas hari maksimal penggunaan dana CA sejak tanggal pencairan sebelum status menjadi overdue.',
            ],
            [
                'key' => 'topup_nominal_threshold',
                'value' => '5000000',
                'type' => 'number',
                'label' => 'Ambang Nominal Top-Up Tanpa Direktur (Rp)',
                'description' => 'Batas maksimal nominal Top-Up sebelum wajib persetujuan Direktur.',
            ],
            [
                'key' => 'topup_percent_threshold',
                'value' => '50',
                'type' => 'number',
                'label' => 'Ambang Persentase Top-Up (%)',
                'description' => 'Batas maksimal persentase akumulasi Top-Up terhadap nilai awal CA sebelum wajib persetujuan Direktur.',
            ],
            [
                'key' => 'topup_max_times_before_direktur',
                'value' => '2',
                'type' => 'number',
                'label' => 'Maksimal Frekuensi Top-Up Tanpa Direktur',
                'description' => 'Jumlah maksimal pengajuan Top-Up dalam 1 CA sebelum wajib persetujuan Direktur.',
            ],
            [
                'key' => 'low_balance_warning_percent',
                'value' => '20',
                'type' => 'number',
                'label' => 'Batas Peringatan Saldo Menipis (%)',
                'description' => 'Persentase sisa saldo kas yang memicu peringatan saldo menipis.',
            ],
            [
                'key' => 'settlement_deadline_days',
                'value' => '3',
                'type' => 'number',
                'label' => 'Batas Waktu Pengembalian Sisa Kas (Hari Kerja)',
                'description' => 'Batas hari kerja karyawan wajib menyetorkan sisa kas setelah proyek selesai.',
            ],
            [
                'key' => 'late_expense_threshold_days',
                'value' => '1',
                'type' => 'number',
                'label' => 'Batas Keterlambatan Catat Struk (Hari)',
                'description' => 'Selisih hari antara tanggal transaksi struk dan tanggal pencatatan di sistem.',
            ],
            [
                'key' => 'company_bank_name',
                'value' => 'BCA',
                'type' => 'text',
                'label' => 'Nama Bank Rekening Perusahaan',
                'description' => 'Nama bank tujuan pengembalian sisa saldo Cash Advance (refund).',
            ],
            [
                'key' => 'company_bank_account',
                'value' => '-',
                'type' => 'text',
                'label' => 'Nomor Rekening Perusahaan',
                'description' => 'Nomor rekening resmi PT Technodrives Indonesia untuk refund sisa kas.',
            ],
            [
                'key' => 'company_bank_holder',
                'value' => 'PT Technodrives Indonesia',
                'type' => 'text',
                'label' => 'Atas Nama Rekening Perusahaan',
                'description' => 'Nama pemilik rekening resmi perusahaan.',
            ],
            [
                'key' => 'google_oauth_enabled',
                'value' => '1',
                'type' => 'boolean',
                'label' => 'Aktifkan Login Google OAuth (SSO)',
                'description' => 'Menampilkan atau menyembunyikan tombol Masuk dengan Google pada halaman login.',
            ],
            [
                'key' => 'google_oauth_client_id',
                'value' => '',
                'type' => 'text',
                'label' => 'Google OAuth Client ID (Opsional)',
                'description' => 'Kosongkan untuk menggunakan GOOGLE_CLIENT_ID dari berkas .env.',
            ],
            [
                'key' => 'google_oauth_client_secret',
                'value' => '',
                'type' => 'secret',
                'label' => 'Google OAuth Client Secret (Opsional)',
                'description' => 'Kosongkan jika tidak diubah atau ingin memakai GOOGLE_CLIENT_SECRET dari .env.',
            ],
            [
                'key' => 'google_oauth_redirect_uri',
                'value' => '',
                'type' => 'text',
                'label' => 'Google OAuth Redirect URI (Opsional)',
                'description' => 'Kosongkan untuk menggunakan GOOGLE_REDIRECT_URI dari berkas .env.',
            ],
            [
                'key' => 'whatsapp_enabled',
                'value' => '1',
                'type' => 'boolean',
                'label' => 'Aktifkan Notifikasi Bot WhatsApp',
                'description' => 'Mengirim notifikasi pengajuan dan persetujuan CA/Top-Up ke WhatsApp Atasan, Direktur, dan Karyawan.',
            ],
            [
                'key' => 'whatsapp_api_url',
                'value' => 'http://127.0.0.1:3001/send',
                'type' => 'text',
                'label' => 'URL Endpoint Bot WhatsApp',
                'description' => 'Alamat API bot WhatsApp lokal (default: http://127.0.0.1:3001/send).',
            ],
            [
                'key' => 'whatsapp_api_token',
                'value' => '',
                'type' => 'secret',
                'label' => 'Token API Bot WhatsApp (Opsional)',
                'description' => 'Kosongkan jika bot lokal berjalan tanpa WA_BOT_TOKEN.',
            ],
        ];

        foreach ($defaultSettings as $setting) {
            SystemSetting::firstOrCreate(['key' => $setting['key']], $setting);
        }

        // 2. Seed Akun Sistem: Admin IT (Super Admin) & Finance
        User::firstOrCreate(
            ['email' => 'admin.it@technodrives.co.id'],
            [
                'name' => 'Admin IT',
                'password' => Hash::make('admin123'),
                'role' => 'super_admin',
                'department' => ['IT & Systems'],
                'is_active' => true,
            ]
        );

        User::firstOrCreate(
            ['email' => 'finance@technodrives.co.id'],
            [
                'name' => 'Finance & Accounting',
                'password' => Hash::make('finance123'),
                'role' => 'finance',
                'department' => ['Finance & Accounting'],
                'is_active' => true,
            ]
        );

        // 3. Seed Struktur Karyawan, Atasan, & Direktur PT Technodrives Indonesia
        $this->call([
            EmployeeHierarchySeeder::class,
        ]);
    }
}
