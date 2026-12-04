<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CashAdvance extends Model
{
    use HasFactory, SoftDeletes;

    public const CATEGORIES = [
        'operasional_kantor' => 'Kebutuhan Operasional Kantor',
        'kebutuhan_lapangan' => 'Kebutuhan Lapangan',
        'maintenance_barang' => 'Kebutuhan Support & Jasa',
    ];

    public const CATEGORY_STYLES = [
        'operasional_kantor' => [
            'color_name' => 'Hijau',
            'badge' => 'bg-emerald-50 text-emerald-800 border-emerald-300',
            'badge_pill' => 'bg-emerald-600 text-white border-emerald-600',
            'dot' => 'bg-emerald-500',
            'card_active' => 'bg-emerald-50 border-emerald-500 ring-2 ring-emerald-500/20',
            'hex' => '15803D',
            'desc' => 'ATK, utilitas, konsumsi rapat, & keperluan kantor',
        ],
        'kebutuhan_lapangan' => [
            'color_name' => 'Merah',
            'badge' => 'bg-rose-50 text-rose-800 border-rose-300',
            'badge_pill' => 'bg-rose-600 text-white border-rose-600',
            'dot' => 'bg-rose-600',
            'card_active' => 'bg-rose-50 border-rose-500 ring-2 ring-rose-500/20',
            'hex' => 'BE123C',
            'desc' => 'Instalasi, komisioning, survey, & akomodasi tim site',
        ],
        'maintenance_barang' => [
            'color_name' => 'Kuning',
            'badge' => 'bg-amber-50 text-amber-900 border-amber-300',
            'badge_pill' => 'bg-amber-400 text-[#050A1E] border-amber-400',
            'dot' => 'bg-amber-400',
            'card_active' => 'bg-amber-50 border-amber-500 ring-2 ring-amber-400/25',
            'hex' => 'B45309',
            'desc' => 'Sewa jasa tukang, jasa las, teknisi pendukung, & perbaikan',
        ],
    ];

    protected $fillable = [
        'ca_number',
        'user_id',
        'atasan_id',
        'project_name',
        'project_code',
        'category',
        'purpose',
        'attachment_path',
        'attachment_original_name',
        'requested_amount',
        'approved_amount',
        'status',
        'approved_by',
        'approved_at',
        'approval_notes',
        'atasan_approved_by',
        'atasan_approved_at',
        'atasan_approval_notes',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
        'disbursed_by',
        'disbursed_at',
        'disbursement_ref',
        'disbursement_proof',
        'disbursement_notes',
        'project_start_date',
        'due_date',
        'is_unlocked',
        'unlocked_by',
        'unlocked_at',
        'unlock_reason',
        'project_completed_at',
        'settlement_refund_amount',
        'settlement_refund_proof',
        'settlement_transferred_at',
        'settlement_notes',
        'closed_by',
        'closed_at',
        'deleted_by',
        'delete_reason',
    ];

    protected function casts(): array
    {
        return [
            'requested_amount' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'settlement_refund_amount' => 'decimal:2',
            'approved_at' => 'datetime',
            'atasan_approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'disbursed_at' => 'datetime',
            'project_start_date' => 'date',
            'due_date' => 'datetime',
            'unlocked_at' => 'datetime',
            'project_completed_at' => 'datetime',
            'settlement_transferred_at' => 'datetime',
            'closed_at' => 'datetime',
            'is_unlocked' => 'boolean',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function atasan()
    {
        return $this->belongsTo(User::class, 'atasan_id');
    }

    public function atasanApprover()
    {
        return $this->belongsTo(User::class, 'atasan_approved_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejector()
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function disburser()
    {
        return $this->belongsTo(User::class, 'disbursed_by');
    }

    public function closer()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function unlocker()
    {
        return $this->belongsTo(User::class, 'unlocked_by');
    }

    public function deleter()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * SOFT DELETE
     * Menentukan apakah pengguna berhak menghapus (soft delete) Cash Advance ini dari frontend.
     */
    public function canBeSoftDeletedBy(User $user): bool
    {
        // CA yang sudah aktif / dicairkan / dalam proses penyelesaian tidak dapat dihapus
        if (in_array($this->status, ['ACTIVE', 'NEED_SETTLEMENT', 'PENDING_VERIFICATION', 'CLOSED'], true)) {
            return false;
        }

        if ($user->isFinance() || $user->isDirektur() || $user->isSuperAdmin()) {
            return true;
        }

        if ($this->user_id === $user->id) {
            return in_array($this->status, ['DRAFT', 'REJECTED'], true)
                || ($this->status === 'PENDING_APPROVAL' && $this->approved_by === null);
        }

        return false;
    }

    public function topUps()
    {
        return $this->hasMany(TopUp::class);
    }

    public function items()
    {
        return $this->hasMany(CashAdvanceItem::class);
    }

    public function distributions()
    {
        return $this->hasMany(CashAdvanceDistribution::class)->orderByDesc('distributed_at');
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class)->orderByDesc('transaction_date');
    }

    /**
     * Total dana yang sudah didistribusikan Atasan ke Karyawan.
     */
    public function getDistributedTotalAttribute(): float
    {
        if ($this->relationLoaded('distributions')) {
            return (float) $this->distributions->sum('amount');
        }

        return (float) $this->distributions()->sum('amount');
    }

    /**
     * Sisa dana di kas Atasan yang belum dibagikan ke anggota tim proyek.
     */
    public function getUndistributedAmountAttribute(): float
    {
        $base = (float) ($this->approved_amount ?? $this->requested_amount ?? 0);

        return max(0, $base - $this->distributed_total);
    }

    /**
     * Total dana yang diterima oleh user tertentu pada CA proyek ini.
     */
    public function userDistributionTotal(int $userId): float
    {
        return (float) $this->distributions()->where('receiver_id', $userId)->sum('amount');
    }

    /**
     * Total pengeluaran normal yang dicatat oleh user tertentu pada CA proyek ini.
     */
    public function userExpensesTotal(int $userId): float
    {
        return (float) $this->expenses()
            ->where('user_id', $userId)
            ->where('is_talangan', false)
            ->whereNotIn('verification_status', ['REJECTED', 'VOID'])
            ->sum('amount');
    }

    /**
     * Sisa saldo kas yang dipegang oleh user tertentu.
     */
    public function userCurrentBalance(int $userId): float
    {
        if ($this->status === 'CLOSED') {
            return 0.0;
        }

        // Jika user adalah PIC CA / Atasan:
        if ($this->user_id === $userId) {
            // Saldo Atasan = Saldo CA - Saldo yang sudah dibagikan ke karyawan
            return max(0, $this->current_balance - $this->distributed_total);
        }

        // Untuk anggota tim / karyawan:
        $received = $this->userDistributionTotal($userId);
        $spent = $this->userExpensesTotal($userId);

        return max(0, $received - $spent);
    }

    // Hitungan Saldo Otomatis (Prinsip 3: Saldo dihitung sistem, tidak pernah diketik manusia)
    // Rumus: Saldo = CA awal + Top-up cair - Pengeluaran tercatat
    public function getDisbursedTopupsTotalAttribute(): float
    {
        if ($this->relationLoaded('topUps')) {
            return (float) $this->topUps->where('status', 'DISBURSED')->sum('amount');
        }

        return (float) $this->topUps()->where('status', 'DISBURSED')->sum('amount');
    }

    public function getRecordedExpensesTotalAttribute(): float
    {
        // Pengeluaran normal tercatat (tidak termasuk talangan, dan tidak termasuk yang Ditolak/Void)
        if ($this->relationLoaded('expenses')) {
            return (float) $this->expenses
                ->where('is_talangan', false)
                ->reject(fn ($e) => in_array($e->verification_status, ['REJECTED', 'VOID'], true))
                ->sum('amount');
        }

        return (float) $this->expenses()
            ->where('is_talangan', false)
            ->whereNotIn('verification_status', ['REJECTED', 'VOID'])
            ->sum('amount');
    }

    public function getValidExpensesTotalAttribute(): float
    {
        if ($this->relationLoaded('expenses')) {
            return (float) $this->expenses
                ->where('is_talangan', false)
                ->where('verification_status', 'VALID')
                ->sum('amount');
        }

        return (float) $this->expenses()
            ->where('is_talangan', false)
            ->where('verification_status', 'VALID')
            ->sum('amount');
    }

    public function getTalanganTotalAttribute(): float
    {
        if ($this->relationLoaded('expenses')) {
            return (float) $this->expenses
                ->where('is_talangan', true)
                ->reject(fn ($e) => in_array($e->verification_status, ['REJECTED', 'VOID'], true))
                ->sum('amount');
        }

        return (float) $this->expenses()
            ->where('is_talangan', true)
            ->whereNotIn('verification_status', ['REJECTED', 'VOID'])
            ->sum('amount');
    }

    public function getApprovedTalanganTotalAttribute(): float
    {
        if ($this->relationLoaded('expenses')) {
            return (float) $this->expenses
                ->where('is_talangan', true)
                ->where('verification_status', 'VALID')
                ->sum('amount');
        }

        return (float) $this->expenses()
            ->where('is_talangan', true)
            ->where('verification_status', 'VALID')
            ->sum('amount');
    }

    public function getCurrentBalanceAttribute(): float
    {
        // Jika CA sudah resmi ditutup (CLOSED) oleh Finance, sisa saldo kas dipegang karyawan adalah 0 (Lunas)
        if ($this->status === 'CLOSED') {
            return 0.0;
        }

        $initial = (float) ($this->approved_amount ?? $this->requested_amount ?? 0);
        $topups = $this->disbursed_topups_total;
        $expenses = $this->recorded_expenses_total;

        $balance = round(max(0.0, $initial + $topups - $expenses), 2);

        // Jika ada sisa saldo tapi sudah dikembalikan dan dikonfirmasi oleh finance (closed)
        if ($this->settlement_refund_amount > 0 && ($this->status === 'CLOSED' || $this->closed_at !== null)) {
            return 0.0;
        }

        return $balance;
    }

    // Hasil settlement = Saldo - Talangan disetujui (Dokumen hal 6)
    public function getSettlementResultAttribute(): float
    {
        if ($this->status === 'CLOSED') {
            return 0.0;
        }

        return $this->current_balance - $this->approved_talangan_total;
    }

    public function getIsOverdueAttribute(): bool
    {
        if ($this->status === 'CLOSED' || $this->status === 'REJECTED') {
            return false;
        }

        return $this->due_date && Carbon::now()->greaterThan($this->due_date);
    }

    public function getDaysRemainingAttribute(): int
    {
        if (! $this->due_date) {
            return 0;
        }

        $diff = Carbon::now()->diffInDays($this->due_date, false);

        return (int) $diff;
    }

    public function getPlannedDurationDaysAttribute(): ?int
    {
        if (! $this->due_date) {
            return null;
        }

        $start = ($this->project_start_date ?? $this->created_at ?? Carbon::now())->copy()->startOfDay();
        $end = $this->due_date->copy()->startOfDay();

        return max(0, (int) $start->diffInDays($end, false));
    }

    public function getCategoryLabelAttribute(): string
    {
        if (! $this->category) {
            return 'Umum';
        }

        return self::CATEGORIES[$this->category] ?? ucfirst(str_replace('_', ' ', $this->category));
    }

    public function getCategoryBadgeClassesAttribute(): string
    {
        return self::CATEGORY_STYLES[$this->category]['badge']
            ?? 'bg-slate-100 text-slate-700 border-slate-200';
    }

    public function getCategoryDotClassAttribute(): string
    {
        return self::CATEGORY_STYLES[$this->category]['dot']
            ?? 'bg-slate-400';
    }

    public function getCategoryHexColorAttribute(): string
    {
        return self::CATEGORY_STYLES[$this->category]['hex']
            ?? '334155';
    }

    public function getAttachmentUrlAttribute(): ?string
    {
        if (empty($this->attachment_path)) {
            return null;
        }

        return asset('storage/'.ltrim($this->attachment_path, '/'));
    }

    public function getDisbursementProofUrlAttribute(): ?string
    {
        if (empty($this->disbursement_proof)) {
            return null;
        }

        return asset('storage/'.ltrim($this->disbursement_proof, '/'));
    }

    public function getRabTotalAttribute(): float
    {
        return (float) $this->items()
            ->where('status', '!=', 'REJECTED')
            ->sum('subtotal');
    }

    public function getPurposePlainAttribute(): string
    {
        $raw = (string) $this->purpose;
        $withNewlines = preg_replace('/<\/(p|li|div|h[1-6]|tr|blockquote)>/i', "\n", $raw);
        $withBreaks = preg_replace('/<br\s*\/?>/i', "\n", (string) $withNewlines);
        $decoded = html_entity_decode(strip_tags((string) $withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $decoded));
    }

    public function getPurposeSanitizedAttribute(): string
    {
        $raw = trim((string) $this->purpose);
        if ($raw === '') {
            return '';
        }

        // Jika masih teks biasa (pengajuan lama sebelum CKEditor), ubah baris baru menjadi <br>
        if (! str_contains($raw, '<')) {
            return nl2br(e($raw));
        }

        $allowedTags = [
            'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's',
            'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'blockquote',
            'a', 'table', 'thead', 'tbody', 'tr', 'th', 'td',
            'img', 'figure', 'figcaption',
        ];
        $dropWithChildren = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math'];
        $isSafeUrl = static function (string $url, bool $allowMailto = false): bool {
            $decoded = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $normalized = preg_replace('/[\x00-\x20\x7F]+/', '', trim($decoded));
            if ($normalized === '' || $normalized === '#') {
                return true;
            }
            if (str_starts_with($normalized, '/') && ! str_starts_with($normalized, '//')) {
                return true;
            }
            $scheme = strtolower((string) parse_url($normalized, PHP_URL_SCHEME));
            $allowedSchemes = $allowMailto ? ['http', 'https', 'mailto'] : ['http', 'https'];

            return in_array($scheme, $allowedSchemes, true);
        };

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $prevUseErrors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?><div id="__ca_purpose_root">'.$raw.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        $root = $dom->getElementById('__ca_purpose_root');
        if (! $root) {
            return nl2br(e(strip_tags($raw)));
        }

        $sanitizeNode = null;
        $sanitizeNode = static function (\DOMNode $node) use (&$sanitizeNode, $allowedTags, $dropWithChildren, $isSafeUrl): void {
            $children = [];
            foreach ($node->childNodes as $child) {
                $children[] = $child;
            }

            foreach ($children as $child) {
                if (! ($child instanceof \DOMElement)) {
                    if ($child->nodeType === XML_COMMENT_NODE) {
                        $node->removeChild($child);
                    }

                    continue;
                }

                $tag = strtolower($child->tagName);
                if (in_array($tag, $dropWithChildren, true)) {
                    $node->removeChild($child);

                    continue;
                }

                $sanitizeNode($child);

                if (! in_array($tag, $allowedTags, true)) {
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);

                    continue;
                }

                $allowedAttrs = match ($tag) {
                    'a' => ['href', 'title', 'target'],
                    'img' => ['src', 'alt', 'title'],
                    'td', 'th' => ['colspan', 'rowspan'],
                    default => [],
                };

                $attrNames = [];
                foreach ($child->attributes as $attr) {
                    $attrNames[] = $attr->nodeName;
                }
                foreach ($attrNames as $attrName) {
                    if (! in_array(strtolower($attrName), $allowedAttrs, true)) {
                        $child->removeAttribute($attrName);
                    }
                }

                if ($tag === 'a') {
                    $href = $child->getAttribute('href');
                    if ($href !== '' && ! $isSafeUrl($href, true)) {
                        $child->setAttribute('href', '#');
                    }
                    if ($child->getAttribute('target') === '_blank') {
                        $child->setAttribute('rel', 'noopener noreferrer');
                    } else {
                        $child->removeAttribute('target');
                    }
                } elseif ($tag === 'img') {
                    $src = $child->getAttribute('src');
                    if ($src === '' || ! $isSafeUrl($src, false)) {
                        $node->removeChild($child);
                    }
                }
            }
        };

        $sanitizeNode($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return $output;
    }

    public function getIsLowBalanceAttribute(): bool
    {
        if ($this->status !== 'ACTIVE') {
            return false;
        }

        $base = (float) ($this->approved_amount ?: $this->requested_amount);
        if ($base <= 0) {
            return false;
        }

        $ratio = $this->current_balance / $base;

        return $ratio < 0.20; // Peringatan saldo tersisa < 20%
    }
}
