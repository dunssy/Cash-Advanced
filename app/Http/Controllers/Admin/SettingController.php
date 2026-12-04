<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Mengelola konfigurasi parameter global sistem (khusus Super Admin).
 */
class SettingController extends Controller
{
    public function index(): View
    {
        $this->ensureSuperAdmin();

        // Pastikan pengaturan Google OAuth tersedia di SystemSetting
        $oauthDefaults = [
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

        foreach ($oauthDefaults as $def) {
            SystemSetting::firstOrCreate(['key' => $def['key']], $def);
        }

        $settings = SystemSetting::all();

        return view('admin.settings.index', compact('settings'));
    }

    public function update(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin();

        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.max_ca_duration_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'settings.topup_nominal_threshold' => ['nullable', 'numeric', 'min:100000'],
            'settings.topup_percent_threshold' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'settings.topup_max_times_before_direktur' => ['nullable', 'integer', 'min:1', 'max:10'],
            'settings.low_balance_warning_percent' => ['nullable', 'numeric', 'min:1', 'max:50'],
            'settings.settlement_deadline_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'settings.late_expense_threshold_days' => ['nullable', 'integer', 'min:1', 'max:14'],
            'settings.company_bank_name' => ['nullable', 'string', 'max:100'],
            'settings.company_bank_account' => ['nullable', 'string', 'max:50'],
            'settings.company_bank_holder' => ['nullable', 'string', 'max:100'],
            'settings.google_oauth_enabled' => ['nullable', 'in:0,1'],
            'settings.google_oauth_client_id' => ['nullable', 'string', 'max:255'],
            'settings.google_oauth_client_secret' => ['nullable', 'string', 'max:255'],
            'settings.google_oauth_redirect_uri' => ['nullable', 'string', 'max:255'],
            'settings.whatsapp_enabled' => ['nullable', 'in:0,1'],
            'settings.whatsapp_api_url' => ['nullable', 'url:http,https', 'max:255'],
            'settings.whatsapp_api_token' => ['nullable', 'string', 'max:255'],
        ]);

        $settingsData = $validated['settings'];
        $secretKeys = ['google_oauth_client_secret', 'whatsapp_api_token'];
        $redactSecrets = static function (array $values) use ($secretKeys): array {
            foreach ($secretKeys as $secretKey) {
                if (array_key_exists($secretKey, $values)) {
                    $values[$secretKey] = ($values[$secretKey] !== null && $values[$secretKey] !== '') ? '[REDACTED]' : '';
                }
            }

            return $values;
        };

        // Sensor secret agar tidak tercatat plaintext di AuditLog
        $oldValues = $redactSecrets(SystemSetting::all()->pluck('value', 'key')->toArray());

        foreach ($settingsData as $key => $value) {
            if (in_array($key, $secretKeys, true) && ($value === null || $value === '')) {
                continue;
            }
            SystemSetting::where('key', $key)->update(['value' => (string) ($value ?? '')]);
        }

        $newValues = $redactSecrets(SystemSetting::all()->pluck('value', 'key')->toArray());

        AuditLog::record(
            'CONFIG_UPDATED',
            null,
            'Konfigurasi sistem diperbarui oleh Super Admin.',
            $oldValues,
            $newValues
        );

        return back()->with('success', 'Konfigurasi sistem berhasil diperbarui.');
    }

    /**
     * Memastikan pengguna yang sedang login memiliki peran Super Admin.
     *
     * Jika pengguna bukan Super Admin, eksekusi akan langsung dihentikan
     * dengan melempar HTTP 403 Forbidden Error.
     *
     * @throws HttpException
     */
    private function ensureSuperAdmin(): void
    {
        if (! Auth::user()->isSuperAdmin()) {
            abort(403, 'Akses ditolak: Halaman ini hanya dapat diakses oleh Super Admin.');
        }
    }
}
