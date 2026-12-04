<?php

namespace App\Services;

use App\Models\CashAdvance;
use App\Models\SystemSetting;
use App\Models\TopUp;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    /**
     * Mengirim pesan WhatsApp melalui layanan bot lokal secara non-blocking (fail-open).
     *
     * @param  string|null  $phone  Nomor WhatsApp tujuan (08xxx atau 628xxx).
     * @param  string  $message  Isi pesan teks WhatsApp.
     */
    public static function sendMessage(?string $phone, string $message): bool
    {
        if (SystemSetting::get('whatsapp_enabled', '1') !== '1') {
            return false;
        }

        $target = trim((string) $phone);
        if ($target === '') {
            return false;
        }

        $apiUrl = trim((string) SystemSetting::get('whatsapp_api_url', 'http://127.0.0.1:3001/send'));
        if ($apiUrl === '') {
            return false;
        }

        $token = trim((string) SystemSetting::get('whatsapp_api_token', ''));

        try {
            $request = Http::timeout(3)->acceptJson();
            if ($token !== '') {
                $request = $request->withHeaders(['x-api-token' => $token]);
            }

            $response = $request->post($apiUrl, [
                'target' => $target,
                'message' => $message,
            ]);

            if (! $response->successful()) {
                Log::warning('WhatsApp bot returned non-2xx status', [
                    'status' => $response->status(),
                    'target' => $target,
                    'body' => $response->body(),
                ]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('WhatsApp notification failed: '.$e->getMessage(), [
                'target' => $target,
            ]);

            return false;
        }
    }

    /**
     * Mengirim notifikasi WhatsApp saat pengajuan Cash Advance baru dikirim.
     */
    public static function notifyCashAdvanceSubmitted(CashAdvance $ca): void
    {
        if (SystemSetting::get('whatsapp_enabled', '1') !== '1') {
            return;
        }

        $ca->loadMissing(['user', 'atasan', 'items']);

        $applicant = $ca->user;
        $applicantName = $applicant?->name ?? '-';
        $department = $applicant?->department ?: '-';
        $amount = self::formatRupiah((float) $ca->requested_amount);
        $rabSummary = self::buildRabSummary($ca);
        $url = route('cash-advances.show', $ca);

        $header = "*[CASH ADVANCE BARU]*\n"
            ."No. CA: *{$ca->ca_number}*\n"
            ."Pemohon: {$applicantName} ({$department})\n"
            ."Proyek: {$ca->project_name}\n"
            ."Total RAB: *{$amount}*\n"
            .$rabSummary
            ."\nDetail: {$url}";

        if ($applicant && $applicant->isKaryawan() && $ca->atasan) {
            self::sendMessage(
                $ca->atasan->phone,
                $header."\n\nMohon tinjau RAB dan lakukan persetujuan Tahap 1."
            );
        } elseif ($applicant && ($applicant->isAtasan() || $applicant->isFinance())) {
            $direkturs = User::where('role', 'direktur')->where('is_active', true)->get();
            foreach ($direkturs as $dir) {
                self::sendMessage(
                    $dir->phone,
                    $header."\n\nMohon tinjau dan lakukan persetujuan Direktur."
                );
            }
        }

        if ($applicant && $applicant->phone) {
            self::sendMessage(
                $applicant->phone,
                "*[PENGAJUAN CA TERKIRIM]*\n"
                ."Pengajuan *{$ca->ca_number}* ({$ca->project_name}) sebesar *{$amount}* telah dikirim dan sedang menunggu persetujuan.\n"
                ."Detail: {$url}"
            );
        }
    }

    /**
     * Mengirim notifikasi WhatsApp untuk setiap perubahan tahap Cash Advance.
     *
     * @param  string  $stage  Salah satu dari: atasan_approved, direktur_approved, disbursed, rejected.
     * @param  string|null  $note  Catatan atau alasan penolakan opsional.
     */
    public static function notifyCashAdvanceStage(CashAdvance $ca, string $stage, ?string $note = null): void
    {
        if (SystemSetting::get('whatsapp_enabled', '1') !== '1') {
            return;
        }

        $ca->loadMissing(['user', 'atasan', 'atasanApprover', 'approver', 'disburser', 'rejector']);

        $applicant = $ca->user;
        $applicantName = $applicant?->name ?? '-';
        $department = $applicant?->department ?: '-';
        $amount = self::formatRupiah((float) ($ca->approved_amount ?: $ca->requested_amount));
        $url = route('cash-advances.show', $ca);

        if ($stage === 'atasan_approved') {
            $atasanName = $ca->atasanApprover?->name ?? ($ca->atasan?->name ?? 'Atasan');

            self::sendMessage(
                $applicant?->phone,
                "*[CA DISETUJUI ATASAN]*\n"
                ."No. CA: *{$ca->ca_number}* ({$ca->project_name})\n"
                ."Disetujui oleh: {$atasanName}\n"
                ."Nominal RAB: *{$amount}*\n"
                ."Status: Diteruskan ke Direktur.\n"
                ."Detail: {$url}"
            );

            $direkturs = User::where('role', 'direktur')->where('is_active', true)->get();
            foreach ($direkturs as $dir) {
                self::sendMessage(
                    $dir->phone,
                    "*[PERLU PERSETUJUAN DIREKTUR]*\n"
                    ."No. CA: *{$ca->ca_number}*\n"
                    ."Pemohon: {$applicantName} ({$department})\n"
                    ."Proyek: {$ca->project_name}\n"
                    ."Disetujui Atasan ({$atasanName}): *{$amount}*\n"
                    ."Mohon persetujuan & proses transfer.\n"
                    ."Detail: {$url}"
                );
            }

            return;
        }

        if ($stage === 'direktur_approved') {
            $dirName = $ca->approver?->name ?? 'Direktur';

            self::sendMessage(
                $applicant?->phone,
                "*[CA DISETUJUI DIREKTUR]*\n"
                ."No. CA: *{$ca->ca_number}* ({$ca->project_name})\n"
                ."Disetujui oleh: {$dirName}\n"
                ."Nominal Disetujui: *{$amount}*\n"
                ."Status: Menunggu pengiriman bukti transfer dari Direktur.\n"
                ."Detail: {$url}"
            );

            if ($ca->atasan && $ca->atasan->id !== $ca->user_id) {
                self::sendMessage(
                    $ca->atasan->phone,
                    "*[INFO CA DISUBMIT DIREKTUR]*\n"
                    ."CA *{$ca->ca_number}* ({$applicantName}) telah disetujui Direktur ({$dirName}) sebesar *{$amount}*.\n"
                    ."Detail: {$url}"
                );
            }

            return;
        }

        if ($stage === 'disbursed') {
            $dueDateText = $ca->due_date ? $ca->due_date->format('d M Y') : '-';
            $refText = $ca->disbursement_ref ?: '-';

            self::sendMessage(
                $applicant?->phone,
                "*[DANA CA SUDAH DITRANSFER]*\n"
                ."No. CA: *{$ca->ca_number}* ({$ca->project_name})\n"
                ."Nominal Transfer: *{$amount}*\n"
                ."Ref. Transfer: {$refText}\n"
                ."Target Selesai Proyek: {$dueDateText}\n"
                ."Status CA kini *ACTIVE*. Silakan cek bukti transfer di sistem.\n"
                ."Detail: {$url}"
            );

            if ($ca->atasan && $ca->atasan->id !== $ca->user_id) {
                self::sendMessage(
                    $ca->atasan->phone,
                    "*[INFO PENCAIRAN CA BAWAHAN]*\n"
                    ."Dana CA *{$ca->ca_number}* ({$applicantName}) telah ditransfer Direktur sebesar *{$amount}* (Ref: {$refText}).\n"
                    ."Detail: {$url}"
                );
            }

            return;
        }

        if ($stage === 'rejected') {
            $rejectorName = $ca->rejector?->name ?? 'Approver';
            $reason = trim((string) ($note ?? $ca->rejection_reason ?: '-'));

            self::sendMessage(
                $applicant?->phone,
                "*[PENGAJUAN CA DITOLAK]*\n"
                ."No. CA: *{$ca->ca_number}* ({$ca->project_name})\n"
                ."Ditolak oleh: {$rejectorName}\n"
                ."Alasan: {$reason}\n"
                ."Detail: {$url}"
            );

            if ($ca->atasan && $ca->atasan->id !== $ca->rejected_by) {
                self::sendMessage(
                    $ca->atasan->phone,
                    "*[INFO CA BAWAHAN DITOLAK]*\n"
                    ."CA *{$ca->ca_number}* ({$applicantName}) ditolak oleh {$rejectorName}.\n"
                    ."Alasan: {$reason}\n"
                    ."Detail: {$url}"
                );
            }
        }
    }

    /**
     * Mengirim notifikasi WhatsApp untuk setiap tahap pengajuan Top-Up CA.
     *
     * @param  string  $stage  Salah satu dari: submitted, atasan_approved, finance_approved, direktur_approved, disbursed, rejected.
     * @param  string|null  $note  Catatan atau alasan penolakan opsional.
     */
    public static function notifyTopUpStage(TopUp $topUp, string $stage, ?string $note = null): void
    {
        if (SystemSetting::get('whatsapp_enabled', '1') !== '1') {
            return;
        }

        $topUp->loadMissing(['cashAdvance.user', 'cashAdvance.atasan', 'user', 'rejector']);

        $ca = $topUp->cashAdvance;
        if (! $ca) {
            return;
        }

        $applicant = $topUp->user ?? $ca->user;
        $applicantName = $applicant?->name ?? '-';
        $amount = self::formatRupiah((float) $topUp->amount);
        $url = route('cash-advances.show', $ca);

        if ($stage === 'submitted') {
            if ($ca->atasan) {
                self::sendMessage(
                    $ca->atasan->phone,
                    "*[PENGAJUAN TOP-UP BARU]*\n"
                    ."No. CA: *{$ca->ca_number}* ({$ca->project_name})\n"
                    ."Pemohon: {$applicantName}\n"
                    ."Nominal Top-Up: *{$amount}*\n"
                    ."Mohon tinjau dan setujui pengajuan Top-Up.\n"
                    ."Detail: {$url}"
                );
            }

            self::sendMessage(
                $applicant?->phone,
                "*[TOP-UP TERKIRIM]*\n"
                ."Pengajuan Top-Up untuk CA *{$ca->ca_number}* sebesar *{$amount}* telah dikirim.\n"
                ."Detail: {$url}"
            );

            return;
        }

        if ($stage === 'atasan_approved') {
            self::sendMessage(
                $applicant?->phone,
                "*[TOP-UP DISETUJUI ATASAN]*\n"
                ."Top-Up CA *{$ca->ca_number}* sebesar *{$amount}* telah disetujui Atasan dan diteruskan ke Finance.\n"
                ."Detail: {$url}"
            );

            $finances = User::where('role', 'finance')->where('is_active', true)->get();
            foreach ($finances as $fin) {
                self::sendMessage(
                    $fin->phone,
                    "*[VERIFIKASI TOP-UP FINANCE]*\n"
                    ."Top-Up CA *{$ca->ca_number}* ({$applicantName}) sebesar *{$amount}* telah disetujui Atasan.\n"
                    ."Detail: {$url}"
                );
            }

            return;
        }

        if ($stage === 'finance_approved') {
            $nextStep = $topUp->requires_direktur_approval
                ? 'Menunggu persetujuan Direktur.'
                : 'Siap untuk proses pencairan dana.';

            self::sendMessage(
                $applicant?->phone,
                "*[TOP-UP DISETUJUI FINANCE]*\n"
                ."Top-Up CA *{$ca->ca_number}* sebesar *{$amount}* telah disetujui Finance. {$nextStep}\n"
                ."Detail: {$url}"
            );

            if ($topUp->requires_direktur_approval) {
                $direkturs = User::where('role', 'direktur')->where('is_active', true)->get();
                foreach ($direkturs as $dir) {
                    self::sendMessage(
                        $dir->phone,
                        "*[PERLU PERSETUJUAN TOP-UP DIREKTUR]*\n"
                        ."Top-Up CA *{$ca->ca_number}* ({$applicantName}) sebesar *{$amount}* memerlukan persetujuan Direktur.\n"
                        ."Detail: {$url}"
                    );
                }
            }

            return;
        }

        if ($stage === 'direktur_approved') {
            self::sendMessage(
                $applicant?->phone,
                "*[TOP-UP DISETUJUI DIREKTUR]*\n"
                ."Top-Up CA *{$ca->ca_number}* sebesar *{$amount}* telah disetujui Direktur dan menunggu pencairan.\n"
                ."Detail: {$url}"
            );

            return;
        }

        if ($stage === 'disbursed') {
            $refText = $topUp->disbursement_ref ?: '-';

            self::sendMessage(
                $applicant?->phone,
                "*[DANA TOP-UP CAIR]*\n"
                ."Top-Up CA *{$ca->ca_number}* sebesar *{$amount}* telah dicairkan (Ref: {$refText}).\n"
                ."Detail: {$url}"
            );

            if ($ca->atasan && $ca->atasan->id !== $applicant?->id) {
                self::sendMessage(
                    $ca->atasan->phone,
                    "*[INFO TOP-UP CAIR]*\n"
                    ."Top-Up CA *{$ca->ca_number}* ({$applicantName}) sebesar *{$amount}* telah dicairkan.\n"
                    ."Detail: {$url}"
                );
            }

            return;
        }

        if ($stage === 'rejected') {
            $rejectorName = $topUp->rejector?->name ?? 'Approver';
            $reason = trim((string) ($note ?? $topUp->rejection_reason ?: '-'));

            self::sendMessage(
                $applicant?->phone,
                "*[PENGAJUAN TOP-UP DITOLAK]*\n"
                ."Top-Up CA *{$ca->ca_number}* sebesar *{$amount}* ditolak oleh {$rejectorName}.\n"
                ."Alasan: {$reason}\n"
                ."Detail: {$url}"
            );
        }
    }

    /**
     * Membangun ringkasan item RAB maksimal 5 baris untuk pesan WhatsApp.
     */
    private static function buildRabSummary(CashAdvance $ca): string
    {
        $items = $ca->items;
        if ($items->isEmpty()) {
            return '';
        }

        $lines = ["\nRingkasan RAB:"];
        $maxItems = 5;
        foreach ($items->take($maxItems) as $index => $item) {
            $num = $index + 1;
            $sub = self::formatRupiah((float) $item->subtotal);
            $lines[] = "{$num}. {$item->item_name} ({$sub})";
        }

        $remaining = $items->count() - $maxItems;
        if ($remaining > 0) {
            $lines[] = "...dan {$remaining} item RAB lainnya.";
        }

        return implode("\n", $lines);
    }

    /**
     * Memformat angka ke format mata uang Rupiah.
     */
    private static function formatRupiah(float $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
