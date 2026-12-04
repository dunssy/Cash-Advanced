@extends('layouts.app')

@section('title', $cashAdvance->ca_number . ' - ' . $cashAdvance->project_name)
@section('page_title', 'Rincian ' . $cashAdvance->ca_number)

@section('content')
<div class="space-y-6" x-data="{ 
    showApproveModal: false, 
    showRejectModal: false, 
    showDisburseModal: false,
    showCompleteModal: false,
    showRefundModal: false,
    showCloseModal: false,
    showUnlockModal: false,
    showTopupModal: false,
    showTopupRejectModal: false,
    topupRejectId: null,
    topupRejectAmount: '',
    showTopupDisburseModal: false,
    topupDisburseId: null,
    topupDisburseAmount: '',
    showVoidModal: false,
    voidExpenseId: null,
    voidExpenseDesc: '',
    showVerifyModal: false,
    verifyExpenseId: null,
    verifyExpenseDesc: '',
    verifyStatus: 'VALID',
    activeReceiptUrl: null,
    showDeleteCaModal: false,
    showDeleteExpenseModal: false,
    deleteExpenseId: null,
    deleteExpenseDesc: '',
    showDeleteTopupModal: false,
    deleteTopupId: null,
    deleteTopupAmount: ''
}">

    <!-- Top Navigation Breadcrumb & Actions (Responsive & Anti-Overlap) -->
    <div class="flex flex-wrap items-center justify-between gap-2.5 pb-2 border-b border-slate-200">
        <a href="{{ route('cash-advances.index') }}" class="btn-secondary btn-sm px-3.5 py-1.5 d-inline-flex align-items-center gap-1.5 fw-semibold shadow-xs rounded-full text-xs font-head transition active:scale-95">
            <i data-lucide="arrow-left" class="w-4 h-4 text-slate-500"></i>
            <span>Kembali ke Daftar CA</span>
        </a>
        <div class="flex items-center gap-2">
            @if($cashAdvance->canBeSoftDeletedBy(auth()->user()))
                <button type="button" @click="showDeleteCaModal = true" class="btn-secondary btn-sm py-1.5 px-3.5 text-xs inline-flex items-center gap-1.5 font-head font-semibold text-rose-700 border-rose-200 hover:bg-rose-50 shadow-xs rounded-full transition active:scale-95" title="Hapus Cash Advance">
                    <i data-lucide="trash-2" class="w-3.5 h-3.5 text-rose-600"></i>
                    <span>Hapus CA</span>
                </button>
            @endif
            <a href="{{ route('reports.rincian-ca', ['ca_id' => $cashAdvance->id, 'export' => 'docx']) }}" class="btn-secondary btn-sm py-1.5 px-3.5 text-xs inline-flex items-center gap-1.5 font-head font-semibold shadow-xs rounded-full transition active:scale-95" title="Cetak Laporan Word (.docx)">
                <i data-lucide="printer" class="w-3.5 h-3.5 text-[#FF3C00]"></i>
                <span>Cetak RAB</span>
            </a>
        </div>
    </div>

    <!-- MAIN HEADER CARD (Design.md: Card commerce rounded 6px, border 1px #DDDDDD) -->
    <div class="card-commerce overflow-hidden">
        <div class="p-4 sm:p-7">
            <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-5 sm:gap-6">
                <!-- CA Information -->
                <div class="space-y-3 max-w-2xl min-w-0">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="font-mono font-bold text-xs text-[#050A1E]">
                            {{ $cashAdvance->ca_number }}
                        </span>
                        
                        <!-- Status Badge (6 Status Resmi PT Technodrives) -->
                        <span class="badge-retail text-xs font-bold uppercase tracking-wide
                            {{ $cashAdvance->status === 'DRAFT' ? 'bg-slate-200 text-slate-800 border-slate-300' : '' }}
                            {{ $cashAdvance->status === 'PENDING_APPROVAL' ? ($cashAdvance->approved_by ? 'bg-sky-50 text-sky-800 border-sky-300' : 'badge-pending-approval') : '' }}
                            {{ $cashAdvance->status === 'REJECTED' ? 'badge-rejected' : '' }}
                            {{ $cashAdvance->status === 'ACTIVE' ? 'badge-active' : '' }}
                            {{ $cashAdvance->status === 'NEED_SETTLEMENT' ? 'badge-need-settlement' : '' }}
                            {{ $cashAdvance->status === 'PENDING_VERIFICATION' ? 'badge-pending-verification' : '' }}
                            {{ $cashAdvance->status === 'CLOSED' ? 'badge-closed' : '' }}
                        ">
                            @if($cashAdvance->status === 'DRAFT') Draf (Belum Submit) @endif
                            @if($cashAdvance->status === 'PENDING_APPROVAL')
                                @if($cashAdvance->approved_by)
                                    Disetujui Direktur • Menunggu Bukti Transfer
                                @elseif($cashAdvance->atasan_approved_by)
                                    Disetujui Atasan • Menunggu Direktur
                                @else
                                    Menunggu Persetujuan {{ $cashAdvance->user->isAtasan() || $cashAdvance->user->isFinance() ? 'Direktur' : 'Atasan' }}
                                @endif
                            @endif
                            @if($cashAdvance->status === 'REJECTED') Ditolak @endif
                            @if($cashAdvance->status === 'ACTIVE') Aktif (Berjalan) @endif
                            @if($cashAdvance->status === 'NEED_SETTLEMENT') Penyelesaian Kas @endif
                            @if($cashAdvance->status === 'PENDING_VERIFICATION') Verifikasi Akhir @endif
                            @if($cashAdvance->status === 'CLOSED') Selesai @endif
                        </span>

                        @if($cashAdvance->category)
                            <span class="text-xs font-head font-semibold text-slate-600">
                                &bull; {{ $cashAdvance->category_label }}
                            </span>
                        @endif

                        @if($cashAdvance->is_unlocked)
                            <span class="badge-retail bg-orange-50 text-[#FF3C00] border border-[#FF3C00]/40 font-bold">
                                <i data-lucide="unlock" class="w-3.5 h-3.5 text-[#FF3C00]"></i>
                                <span>Gembok Di-override Direktur</span>
                            </span>
                        @endif
                    </div>

                    <h1 class="text-xl sm:text-2xl font-bold text-retail-ink tracking-tight leading-snug">
                        {{ $cashAdvance->project_name }}
                    </h1>
                    @if($cashAdvance->project_code)
                        <span class="text-xs font-mono font-semibold text-slate-500 uppercase tracking-wider block">
                            Kode Proyek: {{ $cashAdvance->project_code }}
                        </span>
                    @endif
                    <div class="text-xs sm:text-sm text-slate-600 leading-relaxed pt-1 space-y-2 [&_ul]:list-disc [&_ul]:pl-5 [&_ol]:list-decimal [&_ol]:pl-5 [&_table]:w-full [&_table]:border-collapse [&_th]:border [&_th]:border-slate-300 [&_th]:px-2 [&_th]:py-1 [&_th]:bg-slate-50 [&_td]:border [&_td]:border-slate-200 [&_td]:px-2 [&_td]:py-1 [&_img]:max-w-full [&_img]:rounded-xl [&_img]:my-2">
                        {!! $cashAdvance->purpose_sanitized !!}
                    </div>

                    @if($cashAdvance->attachment_url)
                        <div class="pt-2">
                            <a href="{{ $cashAdvance->attachment_url }}" target="_blank" rel="noopener noreferrer"
                                class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-xs font-head font-semibold text-[#050A1E] transition">
                                <i data-lucide="paperclip" class="w-3.5 h-3.5 text-[#FF3C00]"></i>
                                <span>{{ $cashAdvance->attachment_original_name ?: 'Lampiran Dokumen CA' }}</span>
                                <i data-lucide="external-link" class="w-3.5 h-3.5 text-slate-400"></i>
                            </a>
                        </div>
                    @endif

                    <!-- User metadata -->
                    <div class="pt-3 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-xs text-slate-600 border-t border-slate-100">
                        <div>
                            <span class="font-bold text-slate-800">{{ $cashAdvance->user->name }}</span>
                            <span>({{ $cashAdvance->user->department ?: 'Staff' }})</span>
                        </div>
                        @if($cashAdvance->atasan || $cashAdvance->user->manager)
                            <div>
                                Atasan: <strong class="text-slate-800">{{ $cashAdvance->atasan->name ?? $cashAdvance->user->manager->name }}</strong>
                            </div>
                        @endif
                        <div class="font-mono">
                            Diajukan: {{ $cashAdvance->created_at->format('d/m/Y H:i') }}
                        </div>
                        @if($cashAdvance->project_start_date)
                            <div class="font-mono">
                                Mulai: <strong class="text-slate-800">{{ $cashAdvance->project_start_date->format('d/m/Y') }}</strong>
                            </div>
                        @endif
                        @if($cashAdvance->due_date)
                            <div class="font-mono">
                                Target Selesai: <strong class="text-slate-800">{{ $cashAdvance->due_date->format('d/m/Y') }}</strong>
                            </div>
                        @endif
                        @if($cashAdvance->disbursed_at)
                            <div class="font-mono">
                                Ditransfer: {{ $cashAdvance->disbursed_at->format('d/m/Y') }} (Ref: {{ $cashAdvance->disbursement_ref }})
                            </div>
                        @endif
                    </div>

                    @if($cashAdvance->disbursement_proof_url)
                        <div class="pt-2">
                            <a href="{{ $cashAdvance->disbursement_proof_url }}" target="_blank" rel="noopener noreferrer"
                                class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-xs font-head font-bold text-emerald-800 transition">
                                <i data-lucide="file-check-2" class="w-4 h-4 text-emerald-600"></i>
                                <span>Lihat Bukti Transfer Direktur (Ref: {{ $cashAdvance->disbursement_ref }})</span>
                                <i data-lucide="external-link" class="w-3.5 h-3.5 text-emerald-500"></i>
                            </a>
                        </div>
                    @endif
                </div>
            </div>

            <!-- FINANCIAL LEDGER / BUKU SALDO (Prinsip 2 & 3: Saldo dihitung sistem, JetBrains Mono per Design.md) -->
            <div class="mt-6 pt-5 border-t border-slate-100">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-xs font-bold text-slate-700 font-head">
                        Ringkasan Saldo
                    </h3>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <!-- 4. Sisa Saldo Tersedia (Hero Stat di Mobile) -->
                    <div class="bg-white p-3.5 sm:p-4 rounded-xl border-2 border-[#FF3C00] shadow-sm col-span-1 sm:col-span-2 lg:col-span-1 lg:order-4 min-w-0 break-words">
                        <span class="block text-xs font-bold uppercase text-[#FF3C00] font-head">Sisa Saldo Kas Aktif</span>
                        <span class="block text-xl sm:text-lg font-mono font-black text-[#050A1E] mt-0.5">
                            Rp {{ \App\Support\Money::format($cashAdvance->current_balance) }}
                        </span>
                    </div>

                    <!-- 1. CA Awal -->
                    <div class="bg-slate-50 p-3 sm:p-3.5 rounded-xl border border-slate-200 lg:order-1 min-w-0 break-words">
                        <span class="block text-xs font-bold uppercase text-slate-500 font-head">CA Disetujui</span>
                        <span class="block text-sm sm:text-base font-mono font-bold text-slate-900 mt-1">
                            Rp {{ number_format($cashAdvance->approved_amount ?: $cashAdvance->requested_amount, 0, ',', '.') }}
                        </span>
                        <span class="text-xs font-mono text-slate-600 block mt-0.5">Ajuan: Rp {{ number_format($cashAdvance->requested_amount, 0, ',', '.') }}</span>
                    </div>

                    <!-- 2. Top-Up Cair -->
                    <div class="bg-slate-50 p-3 sm:p-3.5 rounded-xl border border-slate-200 lg:order-2 min-w-0 break-words">
                        <span class="block text-xs font-bold uppercase text-slate-500 font-head">Top-Up Cair</span>
                        <span class="block text-sm sm:text-base font-mono font-bold text-emerald-700 mt-1">
                            Rp {{ number_format($cashAdvance->disbursed_topups_total, 0, ',', '.') }}
                        </span>
                        <span class="text-xs font-mono text-slate-600 block mt-0.5">{{ $cashAdvance->topUps()->where('status', 'DISBURSED')->count() }}x top-up cair</span>
                    </div>

                    <!-- 3. Pengeluaran -->
                    <div class="bg-slate-50 p-3 sm:p-3.5 rounded-xl border border-slate-200 lg:order-3 min-w-0 break-words">
                        <span class="block text-xs font-bold uppercase text-slate-500 font-head">Pengeluaran</span>
                        <span class="block text-sm sm:text-base font-mono font-bold text-rose-700 mt-1">
                            Rp {{ \App\Support\Money::format($cashAdvance->recorded_expenses_total) }}
                        </span>
                        <span class="text-xs font-mono text-slate-600 block mt-0.5">Valid: Rp {{ \App\Support\Money::format($cashAdvance->valid_expenses_total) }}</span>
                    </div>

                    <!-- 5. Talangan & Hasil Settlement -->
                    <div class="bg-slate-50 p-3 sm:p-3.5 rounded-xl border border-slate-200 lg:order-5 min-w-0 break-words">
                        <span class="block text-xs font-bold uppercase text-slate-500 font-head">Talangan Pribadi</span>
                        <span class="block text-sm sm:text-base font-mono font-bold text-amber-800 mt-1">
                            Rp {{ \App\Support\Money::format($cashAdvance->talangan_total) }}
                        </span>
                        <span class="text-xs font-mono text-slate-600 block mt-0.5">
                            Settlement: <strong>Rp {{ \App\Support\Money::format($cashAdvance->settlement_result) }}</strong>
                        </span>
                    </div>
                </div>

                <!-- Settlement Interpretation -->
                <div class="mt-3 text-xs text-slate-700 flex items-center gap-2">
                    <i data-lucide="info" class="w-4 h-4 text-[#2E3087] flex-shrink-0" aria-hidden="true"></i>
                    <span>
                        @if($cashAdvance->settlement_result > 0)
                            Wajib refund <strong class="font-mono">Rp {{ \App\Support\Money::format($cashAdvance->settlement_result) }}</strong> ke rekening kantor setelah proyek selesai.
                        @elseif($cashAdvance->settlement_result < 0)
                            Perusahaan mereimburse talangan <strong class="font-mono">Rp {{ number_format(abs($cashAdvance->settlement_result), 0, ',', '.') }}</strong> ke karyawan.
                        @else
                            Saldo impas (<span class="font-mono font-semibold">Rp 0</span>).
                        @endif
                    </span>
                </div>
            </div>
        </div>

        @if($cashAdvance->status === 'DRAFT' && $cashAdvance->user_id === auth()->id())
            <div class="bg-amber-50 px-4 sm:px-6 py-4 border-t border-amber-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="flex items-center gap-2 text-amber-900">
                    <i data-lucide="file-edit" class="w-4 h-4 text-amber-600 flex-shrink-0"></i>
                    <span class="text-xs font-head font-bold">
                        Status: Draf (belum diajukan)
                    </span>
                </div>
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto">
                    <a href="{{ route('cash-advances.edit', $cashAdvance) }}" class="btn-secondary text-xs py-2 px-4 inline-flex items-center justify-center gap-1.5 rounded-full">
                        <i data-lucide="pencil" class="w-4 h-4 text-slate-600"></i>
                        <span>Edit Draf &amp; RAB</span>
                    </a>
                    <form action="{{ route('cash-advances.submit', $cashAdvance) }}" method="POST" class="inline">
                        @csrf
                        <button type="submit" class="btn-brand text-xs py-2 px-5 w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-full shadow-sm">
                            <i data-lucide="send" class="w-4 h-4"></i>
                            <span>Submit Pengajuan CA</span>
                        </button>
                    </form>
                </div>
            </div>
        @endif

        @if(auth()->user()->isKaryawan())
            {{-- Karyawan: TIDAK MENAMPILKAN BAR "AKSI WORKFLOW" --}}
            {{-- Bila status ACTIVE, tampilkan tombol operasional kas pemohon secara bersih dan nyaman --}}
            @if($cashAdvance->status === 'ACTIVE' && $cashAdvance->user_id === auth()->id())
                <div class="bg-slate-50 px-4 sm:px-6 py-3.5 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-end gap-3">
                    <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2 w-full sm:w-auto">
                        <a href="{{ route('expenses.create', $cashAdvance) }}" class="btn-brand text-xs py-2 px-4 w-full sm:w-auto inline-flex items-center justify-center gap-1.5 shadow-sm active:scale-95 transition">
                            <i data-lucide="camera" class="w-4 h-4"></i>
                            <span>Catat Struk</span>
                        </a>

                        <button type="button" @click="showTopupModal = true" class="btn-secondary text-xs py-2 px-4 w-full sm:w-auto inline-flex items-center justify-center gap-1.5 active:scale-95 transition">
                            <i data-lucide="arrow-up-circle" class="w-4 h-4 text-[#FF3C00]"></i>
                            <span>Ajukan Top-Up</span>
                        </button>

                        <button type="button" @click="showCompleteModal = true" class="btn-dark text-xs py-2 px-4 border border-emerald-500/40 text-emerald-400 hover:bg-emerald-500 hover:text-white transition w-full sm:w-auto inline-flex items-center justify-center gap-1.5 active:scale-95 transition">
                            <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-400"></i>
                            <span>Selesaikan Proyek</span>
                        </button>
                    </div>
                </div>
            @endif
        @else
            <!-- WORKFLOW ACTIONS TOOLBAR (Untuk Atasan / Finance / Direktur / Super Admin) -->
            <div class="bg-[#050A1E] px-4 sm:px-6 py-3.5 border-t border-[#161A2B] flex flex-col md:flex-row md:items-center md:justify-end gap-3 text-white">

                <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2.5 w-full md:w-auto">
                    <!-- 1. PENDING_APPROVAL -->
                    @if($cashAdvance->status === 'PENDING_APPROVAL')
                        @if(auth()->user()->canApproveAtasanCA($cashAdvance))
                            <button @click="showApproveModal = true" class="btn-brand text-xs py-2 px-4 w-full sm:w-auto inline-flex items-center gap-1.5">
                                <i data-lucide="check" class="w-4 h-4"></i>
                                <span>Setujui CA (Tahap 1: Atasan)</span>
                            </button>
                            <button @click="showRejectModal = true" class="btn-dark text-xs py-2 px-4 border border-[#FF3C00]/40 w-full sm:w-auto inline-flex items-center gap-1.5">
                                <i data-lucide="x" class="w-4 h-4 text-[#FF3C00]"></i>
                                <span>Tolak CA</span>
                            </button>
                        @elseif(auth()->user()->canApproveDirekturCA($cashAdvance))
                            <button @click="showApproveModal = true" class="btn-brand text-xs py-2 px-4 w-full sm:w-auto inline-flex items-center gap-1.5">
                                <i data-lucide="check-check" class="w-4 h-4"></i>
                                <span>Setujui Anggaran CA (Direktur)</span>
                            </button>
                            <button @click="showRejectModal = true" class="btn-dark text-xs py-2 px-4 border border-[#FF3C00]/40 w-full sm:w-auto inline-flex items-center gap-1.5">
                                <i data-lucide="x" class="w-4 h-4 text-[#FF3C00]"></i>
                                <span>Tolak CA</span>
                            </button>
                        @elseif($cashAdvance->approved_by)
                            @if(auth()->user()->canDisburseCA($cashAdvance))
                                <button @click="showDisburseModal = true" class="btn-brand text-xs py-2 px-4 w-full sm:w-auto inline-flex items-center gap-1.5 shadow-md">
                                    <i data-lucide="send" class="w-4 h-4"></i>
                                    <span>Kirim Bukti Transfer (Direktur)</span>
                                </button>
                            @endif
                            <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-xs font-head font-medium text-left">
                                <i data-lucide="check-circle" class="w-4 h-4 text-emerald-400 flex-shrink-0" aria-hidden="true"></i>
                                <span>Disetujui Direktur ({{ $cashAdvance->approver->name ?? 'Direktur' }}) &bull; Menunggu Bukti Transfer Direktur</span>
                            </span>
                        @elseif($cashAdvance->atasan_approved_by)
                            <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-sky-500/10 border border-sky-500/30 text-sky-300 text-xs font-head font-medium text-left">
                                <i data-lucide="clock" class="w-4 h-4 text-sky-400 flex-shrink-0" aria-hidden="true"></i>
                                <span>Disetujui Atasan ({{ $cashAdvance->atasanApprover->name ?? 'Atasan' }}) &bull; Menunggu Persetujuan Direktur</span>
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-[6px] bg-amber-500/10 border border-amber-500/30 text-amber-300 text-xs font-head font-medium text-left">
                                <i data-lucide="clock" class="w-4 h-4 text-amber-400 flex-shrink-0" aria-hidden="true"></i>
                                <span>Menunggu Persetujuan {{ $cashAdvance->user->isAtasan() || $cashAdvance->user->isFinance() ? 'Direktur' : 'Atasan (' . ($cashAdvance->atasan->name ?? $cashAdvance->user->manager?->name ?? 'Atasan') . ')' }}</span>
                            </span>
                        @endif
                    @endif

                    <!-- 2. ACTIVE -->
                    @if($cashAdvance->status === 'ACTIVE')
                        <!-- Pemohon Actions (Bila pemohon adalah atasan/finance/direktur itu sendiri) -->
                        @if($cashAdvance->user_id === auth()->id())
                            <a href="{{ route('expenses.create', $cashAdvance) }}" class="btn-brand text-xs py-2 px-4 w-full sm:w-auto inline-flex items-center gap-1.5">
                                <i data-lucide="camera" class="w-4 h-4"></i>
                                <span>Catat Pengeluaran</span>
                            </a>

                            <button @click="showTopupModal = true" class="btn-secondary text-xs py-2 px-4 w-full sm:w-auto inline-flex items-center gap-1.5">
                                <i data-lucide="arrow-up-circle" class="w-4 h-4 text-[#FF3C00]"></i>
                                <span>Ajukan Top-Up Dana</span>
                            </button>

                            <button @click="showCompleteModal = true" class="btn-dark text-xs py-2 px-4 border border-emerald-500/40 text-emerald-400 hover:bg-emerald-500 hover:text-white transition w-full sm:w-auto inline-flex items-center gap-1.5">
                                <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-400"></i>
                                <span>Tandai Proyek Selesai</span>
                            </button>
                        @endif

                        <!-- TOP-UP WORKFLOW ACTIONS -->
                        @php
                            $pendingTopup = $cashAdvance->topUps->whereIn('status', ['PENDING_ATASAN', 'PENDING_FINANCE', 'PENDING_DIREKTUR', 'APPROVED'])->first();
                        @endphp
                        @if($pendingTopup)
                            @if($pendingTopup->status === 'PENDING_ATASAN')
                                @if((auth()->user()->isAtasan() || auth()->user()->isDirektur()) && auth()->id() !== $pendingTopup->user_id)
                                    <form action="{{ route('top-ups.approve-atasan', $pendingTopup) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="btn-brand text-xs py-2 px-4 w-full sm:w-auto inline-flex items-center gap-1.5">
                                            <i data-lucide="check" class="w-4 h-4"></i>
                                            <span>Setujui Top-Up (Rp {{ number_format($pendingTopup->amount, 0, ',', '.') }})</span>
                                        </button>
                                    </form>
                                    <button type="button" @click="showTopupRejectModal = true; topupRejectId = {{ $pendingTopup->id }}; topupRejectAmount = '{{ number_format($pendingTopup->amount, 0, ',', '.') }}'" class="btn-dark text-xs py-2 px-4 border border-[#FF3C00]/40 w-full sm:w-auto inline-flex items-center gap-1.5">
                                        <i data-lucide="x" class="w-4 h-4 text-[#FF3C00]"></i>
                                        <span>Tolak Top-Up</span>
                                    </button>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-blue-500/10 border border-blue-500/30 text-blue-300 text-xs font-head font-medium">
                                        <i data-lucide="clock" class="w-3.5 h-3.5 text-blue-400"></i>
                                        <span>Top-Up Rp {{ number_format($pendingTopup->amount, 0, ',', '.') }} Menunggu Approval Atasan</span>
                                    </span>
                                @endif
                            @elseif($pendingTopup->status === 'PENDING_FINANCE')
                                @if((auth()->user()->isFinance() || auth()->user()->isDirektur()) && auth()->id() !== $pendingTopup->user_id)
                                    <form action="{{ route('top-ups.approve-finance', $pendingTopup) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="btn-brand text-xs py-2 px-4 w-full sm:w-auto inline-flex items-center gap-1.5">
                                            <i data-lucide="check" class="w-4 h-4"></i>
                                            <span>Setujui Top-Up Finance (Rp {{ number_format($pendingTopup->amount, 0, ',', '.') }})</span>
                                        </button>
                                    </form>
                                    <button type="button" @click="showTopupRejectModal = true; topupRejectId = {{ $pendingTopup->id }}; topupRejectAmount = '{{ number_format($pendingTopup->amount, 0, ',', '.') }}'" class="btn-dark text-xs py-2 px-4 border border-[#FF3C00]/40 w-full sm:w-auto inline-flex items-center gap-1.5">
                                        <i data-lucide="x" class="w-4 h-4 text-[#FF3C00]"></i>
                                        <span>Tolak Top-Up</span>
                                    </button>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-purple-500/10 border border-purple-500/30 text-purple-300 text-xs font-head font-medium">
                                        <i data-lucide="clock" class="w-3.5 h-3.5 text-purple-400"></i>
                                        <span>Top-Up Rp {{ number_format($pendingTopup->amount, 0, ',', '.') }} Menunggu Evaluasi Finance</span>
                                    </span>
                                @endif
                            @elseif($pendingTopup->status === 'PENDING_DIREKTUR')
                                @if(auth()->user()->isDirektur() && auth()->id() !== $pendingTopup->user_id)
                                    <form action="{{ route('top-ups.approve-direktur', $pendingTopup) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="btn-brand text-xs py-2 px-4 w-full sm:w-auto inline-flex items-center gap-1.5">
                                            <i data-lucide="check" class="w-4 h-4"></i>
                                            <span>Setujui Top-Up Direktur (Rp {{ number_format($pendingTopup->amount, 0, ',', '.') }})</span>
                                        </button>
                                    </form>
                                    <button type="button" @click="showTopupRejectModal = true; topupRejectId = {{ $pendingTopup->id }}; topupRejectAmount = '{{ number_format($pendingTopup->amount, 0, ',', '.') }}'" class="btn-dark text-xs py-2 px-4 border border-[#FF3C00]/40 w-full sm:w-auto inline-flex items-center gap-1.5">
                                        <i data-lucide="x" class="w-4 h-4 text-[#FF3C00]"></i>
                                        <span>Tolak Top-Up</span>
                                    </button>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-amber-500/10 border border-amber-500/30 text-amber-300 text-xs font-head font-medium">
                                        <i data-lucide="clock" class="w-3.5 h-3.5 text-amber-400"></i>
                                        <span>Top-Up Rp {{ number_format($pendingTopup->amount, 0, ',', '.') }} Menunggu Approval Direktur</span>
                                    </span>
                                @endif
                            @elseif($pendingTopup->status === 'APPROVED')
                                @if(auth()->user()->isFinance() || auth()->user()->isDirektur())
                                    <button type="button" @click="showTopupDisburseModal = true; topupDisburseId = {{ $pendingTopup->id }}; topupDisburseAmount = '{{ number_format($pendingTopup->amount, 0, ',', '.') }}'" class="btn-brand text-xs py-2 px-4 w-full sm:w-auto inline-flex items-center gap-1.5">
                                        <i data-lucide="wallet" class="w-4 h-4"></i>
                                        <span>Cairkan Dana Top-Up (Rp {{ number_format($pendingTopup->amount, 0, ',', '.') }})</span>
                                    </button>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-sky-500/10 border border-sky-500/30 text-sky-300 text-xs font-head font-medium">
                                        <i data-lucide="wallet" class="w-3.5 h-3.5 text-sky-400"></i>
                                        <span>Top-Up Disetujui &bull; Menunggu Pencairan Finance</span>
                                    </span>
                                @endif
                            @endif
                        @endif

                        <!-- Direktur Exception: Unlock Gembok -->
                        @if(auth()->user()->isDirektur())
                            @if(!$cashAdvance->is_unlocked)
                                <button @click="showUnlockModal = true" class="btn-dark text-xs py-2 px-4 border border-[#FF3C00]/40 w-full sm:w-auto inline-flex items-center gap-1.5">
                                    <i data-lucide="unlock" class="w-4 h-4 text-[#FF3C00]"></i>
                                    <span>Buka Gembok Pengecualian</span>
                                </button>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-xs font-head font-medium">
                                    <i data-lucide="unlock" class="w-3.5 h-3.5 text-emerald-400"></i>
                                    <span>Gembok Dibuka (Pengecualian Direktur)</span>
                                </span>
                            @endif
                        @endif

                        <!-- Struk Pending Info for Finance / Direktur -->
                        @if(auth()->user()->canVerifyAndCloseCA($cashAdvance))
                            @php
                                $unverifiedCount = $cashAdvance->expenses->whereIn('verification_status', ['PENDING', 'NEEDS_REVISION'])->count();
                            @endphp
                            @if($unverifiedCount > 0)
                                <a href="#daftar-pengeluaran-struk" class="btn-dark text-xs py-2 px-3.5 border border-amber-500/40 text-amber-300 hover:bg-amber-500 hover:text-slate-900 transition inline-flex items-center gap-1.5">
                                    <i data-lucide="file-check" class="w-4 h-4 text-amber-400"></i>
                                    <span>{{ $unverifiedCount }} Struk Perlu Verifikasi</span>
                                </a>
                            @endif
                        @endif
                    @endif

                    <!-- 3. NEED_SETTLEMENT -->
                    @if($cashAdvance->status === 'NEED_SETTLEMENT')
                        @if($cashAdvance->user_id === auth()->id())
                            <button @click="showRefundModal = true" class="btn-brand text-xs py-2.5 px-5 w-full sm:w-auto inline-flex items-center gap-1.5">
                                <i data-lucide="upload" class="w-4 h-4"></i>
                                <span>Upload Bukti Transfer Refund Sisa Dana</span>
                            </button>
                        @else
                            <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-[6px] bg-amber-500/10 border border-amber-500/30 text-amber-300 text-xs font-head font-medium text-left">
                                <i data-lucide="alert-circle" class="w-4 h-4 text-amber-400 flex-shrink-0" aria-hidden="true"></i>
                                <span>Menunggu Karyawan Mentransfer Refund Sisa Kas (Rp {{ number_format($cashAdvance->current_balance, 0, ',', '.') }})</span>
                            </span>
                        @endif
                    @endif

                    <!-- 4. PENDING_VERIFICATION -->
                    @if($cashAdvance->status === 'PENDING_VERIFICATION')
                        @php
                            $unverifiedCount = $cashAdvance->expenses->whereIn('verification_status', ['PENDING', 'NEEDS_REVISION'])->count();
                        @endphp
                        @if(auth()->user()->canVerifyAndCloseCA($cashAdvance))
                            @if($unverifiedCount > 0)
                                <a href="#daftar-pengeluaran-struk" class="btn-dark text-xs py-2.5 px-4 border border-amber-500/50 text-amber-300 hover:bg-amber-500 hover:text-slate-900 transition inline-flex items-center gap-1.5">
                                    <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-400"></i>
                                    <span>Verifikasi {{ $unverifiedCount }} Struk Sebelum Tutup CA</span>
                                </a>
                            @else
                                <button @click="showCloseModal = true" class="btn-brand text-xs py-2.5 px-5 w-full sm:w-auto inline-flex items-center gap-1.5">
                                    <i data-lucide="check-check" class="w-4 h-4"></i>
                                    <span>Tutup Cash Advance (CLOSED)</span>
                                </button>
                            @endif
                        @endif
                        @if($cashAdvance->user_id === auth()->id())
                            <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-blue-500/10 border border-blue-500/30 text-blue-300 text-xs font-head font-medium">
                                <i data-lucide="clock" class="w-4 h-4 text-blue-400"></i>
                                <span>Menunggu Verifikasi Akhir & Penutupan oleh Finance</span>
                            </span>
                        @elseif(!auth()->user()->canVerifyAndCloseCA($cashAdvance))
                            <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-slate-500/10 border border-slate-500/30 text-slate-300 text-xs font-head font-medium">
                                <i data-lucide="clock" class="w-4 h-4 text-slate-400"></i>
                                <span>Dalam Proses Verifikasi Akhir Finance</span>
                            </span>
                        @endif
                    @endif

                    <!-- 5. CLOSED -->
                    @if($cashAdvance->status === 'CLOSED')
                        <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-emerald-500/15 border border-emerald-500/40 text-emerald-300 text-xs font-head font-bold">
                            <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-400"></i>
                            <span>Cash Advance Ditutup (CLOSED) &bull; Lunas</span>
                        </span>
                    @endif

                    <!-- 6. REJECTED -->
                    @if($cashAdvance->status === 'REJECTED')
                        <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-rose-500/15 border border-rose-500/40 text-rose-300 text-xs font-head font-bold">
                            <i data-lucide="x-circle" class="w-4 h-4 text-rose-400"></i>
                            <span>Pengajuan Ditolak: {{ $cashAdvance->rejection_reason ?: 'Tidak disetujui' }}</span>
                        </span>
                    @endif
                </div>
            </div>
        @endif
    </div>

    <!-- SETTLEMENT NOTICE BANNER IF NEED_SETTLEMENT -->
    @if($cashAdvance->status === 'NEED_SETTLEMENT')
        <div class="bg-amber-50 border border-amber-300 rounded-2xl p-4 sm:p-5 shadow-sm space-y-3" x-data="{ copied: false }">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1">
                    <h3 class="text-sm font-bold text-amber-950">
                        Pengembalian Sisa Dana (Refund)
                    </h3>
                    <p class="text-xs sm:text-sm text-amber-900 leading-relaxed">
                        Transfer sisa kas <strong class="font-mono text-amber-950">Rp {{ number_format($cashAdvance->current_balance, 0, ',', '.') }}</strong> ke rekening kantor maksimal <strong>3 hari kerja</strong>.
                    </p>
                </div>
                @if($cashAdvance->user_id === auth()->id())
                    <button type="button" @click="showRefundModal = true" class="btn-brand text-xs py-2 px-4 w-full sm:w-auto inline-flex items-center justify-center gap-2 shadow-sm active:scale-95 transition flex-shrink-0 font-bold">
                        <i data-lucide="upload" class="w-4 h-4"></i>
                        <span>Upload Bukti Refund</span>
                    </button>
                @endif
            </div>

            <!-- Rekening Bank Kantor Card -->
            <div class="p-3.5 bg-white rounded-xl border border-amber-200 grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <div>
                    <span class="text-slate-600 block text-xs font-semibold">Bank Kantor</span>
                    <span class="font-bold text-slate-900 text-sm">{{ \App\Models\SystemSetting::get('company_bank_name', 'Bank Central Asia (BCA)') }}</span>
                </div>
                <div>
                    <span class="text-slate-600 block text-xs font-semibold">No. Rekening</span>
                    <div class="flex items-center gap-2">
                        <span class="font-mono font-bold text-slate-950 text-base tracking-tight select-all">
                            {{ \App\Models\SystemSetting::get('company_bank_account', '712-888-9900') }}
                        </span>
                        <button type="button" 
                            @click="navigator.clipboard.writeText('{{ preg_replace('/[^0-9]/', '', \App\Models\SystemSetting::get('company_bank_account', '7128889900')) }}'); copied = true; setTimeout(() => copied = false, 2500)"
                            class="inline-flex items-center gap-1 min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition active:scale-95"
                            title="Salin Nomor Rekening">
                            <i data-lucide="copy" class="w-3 h-3" x-show="!copied"></i>
                            <i data-lucide="check" class="w-3 h-3 text-emerald-600" x-show="copied" x-cloak></i>
                            <span x-text="copied ? 'Tersalin!' : 'Salin'">Salin</span>
                        </button>
                    </div>
                </div>
                <div>
                    <span class="text-slate-600 block text-xs font-semibold">Atas Nama</span>
                    <span class="font-bold text-slate-900 text-sm block">
                        {{ \App\Models\SystemSetting::get('company_bank_holder', 'PT TECHNODRIVES INDONESIA') }}
                    </span>
                </div>
            </div>
        </div>
    @endif

    <!-- REFUND PROOF INFO IF UPLOADED -->
    @if($cashAdvance->settlement_refund_proof)
        <div class="bg-purple-50 border border-purple-200 rounded-xl p-4 flex items-center justify-between flex-wrap gap-4">
            <div class="flex items-center space-x-3">
                <div class="w-9 h-9 rounded-lg bg-purple-100 text-purple-700 flex items-center justify-center flex-shrink-0 border border-purple-200">
                    <i data-lucide="file-check" class="w-5 h-5"></i>
                </div>
                <div>
                    <h4 class="text-xs font-bold text-purple-900">Bukti Refund Diunggah</h4>
                    <p class="text-xs text-purple-800">
                        Nominal Transfer: <strong class="font-mono">Rp {{ number_format($cashAdvance->settlement_refund_amount, 0, ',', '.') }}</strong> | Tanggal: {{ $cashAdvance->settlement_transferred_at ? $cashAdvance->settlement_transferred_at->format('d/m/Y') : '-' }}
                    </p>
                    @if($cashAdvance->settlement_notes)
                        <p class="text-xs text-purple-700 italic">"{{ $cashAdvance->settlement_notes }}"</p>
                    @endif
                </div>
            </div>
            <a href="{{ asset('storage/' . $cashAdvance->settlement_refund_proof) }}" target="_blank" class="btn-secondary py-1.5 px-3 text-xs">
                <i data-lucide="eye" class="w-4 h-4"></i>
                <span>Lihat Bukti Refund</span>
            </a>
        </div>
    @endif

    <!-- RINCIAN RAB (RENCANA ANGGARAN BIAYA) BY SISTEM -->
    @if($cashAdvance->items->isNotEmpty())
        @php
            $canEditRab = auth()->user()->canEditRAB($cashAdvance);
            $initialOverallNotes = auth()->user()->isAtasan()
                ? (string) ($cashAdvance->atasan_approval_notes ?? '')
                : (auth()->user()->isDirektur() ? (string) ($cashAdvance->approval_notes ?? '') : '');
            $rabRowsJson = $cashAdvance->items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'item_name' => (string) $item->item_name,
                    'quantity' => (float) $item->quantity,
                    'unit' => (string) $item->unit,
                    'unit_price' => (float) $item->unit_price,
                    'status' => $item->status,
                    'reviewer_notes' => (string) ($item->reviewer_notes ?? ''),
                    'deleted' => false,
                ];
            })->values();
        @endphp
        <div class="card-commerce p-5 sm:p-6 space-y-4"
            @if($canEditRab)
                x-data="rabAutoSaver({
                    url: @js(route('cash-advances.rab.update', $cashAdvance)),
                    deleteBaseUrl: @js(url('/cash-advances/' . $cashAdvance->id . '/rab')),
                    csrf: @js(csrf_token()),
                    rows: @js($rabRowsJson),
                    overallNotes: @js($initialOverallNotes)
                })"
            @endif
        >
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-slate-100 pb-3">
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-retail-ink flex items-center space-x-2 font-head">
                        <i data-lucide="table" class="w-4 h-4 text-[#FF3C00]"></i>
                        <span>Rencana Anggaran Biaya (RAB)</span>
                    </h3>
                </div>
                <div class="flex items-center gap-3">
                    @if($canEditRab)
                        <span class="text-[11px] font-semibold"
                            :class="{
                                'text-amber-700': saveState === 'saving',
                                'text-emerald-700': saveState === 'saved',
                                'text-rose-700': saveState === 'error',
                                'text-slate-600': saveState === 'idle'
                            }"
                            x-text="saveMessage">Auto-save aktif</span>
                    @endif
                </div>
            </div>

            @if($canEditRab)
                <form action="{{ route('cash-advances.rab.update', $cashAdvance) }}" method="POST" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <div class="overflow-x-auto rounded-[15px] border border-slate-200">
                        <table class="w-full text-xs text-left table-technodrives">
                            <thead>
                                <tr>
                                    <th class="py-2.5 px-3 text-center w-10">No</th>
                                    <th class="py-2.5 px-3 w-32">Kategori</th>
                                    <th class="py-2.5 px-3 min-w-[170px]">Uraian / Nama Item</th>
                                    <th class="py-2.5 px-3 text-center w-20">Qty</th>
                                    <th class="py-2.5 px-3 w-24">Satuan</th>
                                    <th class="py-2.5 px-3 text-right w-32">Harga Satuan (Rp)</th>
                                    <th class="py-2.5 px-3 text-right w-32">Jumlah (Rp)</th>
                                    <th class="py-2.5 px-3 text-center w-28">Status</th>
                                    <th class="py-2.5 px-3 min-w-[180px]">Catatan Baris</th>
                                    <th class="py-2.5 px-3 text-center w-12">Hapus</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($cashAdvance->items as $idx => $item)
                                    <tr x-show="!rows[{{ $idx }}].deleted" class="hover:bg-slate-50/70 transition" :class="rows[{{ $idx }}].status === 'REJECTED' ? 'bg-rose-50/30 opacity-75' : ''">
                                        <td class="py-2 px-3 text-center font-mono text-slate-500">{{ $idx + 1 }}</td>
                                        <td class="py-2 px-3 text-slate-700 font-medium whitespace-nowrap">
                                            <span class="badge-retail bg-slate-100 text-slate-700 border-slate-300 text-[11px]">{{ $item->category_label }}</span>
                                        </td>
                                        <td class="py-2 px-2">
                                            <input type="hidden" name="items[{{ $idx }}][id]" value="{{ $item->id }}" :disabled="rows[{{ $idx }}].deleted">
                                            <input type="text" name="items[{{ $idx }}][item_name]"
                                                x-model="rows[{{ $idx }}].item_name"
                                                @input="scheduleSave()"
                                                :disabled="rows[{{ $idx }}].deleted"
                                                required class="w-full border border-slate-200 rounded px-2 py-1 text-xs font-semibold text-slate-900 focus:border-[#FF3C00] focus:ring-2 focus:ring-[#FF3C00]/25">
                                            @if($item->notes)
                                                <div class="text-[10px] text-slate-500 italic px-1 mt-0.5">Pemohon: "{{ $item->notes }}"</div>
                                            @endif
                                            @if($item->original_quantity !== null && ((float)$item->original_quantity !== (float)$item->quantity || (float)$item->original_unit_price !== (float)$item->unit_price))
                                                <div class="text-[10px] text-amber-700 font-mono px-1 mt-0.5">
                                                    Awal: {{ rtrim(rtrim(number_format($item->original_quantity, 2, ',', '.'), '0'), ',') }} {{ $item->unit }} &times; Rp {{ number_format($item->original_unit_price, 0, ',', '.') }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="py-2 px-1.5">
                                            <input type="number" name="items[{{ $idx }}][quantity]"
                                                x-model.number="rows[{{ $idx }}].quantity"
                                                @input="scheduleSave()"
                                                :disabled="rows[{{ $idx }}].deleted"
                                                min="0" step="0.01" required class="w-full border border-slate-200 rounded px-2 py-1 text-xs font-mono text-center focus:border-[#FF3C00] focus:ring-2 focus:ring-[#FF3C00]/25">
                                        </td>
                                        <td class="py-2 px-1.5">
                                            <input type="text" name="items[{{ $idx }}][unit]"
                                                x-model="rows[{{ $idx }}].unit"
                                                @input="scheduleSave()"
                                                :disabled="rows[{{ $idx }}].deleted"
                                                required class="w-full border border-slate-200 rounded px-2 py-1 text-xs focus:border-[#FF3C00] focus:ring-2 focus:ring-[#FF3C00]/25">
                                        </td>
                                        <td class="py-2 px-1.5">
                                            <input type="number" name="items[{{ $idx }}][unit_price]"
                                                x-model.number="rows[{{ $idx }}].unit_price"
                                                @input="scheduleSave()"
                                                :disabled="rows[{{ $idx }}].deleted"
                                                min="0" step="1" required class="w-full border border-slate-200 rounded px-2 py-1 text-xs font-mono text-right focus:border-[#FF3C00] focus:ring-2 focus:ring-[#FF3C00]/25">
                                        </td>
                                        <td class="py-2 px-3 text-right font-mono font-bold text-[#050A1E] whitespace-nowrap"
                                            x-text="formatRupiah(rowSubtotal(rows[{{ $idx }}]))">
                                            Rp {{ number_format($item->subtotal, 0, ',', '.') }}
                                        </td>
                                        <td class="py-2 px-1.5">
                                            <select name="items[{{ $idx }}][status]"
                                                x-model="rows[{{ $idx }}].status"
                                                @change="saveNow()"
                                                :disabled="rows[{{ $idx }}].deleted"
                                                class="w-full border border-slate-200 rounded px-1.5 py-1 text-xs bg-white focus:border-[#FF3C00] focus:ring-2 focus:ring-[#FF3C00]/25">
                                                <option value="PENDING">PENDING</option>
                                                <option value="APPROVED">DISETUJUI</option>
                                                <option value="REJECTED">DITOLAK</option>
                                            </select>
                                        </td>
                                        <td class="py-2 px-1.5">
                                            <input type="text" name="items[{{ $idx }}][reviewer_notes]"
                                                x-model="rows[{{ $idx }}].reviewer_notes"
                                                @input="scheduleSave()"
                                                :disabled="rows[{{ $idx }}].deleted"
                                                class="w-full border border-slate-200 rounded px-2 py-1 text-xs focus:border-[#FF3C00] focus:ring-2 focus:ring-[#FF3C00]/25"
                                                placeholder="Catatan baris...">
                                        </td>
                                        <td class="py-2 px-2 text-center">
                                            <button type="button"
                                                @click="deleteRow({{ $idx }})"
                                                x-show="activeRowCount > 1"
                                                class="min-w-[44px] min-h-[44px] md:min-w-[36px] md:min-h-[36px] inline-flex items-center justify-center p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg border border-rose-200 transition"
                                                title="Hapus baris RAB" aria-label="Hapus baris RAB">
                                                <i data-lucide="trash-2" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-slate-50 font-head font-bold border-t border-slate-200">
                                <tr>
                                    <td colspan="6" class="py-2.5 px-3 text-right uppercase text-xs text-slate-600">
                                        Total RAB Aktif:
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono text-xs text-[#FF3C00] whitespace-nowrap"
                                        x-text="formatRupiah(totalRab)">
                                        Rp {{ number_format($cashAdvance->rab_total, 0, ',', '.') }}
                                    </td>
                                    <td colspan="3"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <!-- Catatan Keseluruhan Atasan / Direktur -->
                    <div class="pt-3 border-t border-slate-200 space-y-2">
                        <label class="block text-xs font-head font-bold text-[#050A1E]">
                            Catatan Revisi RAB ({{ auth()->user()->isAtasan() ? 'Atasan' : 'Direktur' }})
                        </label>
                        <textarea name="overall_notes" x-model="overallNotes" @input="scheduleSave()" rows="2"
                            class="w-full input-commerce text-xs bg-white"
                            placeholder="Catatan penyesuaian RAB atau item yang dihapus..."></textarea>
                        @if(auth()->user()->isDirektur() && $cashAdvance->atasan_approval_notes)
                            <div class="p-2.5 rounded-lg bg-sky-50 border border-sky-200 text-xs text-sky-900">
                                <strong>Catatan Atasan ({{ $cashAdvance->atasanApprover->name ?? 'Atasan' }}):</strong> {{ $cashAdvance->atasan_approval_notes }}
                            </div>
                        @endif
                        <div class="flex justify-end pt-1">
                            <button type="submit" class="btn-primary text-xs py-1.5 px-4 rounded-md inline-flex items-center gap-1.5">
                                <i data-lucide="save" class="w-3.5 h-3.5"></i>
                                <span>Simpan RAB & Catatan</span>
                            </button>
                        </div>
                    </div>
                </form>
            @else
                <!-- Mobile Card List View (md:hidden) -->
                <div class="md:hidden divide-y divide-slate-100 rounded-xl border border-slate-200 overflow-hidden">
                    @foreach($cashAdvance->items as $idx => $item)
                        <div class="p-4 space-y-2.5 {{ $item->status === 'REJECTED' ? 'opacity-50 bg-rose-50/30' : 'bg-white' }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="badge-retail bg-slate-100 text-slate-700 border-slate-300 text-xs">{{ $item->category_label }}</span>
                                <span class="badge-retail text-[10px] font-bold uppercase
                                    {{ $item->status === 'APPROVED' ? 'bg-emerald-50 text-emerald-700 border-emerald-300' : '' }}
                                    {{ $item->status === 'PENDING' ? 'bg-amber-50 text-amber-800 border-amber-300' : '' }}
                                    {{ $item->status === 'REJECTED' ? 'bg-rose-50 text-rose-700 border-rose-300' : '' }}
                                ">
                                    {{ $item->status === 'APPROVED' ? 'DISETUJUI' : ($item->status === 'REJECTED' ? 'DITOLAK' : 'PENDING') }}
                                </span>
                            </div>

                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    <p class="font-bold text-slate-900 text-sm leading-snug">{{ $item->item_name }}</p>
                                    <p class="text-xs font-mono text-slate-500 mt-0.5">
                                        {{ rtrim(rtrim(number_format($item->quantity, 2, ',', '.'), '0'), ',') }} {{ $item->unit }} &times; Rp {{ number_format($item->unit_price, 0, ',', '.') }}
                                    </p>
                                    @if($item->notes)
                                        <p class="text-[11px] text-slate-400 italic mt-0.5">Pemohon: "{{ $item->notes }}"</p>
                                    @endif
                                    @if($item->reviewer_notes)
                                        <p class="text-[11px] text-amber-800 mt-1">Catatan: "{{ $item->reviewer_notes }}"</p>
                                    @endif
                                </div>
                                <div class="text-right flex-shrink-0">
                                    <span class="font-mono font-bold text-base text-slate-900">
                                        Rp {{ number_format($item->subtotal, 0, ',', '.') }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    @endforeach
                    <div class="p-3.5 bg-slate-50 flex items-center justify-between border-t border-slate-200">
                        <span class="text-xs font-head font-bold uppercase text-slate-600">Total RAB Aktif</span>
                        <span class="font-mono font-bold text-sm text-[#FF3C00]">Rp {{ number_format($cashAdvance->rab_total, 0, ',', '.') }}</span>
                    </div>
                </div>

                <!-- Desktop Table View (hidden md:block) -->
                <div class="hidden md:block overflow-x-auto rounded-[15px] border border-slate-200">
                    <table class="w-full text-xs text-left table-technodrives">
                        <thead>
                            <tr>
                                <th class="py-2.5 px-3 text-center w-10">No</th>
                                <th class="py-2.5 px-3 w-36">Kategori</th>
                                <th class="py-2.5 px-3 min-w-[180px]">Uraian / Nama Item</th>
                                <th class="py-2.5 px-3 text-center w-20">Qty</th>
                                <th class="py-2.5 px-3 w-24">Satuan</th>
                                <th class="py-2.5 px-3 text-right w-32">Harga Satuan (Rp)</th>
                                <th class="py-2.5 px-3 text-right w-32">Jumlah (Rp)</th>
                                <th class="py-2.5 px-3 text-center w-24">Status</th>
                                <th class="py-2.5 px-3 min-w-[180px]">Catatan Atasan / Direktur</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($cashAdvance->items as $idx => $item)
                                <tr class="hover:bg-slate-50/70 transition {{ $item->status === 'REJECTED' ? 'opacity-50 bg-rose-50/30' : '' }}">
                                    <td class="py-2.5 px-3 text-center font-mono text-slate-500">{{ $idx + 1 }}</td>
                                    <td class="py-2.5 px-3 whitespace-nowrap">
                                        <span class="badge-retail bg-slate-100 text-slate-700 border-slate-300 text-xs">{{ $item->category_label }}</span>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <div class="font-bold text-slate-800">{{ $item->item_name }}</div>
                                        @if($item->notes)
                                            <div class="text-[11px] text-slate-500 italic">Pemohon: "{{ $item->notes }}"</div>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-3 text-center font-mono">
                                        <span class="font-bold text-slate-900">{{ rtrim(rtrim(number_format($item->quantity, 2, ',', '.'), '0'), ',') }}</span>
                                        @if($item->original_quantity !== null && (float)$item->original_quantity !== (float)$item->quantity)
                                            <span class="block text-[10px] text-slate-400 line-through">
                                                {{ rtrim(rtrim(number_format($item->original_quantity, 2, ',', '.'), '0'), ',') }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-3 text-slate-700">{{ $item->unit }}</td>
                                    <td class="py-2.5 px-3 text-right font-mono">
                                        <span>Rp {{ number_format($item->unit_price, 0, ',', '.') }}</span>
                                        @if($item->original_unit_price !== null && (float)$item->original_unit_price !== (float)$item->unit_price)
                                            <span class="block text-[10px] text-slate-400 line-through">
                                                Rp {{ number_format($item->original_unit_price, 0, ',', '.') }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono font-bold text-retail-ink whitespace-nowrap">
                                        Rp {{ number_format($item->subtotal, 0, ',', '.') }}
                                    </td>
                                    <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                        <span class="badge-retail text-[10px] font-bold uppercase
                                            {{ $item->status === 'APPROVED' ? 'bg-emerald-50 text-emerald-700 border-emerald-300' : '' }}
                                            {{ $item->status === 'PENDING' ? 'bg-amber-50 text-amber-800 border-amber-300' : '' }}
                                            {{ $item->status === 'REJECTED' ? 'bg-rose-50 text-rose-700 border-rose-300' : '' }}
                                        ">
                                            {{ $item->status === 'APPROVED' ? 'DISETUJUI' : ($item->status === 'REJECTED' ? 'DITOLAK' : 'PENDING') }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        @if($item->reviewer_notes)
                                            <span class="text-xs text-slate-700">"{{ $item->reviewer_notes }}"</span>
                                            @if($item->updater)
                                                <span class="block text-[10px] text-amber-800 font-semibold">- {{ $item->updater->name }}</span>
                                            @endif
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="bg-slate-50 font-head font-bold border-t border-slate-200">
                            <tr>
                                <td colspan="6" class="py-2.5 px-3 text-right uppercase text-xs text-slate-600">
                                    Total RAB Aktif:
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono text-xs text-[#FF3C00] whitespace-nowrap">
                                    Rp {{ number_format($cashAdvance->rab_total, 0, ',', '.') }}
                                </td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                @if($cashAdvance->atasan_approval_notes || $cashAdvance->approval_notes)
                    <div class="p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-2 text-xs">
                        @if($cashAdvance->atasan_approval_notes)
                            <div class="p-2.5 rounded-lg bg-sky-50 border border-sky-200 text-sky-900">
                                <strong>Catatan Keseluruhan Atasan ({{ $cashAdvance->atasanApprover->name ?? $cashAdvance->atasan->name ?? 'Atasan' }}):</strong>
                                <p class="mb-0 mt-0.5">{{ $cashAdvance->atasan_approval_notes }}</p>
                            </div>
                        @endif
                        @if($cashAdvance->approval_notes)
                            <div class="p-2.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900">
                                <strong>Catatan Keseluruhan Direktur ({{ $cashAdvance->approver->name ?? 'Direktur' }}):</strong>
                                <p class="mb-0 mt-0.5">{{ $cashAdvance->approval_notes }}</p>
                            </div>
                        @endif
                    </div>
                @endif
            @endif
        </div>
    @endif

    <!-- TOP-UP HISTORY / REQUESTS SECTION -->
    @if($cashAdvance->topUps->isNotEmpty() || $cashAdvance->status === 'ACTIVE')
        <div class="card-commerce p-5 sm:p-6 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-slate-100 pb-3">
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-retail-ink flex items-center space-x-2 font-head">
                        <i data-lucide="arrow-up-circle" class="w-4 h-4 text-[#FF3C00]"></i>
                        <span>Riwayat Top-Up</span>
                    </h3>
                </div>
            </div>

            @if($cashAdvance->topUps->isEmpty())
                <div class="py-10 text-center text-slate-400 text-xs font-body border border-slate-200 rounded-[15px]">
                    <i data-lucide="arrow-up-circle" class="w-7 h-7 mx-auto text-slate-300 mb-2"></i>
                    Belum ada permintaan top-up dana untuk CA ini.
                </div>
            @else
                <!-- Mobile Card List View (md:hidden) -->
                <div class="md:hidden divide-y divide-slate-100 rounded-xl border border-slate-200 overflow-hidden">
                    @foreach($cashAdvance->topUps as $tu)
                        <div class="p-4 space-y-3 bg-white">
                            <!-- Baris 1: Tanggal & Status -->
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-mono font-bold text-slate-500">{{ $tu->created_at->format('d/m/Y H:i') }}</span>
                                <div class="flex items-center gap-1.5 flex-wrap justify-end">
                                    <span class="badge-retail text-xs uppercase font-bold
                                        {{ $tu->status === 'DISBURSED' ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : '' }}
                                        {{ $tu->status === 'APPROVED' ? 'bg-sky-50 text-sky-800 border-sky-300' : '' }}
                                        {{ $tu->status === 'PENDING_ATASAN' ? 'bg-blue-50 text-blue-800 border-blue-300' : '' }}
                                        {{ $tu->status === 'PENDING_FINANCE' ? 'bg-purple-50 text-purple-800 border-purple-300' : '' }}
                                        {{ $tu->status === 'PENDING_DIREKTUR' ? 'bg-amber-50 text-amber-900 border-amber-300' : '' }}
                                        {{ $tu->status === 'REJECTED' ? 'bg-rose-50 text-rose-800 border-rose-300' : '' }}
                                    ">
                                        {{ match($tu->status) {
                                            'DISBURSED' => 'Dicairkan',
                                            'APPROVED' => 'Disetujui',
                                            'PENDING_ATASAN' => 'Menunggu Atasan',
                                            'PENDING_FINANCE' => 'Menunggu Finance',
                                            'PENDING_DIREKTUR' => 'Menunggu Direktur',
                                            'REJECTED' => 'Ditolak',
                                            default => $tu->status,
                                        } }}
                                    </span>
                                    @if($tu->requires_direktur_approval)
                                        <span class="badge-retail bg-rose-50 text-rose-700 border-rose-300 text-xs">Wajib Direktur</span>
                                    @endif
                                </div>
                            </div>

                            <!-- Baris 2: Alasan, Rincian & Nominal -->
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0 flex-1 space-y-1.5">
                                    <p class="font-bold text-slate-900 text-sm leading-snug">{{ $tu->reason }}</p>
                                    @if(!empty($tu->rab_items) && is_array($tu->rab_items))
                                        <div class="space-y-1 pt-1">
                                            @foreach($tu->rab_items as $tuItem)
                                                <div class="text-xs text-slate-600 flex items-center justify-between gap-2 bg-slate-50 px-2.5 py-1 rounded-lg border border-slate-100">
                                                    <span class="truncate">{{ $tuItem['item_name'] ?? '-' }} ({{ rtrim(rtrim(number_format((float)($tuItem['quantity'] ?? 0), 2, ',', '.'), '0'), ',') }} {{ $tuItem['unit'] ?? '' }})</span>
                                                    <span class="font-mono font-semibold text-slate-800 whitespace-nowrap">Rp {{ number_format((float)($tuItem['subtotal'] ?? 0), 0, ',', '.') }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                                <div class="text-right flex-shrink-0">
                                    <span class="font-mono font-bold text-base text-slate-900">
                                        Rp {{ number_format($tu->amount, 0, ',', '.') }}
                                    </span>
                                </div>
                            </div>

                            <!-- Baris 3: Tombol Aksi -->
                            @php
                                $canDirApproveTopup = auth()->user()->isDirektur() && in_array($tu->status, ['PENDING_ATASAN', 'PENDING_FINANCE', 'PENDING_DIREKTUR'], true) && auth()->id() !== $tu->user_id;
                                $canAtasanApproveTopup = auth()->user()->isAtasan() && !auth()->user()->isDirektur() && $tu->status === 'PENDING_ATASAN' && auth()->id() !== $tu->user_id && $tu->user && $tu->user->hasManager(auth()->id());
                                $canFinanceApproveTopup = auth()->user()->isFinance() && !auth()->user()->isDirektur() && $tu->status === 'PENDING_FINANCE' && auth()->id() !== $tu->user_id;
                                $canDisburseTopup = $tu->status === 'APPROVED' && (auth()->user()->isFinance() || auth()->user()->isDirektur());
                                $hasTopupAction = $canDirApproveTopup || $canAtasanApproveTopup || $canFinanceApproveTopup || $canDisburseTopup || $tu->canBeSoftDeletedBy(auth()->user());
                            @endphp
                            @if($hasTopupAction)
                                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 flex-wrap">
                                    @if($canDirApproveTopup)
                                        <form action="{{ route('top-ups.approve-direktur', $tu) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="btn-brand min-h-[44px] text-xs py-2 px-3">Setujui (Direktur)</button>
                                        </form>
                                        <button type="button" @click="showTopupRejectModal = true; topupRejectId = {{ $tu->id }}; topupRejectAmount = '{{ number_format($tu->amount, 0, ',', '.') }}'" class="btn-dark min-h-[44px] text-xs py-2 px-3 border border-[#FF3C00]/40">Tolak</button>
                                    @endif
                                    @if($canAtasanApproveTopup)
                                        <form action="{{ route('top-ups.approve-atasan', $tu) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="btn-brand min-h-[44px] text-xs py-2 px-3">Setujui (Atasan)</button>
                                        </form>
                                        <button type="button" @click="showTopupRejectModal = true; topupRejectId = {{ $tu->id }}; topupRejectAmount = '{{ number_format($tu->amount, 0, ',', '.') }}'" class="btn-dark min-h-[44px] text-xs py-2 px-3 border border-[#FF3C00]/40">Tolak</button>
                                    @endif
                                    @if($canFinanceApproveTopup)
                                        <form action="{{ route('top-ups.approve-finance', $tu) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="btn-brand min-h-[44px] text-xs py-2 px-3">Setujui (Finance)</button>
                                        </form>
                                        <button type="button" @click="showTopupRejectModal = true; topupRejectId = {{ $tu->id }}; topupRejectAmount = '{{ number_format($tu->amount, 0, ',', '.') }}'" class="btn-dark min-h-[44px] text-xs py-2 px-3 border border-[#FF3C00]/40">Tolak</button>
                                    @endif
                                    @if($canDisburseTopup)
                                        <button type="button" @click="showTopupDisburseModal = true; topupDisburseId = {{ $tu->id }}; topupDisburseAmount = '{{ number_format($tu->amount, 0, ',', '.') }}'" class="btn-brand min-h-[44px] text-xs py-2 px-3 whitespace-nowrap">Cairkan Dana Top-Up</button>
                                    @endif
                                    @if($tu->canBeSoftDeletedBy(auth()->user()))
                                        <button type="button" @click="showDeleteTopupModal = true; deleteTopupId = {{ $tu->id }}; deleteTopupAmount = '{{ number_format($tu->amount, 0, ',', '.') }}'" class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center p-2 text-rose-600 hover:bg-rose-50 rounded-lg border border-rose-200 transition" title="Hapus Pengajuan Top-Up" aria-label="Hapus Pengajuan Top-Up">
                                            <i data-lucide="trash-2" class="w-4 h-4" aria-hidden="true"></i>
                                        </button>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                @php
                    $hasAnyTopupAction = $cashAdvance->topUps->contains(function ($tu) {
                        $canDir = auth()->user()->isDirektur() && in_array($tu->status, ['PENDING_ATASAN', 'PENDING_FINANCE', 'PENDING_DIREKTUR'], true) && auth()->id() !== $tu->user_id;
                        $canAtasan = auth()->user()->isAtasan() && !auth()->user()->isDirektur() && $tu->status === 'PENDING_ATASAN' && auth()->id() !== $tu->user_id && $tu->user && $tu->user->hasManager(auth()->id());
                        $canFinance = auth()->user()->isFinance() && !auth()->user()->isDirektur() && $tu->status === 'PENDING_FINANCE' && auth()->id() !== $tu->user_id;
                        $canDisburse = $tu->status === 'APPROVED' && (auth()->user()->isFinance() || auth()->user()->isDirektur());
                        return $canDir || $canAtasan || $canFinance || $canDisburse || $tu->canBeSoftDeletedBy(auth()->user());
                    });
                @endphp

                <!-- Desktop Table View (hidden md:block) -->
                <div class="hidden md:block overflow-x-auto rounded-[15px] border border-slate-200">
                    <table class="w-full text-xs text-left table-technodrives">
                        <thead>
                            <tr>
                                <th class="py-2.5 px-3">Tanggal</th>
                                <th class="py-2.5 px-3">Alasan & Rincian Kebutuhan</th>
                                <th class="py-2.5 px-3 text-right">Nominal</th>
                                <th class="py-2.5 px-3 text-center">Status</th>
                                @if($hasAnyTopupAction)
                                    <th class="py-2.5 px-3 text-center">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($cashAdvance->topUps as $tu)
                                <tr class="hover:bg-slate-50/70 transition">
                                    <!-- Tanggal -->
                                    <td class="py-2.5 px-3 whitespace-nowrap align-top">
                                        <span class="font-mono font-bold text-slate-900 block">{{ $tu->created_at->format('d/m/Y') }}</span>
                                        <span class="text-[11px] font-mono text-slate-400">{{ $tu->created_at->format('H:i') }}</span>
                                    </td>

                                    <!-- Alasan & Rincian Kebutuhan -->
                                    <td class="py-2.5 px-3 max-w-md align-top">
                                        <div class="font-bold text-slate-800">{{ $tu->reason }}</div>
                                        @if(!empty($tu->rab_items) && is_array($tu->rab_items))
                                            <div class="mt-1.5 space-y-1">
                                                @foreach($tu->rab_items as $tuItem)
                                                    <div class="text-[11px] text-slate-600 flex items-center justify-between gap-3 py-0.5">
                                                        <span class="font-medium text-slate-700">
                                                            {{ $tuItem['item_name'] ?? '-' }}
                                                            <span class="text-slate-400 font-mono">({{ rtrim(rtrim(number_format((float)($tuItem['quantity'] ?? 0), 2, ',', '.'), '0'), ',') }} {{ $tuItem['unit'] ?? '' }} &times; Rp {{ number_format((float)($tuItem['unit_price'] ?? 0), 0, ',', '.') }})</span>
                                                        </span>
                                                        <span class="font-mono font-bold text-slate-800 whitespace-nowrap">Rp {{ number_format((float)($tuItem['subtotal'] ?? 0), 0, ',', '.') }}</span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>

                                    <!-- Nominal -->
                                    <td class="py-2.5 px-3 text-right whitespace-nowrap align-top">
                                        <span class="font-mono font-bold text-xs text-retail-ink">
                                            Rp {{ number_format($tu->amount, 0, ',', '.') }}
                                        </span>
                                    </td>

                                    <!-- Status -->
                                    <td class="py-2.5 px-3 text-center whitespace-nowrap align-top">
                                        <div class="flex flex-col items-center gap-1">
                                            <span class="badge-retail text-xs uppercase font-bold
                                                {{ $tu->status === 'DISBURSED' ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : '' }}
                                                {{ $tu->status === 'APPROVED' ? 'bg-sky-50 text-sky-800 border-sky-300' : '' }}
                                                {{ $tu->status === 'PENDING_ATASAN' ? 'bg-blue-50 text-blue-800 border-blue-300' : '' }}
                                                {{ $tu->status === 'PENDING_FINANCE' ? 'bg-purple-50 text-purple-800 border-purple-300' : '' }}
                                                {{ $tu->status === 'PENDING_DIREKTUR' ? 'bg-amber-50 text-amber-900 border-amber-300' : '' }}
                                                {{ $tu->status === 'REJECTED' ? 'bg-rose-50 text-rose-800 border-rose-300' : '' }}
                                            ">
                                                {{ match($tu->status) {
                                            'DISBURSED' => 'Dicairkan',
                                            'APPROVED' => 'Disetujui',
                                            'PENDING_ATASAN' => 'Menunggu Atasan',
                                            'PENDING_FINANCE' => 'Menunggu Finance',
                                            'PENDING_DIREKTUR' => 'Menunggu Direktur',
                                            'REJECTED' => 'Ditolak',
                                            default => $tu->status,
                                        } }}
                                            </span>
                                            @if($tu->requires_direktur_approval)
                                                <span class="badge-retail bg-rose-50 text-rose-700 border-rose-300 text-[11px]">Wajib Direktur</span>
                                            @endif
                                        </div>
                                    </td>

                                    @if($hasAnyTopupAction)
                                    <!-- Aksi -->
                                    <td class="py-2.5 px-3 text-center whitespace-nowrap align-top">
                                        @php
                                            $canDirApproveTopupRow = auth()->user()->isDirektur() && in_array($tu->status, ['PENDING_ATASAN', 'PENDING_FINANCE', 'PENDING_DIREKTUR'], true) && auth()->id() !== $tu->user_id;
                                            $canAtasanApproveTopupRow = auth()->user()->isAtasan() && !auth()->user()->isDirektur() && $tu->status === 'PENDING_ATASAN' && auth()->id() !== $tu->user_id && $tu->user && $tu->user->hasManager(auth()->id());
                                            $canFinanceApproveTopupRow = auth()->user()->isFinance() && !auth()->user()->isDirektur() && $tu->status === 'PENDING_FINANCE' && auth()->id() !== $tu->user_id;
                                        @endphp
                                        <div class="flex items-center justify-center space-x-1.5">
                                            @if($canDirApproveTopupRow)
                                                <form action="{{ route('top-ups.approve-direktur', $tu) }}" method="POST" class="inline">
                                                    @csrf
                                                    <button type="submit" class="btn-brand text-xs py-1 px-3">Setujui (Direktur)</button>
                                                </form>
                                                <button type="button" @click="showTopupRejectModal = true; topupRejectId = {{ $tu->id }}; topupRejectAmount = '{{ number_format($tu->amount, 0, ',', '.') }}'" class="btn-dark text-xs py-1 px-2.5 border border-[#FF3C00]/40">Tolak</button>
                                            @endif

                                            @if($canAtasanApproveTopupRow)
                                                <form action="{{ route('top-ups.approve-atasan', $tu) }}" method="POST" class="inline">
                                                    @csrf
                                                    <button type="submit" class="btn-brand text-xs py-1 px-3">Setujui (Atasan)</button>
                                                </form>
                                                <button type="button" @click="showTopupRejectModal = true; topupRejectId = {{ $tu->id }}; topupRejectAmount = '{{ number_format($tu->amount, 0, ',', '.') }}'" class="btn-dark text-xs py-1 px-2.5 border border-[#FF3C00]/40">Tolak</button>
                                            @endif

                                            @if($canFinanceApproveTopupRow)
                                                <form action="{{ route('top-ups.approve-finance', $tu) }}" method="POST" class="inline">
                                                    @csrf
                                                    <button type="submit" class="btn-brand text-xs py-1 px-3">Setujui (Finance)</button>
                                                </form>
                                                <button type="button" @click="showTopupRejectModal = true; topupRejectId = {{ $tu->id }}; topupRejectAmount = '{{ number_format($tu->amount, 0, ',', '.') }}'" class="btn-dark text-xs py-1 px-2.5 border border-[#FF3C00]/40">Tolak</button>
                                            @endif

                                            @if($tu->status === 'APPROVED' && (auth()->user()->isFinance() || auth()->user()->isDirektur()))
                                                <button type="button" @click="showTopupDisburseModal = true; topupDisburseId = {{ $tu->id }}; topupDisburseAmount = '{{ number_format($tu->amount, 0, ',', '.') }}'" class="btn-brand text-xs py-1 px-3 whitespace-nowrap">Cairkan Dana Top-Up</button>
                                            @endif

                                            @if($tu->canBeSoftDeletedBy(auth()->user()))
                                                <button type="button" @click="showDeleteTopupModal = true; deleteTopupId = {{ $tu->id }}; deleteTopupAmount = '{{ number_format($tu->amount, 0, ',', '.') }}'" class="min-w-[44px] min-h-[44px] md:min-w-[36px] md:min-h-[36px] inline-flex items-center justify-center p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg border border-rose-200 transition" title="Hapus Pengajuan Top-Up" aria-label="Hapus Pengajuan Top-Up">
                                                    <i data-lucide="trash-2" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="bg-slate-50 font-head font-bold border-t border-slate-200">
                            <tr>
                                <td colspan="2" class="py-2.5 px-3 text-right uppercase text-xs text-slate-600">Total Top-Up Dicairkan:</td>
                                <td class="py-2.5 px-3 text-right font-mono text-xs text-[#FF3C00]">
                                    Rp {{ number_format($cashAdvance->topUps->where('status', 'DISBURSED')->sum('amount'), 0, ',', '.') }}
                                </td>
                                <td colspan="{{ $hasAnyTopupAction ? 2 : 1 }}"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </div>
    @endif

    <!-- EXPENSES LIST SECTION (Design.md: Card commerce, 1px border #DDDDDD) -->
    <div class="card-commerce p-5 sm:p-6 space-y-4" id="daftar-pengeluaran-struk">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-slate-100 pb-3">
            <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-retail-ink flex items-center space-x-2 font-head">
                    <i data-lucide="receipt" class="w-4 h-4 text-[#FF3C00]"></i>
                    <span>Daftar Pengeluaran</span>
                </h3>
            </div>
        </div>

        <!-- Mobile Card List View (md:hidden - Tidak perlu geser horizontal) -->
        <div class="md:hidden divide-y divide-slate-100 rounded-xl border border-slate-200 overflow-hidden">
            @forelse($cashAdvance->expenses as $exp)
                <div class="p-4 space-y-3 {{ $exp->verification_status === 'VOID' ? 'opacity-40 bg-slate-50 line-through' : 'bg-white' }}">
                    <!-- Baris 1: Tanggal, Kategori & Status Verifikasi -->
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center space-x-1.5">
                                <span class="font-mono font-bold text-xs text-slate-900">{{ $exp->transaction_date->format('d/m/Y') }}</span>
                            </div>
                            <span class="block mt-0.5 text-xs font-head text-slate-600">
                                {{ $exp->category_label }}
                            </span>
                        </div>

                        <!-- Status Badge -->
                        <div class="text-right flex-shrink-0">
                            <span class="badge-retail text-xs uppercase font-bold
                                {{ $exp->verification_status === 'VALID' ? 'bg-[#16A34A] text-white shadow-sm' : '' }}
                                {{ $exp->verification_status === 'PENDING' ? 'bg-[#FFC704] text-[#050A1E]' : '' }}
                                {{ $exp->verification_status === 'NEEDS_REVISION' ? 'bg-white border-2 border-[#FF3C00] text-[#FF3C00]' : '' }}
                                {{ $exp->verification_status === 'REJECTED' ? 'bg-[#DC2626] text-white shadow-sm' : '' }}
                                {{ $exp->verification_status === 'VOID' ? 'bg-[#F4F4F4] text-[#7A7A7A] border border-[#E1E1E1] line-through' : '' }}
                            ">
                                {{ $exp->verification_status === 'NEEDS_REVISION' ? 'PERLU REVISI' : $exp->verification_status }}
                            </span>
                            @if($exp->verification_notes)
                                <span class="block text-xs text-slate-500 italic mt-0.5 max-w-[140px] truncate" title="{{ $exp->verification_notes }}">
                                    "{{ $exp->verification_notes }}"
                                </span>
                            @endif
                        </div>
                    </div>

                    <!-- Baris 2: Keterangan & Nominal -->
                    <div class="flex items-baseline justify-between gap-3 pt-1 border-t border-slate-50">
                        <div class="min-w-0 flex-1">
                            <h4 class="font-head font-bold text-sm text-slate-900 leading-snug">{{ $exp->description }}</h4>
                            <p class="text-xs text-slate-500 flex items-center space-x-1 mt-0.5 font-body">
                                <i data-lucide="store" class="w-3.5 h-3.5 text-slate-400"></i>
                                <span class="truncate">{{ $exp->vendor_name }}</span>
                                @if($exp->vendor_tax_number)
                                    <span class="font-mono text-slate-400">({{ $exp->vendor_tax_number }})</span>
                                @endif
                            </p>
                            @if($exp->notes)
                                <p class="text-xs text-slate-400 italic mt-0.5">"{{ $exp->notes }}"</p>
                            @endif
                            @if($exp->is_talangan)
                                <span class="inline-block text-xs font-head font-semibold text-amber-900 bg-amber-50 border border-amber-300 rounded px-2 py-0.5 mt-1">
                                    TALANGAN: {{ $exp->talangan_emergency_reason }}
                                </span>
                            @endif
                        </div>

                        <!-- Nominal -->
                        <div class="text-right flex-shrink-0">
                            <span class="font-mono font-bold text-base {{ $exp->is_talangan ? 'text-amber-800' : 'text-slate-900' }}">
                                Rp {{ \App\Support\Money::format($exp->amount) }}
                            </span>
                            @if($exp->is_talangan)
                                <span class="block text-xs text-amber-700 font-mono">(Talangan Pribadi)</span>
                            @endif
                        </div>
                    </div>

                    <!-- Baris 3: Struk Bukti & Tombol Aksi -->
                    <div class="flex items-center justify-between pt-2 border-t border-slate-100 flex-wrap gap-2">
                        <!-- Struk Thumbnail / Link -->
                        <div class="flex items-center space-x-2">
                            <span class="text-xs font-head font-bold uppercase text-slate-400">Bukti:</span>
                            @if($exp->is_lost_receipt)
                                <span class="badge-retail bg-amber-50 text-amber-900 border-amber-300 text-xs py-0.5 px-2">
                                    Tanpa Struk Fisik
                                </span>
                                @if($exp->lost_receipt_statement_file)
                                    <a href="{{ asset('storage/' . $exp->lost_receipt_statement_file) }}" target="_blank" class="inline-flex items-center py-2 px-1 text-xs text-[#FF3C00] hover:text-[#e03500] font-bold font-head">
                                        Pernyataan
                                    </a>
                                @endif
                                @if(!$exp->lost_receipt_approved_by && (auth()->user()->isAtasan() || auth()->user()->isDirektur()) && auth()->id() !== $exp->user_id)
                                    <form action="{{ route('expenses.approve-lost-receipt', $exp) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center py-2 px-1 text-xs text-sky-700 hover:text-sky-900 font-bold">
                                            Acc Pernyataan
                                        </button>
                                    </form>
                                @endif
                            @else
                                <div class="flex items-center gap-2">
                                    @forelse($exp->attachments as $att)
                                        <a href="{{ $att->url }}" target="_blank" class="h-11 w-11 rounded-lg border border-slate-200 overflow-hidden hover:border-[#FF3C00] transition flex items-center justify-center bg-slate-50 flex-shrink-0" title="{{ $att->file_name }}">
                                            @if(in_array(strtolower($att->file_type), ['jpg', 'jpeg', 'png', 'webp']))
                                                <img src="{{ $att->url }}" alt="Struk" class="w-full h-full object-cover">
                                            @else
                                                <i data-lucide="file-text" class="w-4 h-4 text-slate-500"></i>
                                            @endif
                                        </a>
                                    @empty
                                        <span class="text-slate-400 text-xs font-mono">-</span>
                                    @endforelse
                                </div>
                            @endif
                        </div>

                        <!-- Aksi (Mobile Touch Targets >= 44px) -->
                        <div class="flex items-center gap-2">
                            @if($exp->user_id === auth()->id() && in_array($exp->verification_status, ['PENDING', 'NEEDS_REVISION']) && $cashAdvance->status === 'ACTIVE')
                                <a href="{{ route('expenses.edit', $exp) }}" class="btn-secondary min-h-[44px] py-2 px-3 text-xs" title="Edit Transaksi">
                                    <i data-lucide="pencil" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                    <span>Edit</span>
                                </a>
                            @endif

                            @if(auth()->user()->canVerifyAndCloseCA($cashAdvance) && in_array($exp->verification_status, ['PENDING', 'NEEDS_REVISION']))
                                <button type="button" @click="showVerifyModal = true; verifyExpenseId = {{ $exp->id }}; verifyExpenseDesc = {{ \Illuminate\Support\Js::from($exp->description) }}" 
                                        class="btn-cyan min-w-[44px] min-h-[44px] p-2 rounded-lg shadow-sm inline-flex items-center justify-center"
                                        title="Verifikasi Transaksi" aria-label="Verifikasi Transaksi">
                                    <i data-lucide="check" class="w-4 h-4" aria-hidden="true"></i>
                                </button>
                            @endif

                            @if((auth()->user()->isFinance() || auth()->user()->isDirektur()) && $exp->verification_status !== 'VOID')
                                <button type="button" @click="showVoidModal = true; voidExpenseId = {{ $exp->id }}; voidExpenseDesc = {{ \Illuminate\Support\Js::from($exp->description) }}" 
                                        class="min-w-[44px] min-h-[44px] p-2 text-rose-600 hover:bg-rose-50 rounded-lg border border-rose-200 transition inline-flex items-center justify-center" 
                                        title="VOID Transaksi" aria-label="VOID Transaksi">
                                    <i data-lucide="ban" class="w-4 h-4" aria-hidden="true"></i>
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="py-10 text-center text-slate-600 text-xs font-body">
                    <i data-lucide="receipt" class="w-7 h-7 mx-auto text-slate-300 mb-2"></i>
                    Belum ada pengeluaran tercatat untuk Cash Advance ini.
                </div>
            @endforelse
        </div>

        @php
            $hasAnyExpenseAction = $cashAdvance->expenses->contains(function ($exp) use ($cashAdvance) {
                $canEdit = $exp->user_id === auth()->id()
                    && in_array($exp->verification_status, ['PENDING', 'NEEDS_REVISION'])
                    && $cashAdvance->status === 'ACTIVE';
                $canVerify = auth()->user()->canVerifyAndCloseCA($cashAdvance)
                    && in_array($exp->verification_status, ['PENDING', 'NEEDS_REVISION']);
                $canVoid = (auth()->user()->isFinance() || auth()->user()->isDirektur())
                    && $exp->verification_status !== 'VOID';
                return $canEdit || $canVerify || $canVoid;
            });
        @endphp

        <!-- Desktop Table View (hidden md:block) -->
        <div class="hidden md:block overflow-x-auto rounded-[15px] border border-slate-200">
            <table class="w-full text-xs text-left table-technodrives">
                <thead>
                    <tr>
                        <th class="py-2.5 px-3">Tanggal</th>
                        <th class="py-2.5 px-3">Keterangan, Vendor & Kategori</th>
                        <th class="py-2.5 px-3 text-right">Nominal</th>
                        <th class="py-2.5 px-3 text-center">Struk</th>
                        <th class="py-2.5 px-3 text-center">Status Verifikasi</th>
                        @if($hasAnyExpenseAction)
                            <th class="py-2.5 px-3 text-center">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($cashAdvance->expenses as $exp)
                        <tr class="hover:bg-slate-50/70 transition {{ $exp->verification_status === 'VOID' ? 'opacity-40 bg-slate-50 line-through' : '' }}">
                            <!-- Tanggal -->
                            <td class="py-2.5 px-3 whitespace-nowrap">
                                <span class="font-mono font-bold text-slate-900 block">{{ $exp->transaction_date->format('d/m/Y') }}</span>
                            </td>

                            <!-- Keterangan, Vendor & Kategori -->
                            <td class="py-2.5 px-3 max-w-xs">
                                <div class="font-bold text-slate-800">{{ $exp->description }}</div>
                                <div class="text-xs text-slate-500 flex items-center space-x-1 mt-0.5">
                                    <i data-lucide="store" class="w-3 h-3 text-slate-400"></i>
                                    <span>{{ $exp->vendor_name }}</span>
                                    @if($exp->vendor_tax_number)
                                        <span class="font-mono text-slate-400">({{ $exp->vendor_tax_number }})</span>
                                    @endif
                                </div>
                                <div class="mt-0.5 text-xs text-slate-600">
                                    {{ $exp->category_label }}
                                </div>
                                @if($exp->notes)
                                    <div class="text-xs text-slate-400 italic mt-0.5">"{{ $exp->notes }}"</div>
                                @endif
                                @if($exp->is_talangan)
                                    <span class="badge-retail bg-amber-50 text-amber-900 border-amber-300 text-xs mt-1">
                                        TALANGAN: {{ $exp->talangan_emergency_reason }}
                                    </span>
                                @endif
                            </td>

                            <!-- Nominal -->
                            <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                <span class="font-mono font-bold text-xs {{ $exp->is_talangan ? 'text-amber-800' : 'text-retail-ink' }}">
                                    Rp {{ \App\Support\Money::format($exp->amount) }}
                                </span>
                                @if($exp->is_talangan)
                                    <span class="block text-xs text-amber-700 font-semibold font-mono">(Talangan Pribadi)</span>
                                @endif
                            </td>

                            <!-- Foto Struk -->
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                @if($exp->is_lost_receipt)
                                    <div class="space-y-1">
                                        <span class="badge-retail bg-amber-50 text-amber-900 border-amber-300 text-xs">
                                            Tanpa Struk Fisik
                                        </span>
                                        @if($exp->lost_receipt_statement_file)
                                            <a href="{{ asset('storage/' . $exp->lost_receipt_statement_file) }}" target="_blank" class="block text-xs text-[#050A1E] hover:text-[#FF3C00] font-semibold">
                                                Lihat Pernyataan
                                            </a>
                                        @endif
                                        @if(!$exp->lost_receipt_approved_by && (auth()->user()->isAtasan() || auth()->user()->isDirektur()))
                                            <form action="{{ route('expenses.approve-lost-receipt', $exp) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="text-xs text-sky-700 hover:text-sky-900 font-bold">
                                                    Acc Pernyataan
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @else
                                    <div class="flex items-center justify-center space-x-1.5">
                                        @forelse($exp->attachments as $att)
                                            <a href="{{ $att->url }}" target="_blank" class="w-8 h-8 rounded-lg border border-slate-200 overflow-hidden hover:border-retail-orange transition flex items-center justify-center bg-slate-50 flex-shrink-0" title="{{ $att->file_name }}">
                                                @if(in_array(strtolower($att->file_type), ['jpg', 'jpeg', 'png', 'webp']))
                                                    <img src="{{ $att->url }}" alt="Struk" class="w-full h-full object-cover" onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden')">
                                                    <div class="hidden w-full h-full bg-slate-100 flex items-center justify-center text-slate-400">
                                                        <i data-lucide="image" class="w-3.5 h-3.5"></i>
                                                    </div>
                                                @else
                                                    <i data-lucide="file-text" class="w-4 h-4 text-slate-500"></i>
                                                @endif
                                            </a>
                                        @empty
                                            <span class="text-slate-400 text-xs font-mono">-</span>
                                        @endforelse
                                    </div>
                                @endif
                            </td>

                            <!-- Status Verifikasi -->
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <span class="badge-retail text-xs uppercase font-bold
                                    {{ $exp->verification_status === 'VALID' ? 'bg-[#16A34A] text-white shadow-sm' : '' }}
                                    {{ $exp->verification_status === 'PENDING' ? 'bg-[#FFC704] text-[#050A1E]' : '' }}
                                    {{ $exp->verification_status === 'NEEDS_REVISION' ? 'bg-white border-2 border-[#FF3C00] text-[#FF3C00]' : '' }}
                                    {{ $exp->verification_status === 'REJECTED' ? 'bg-[#DC2626] text-white shadow-sm' : '' }}
                                    {{ $exp->verification_status === 'VOID' ? 'bg-[#F4F4F4] text-[#7A7A7A] border border-[#E1E1E1] line-through' : '' }}
                                ">
                                    {{ $exp->verification_status === 'NEEDS_REVISION' ? 'PERLU REVISI' : $exp->verification_status }}
                                </span>
                                @if($exp->verification_notes)
                                    <span class="block text-xs text-slate-500 italic mt-0.5 max-w-[150px] truncate" title="{{ $exp->verification_notes }}">
                                        "{{ $exp->verification_notes }}"
                                    </span>
                                @endif
                            </td>

                            @if($hasAnyExpenseAction)
                            <!-- Aksi -->
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <div class="flex items-center justify-center space-x-1.5">
                                    <!-- Edit for Karyawan before Valid/Void -->
                                    @if($exp->user_id === auth()->id() && in_array($exp->verification_status, ['PENDING', 'NEEDS_REVISION']) && $cashAdvance->status === 'ACTIVE')
                                        <a href="{{ route('expenses.edit', $exp) }}" class="min-w-[44px] min-h-[44px] md:min-w-[36px] md:min-h-[36px] inline-flex items-center justify-center p-1.5 text-retail-ink hover:text-retail-orange transition" title="Edit Transaksi" aria-label="Edit Transaksi">
                                            <i data-lucide="pencil" class="w-4 h-4" aria-hidden="true"></i>
                                        </a>
                                    @endif

                                    <!-- Verifikasi Finance / Direktur -->
                                    @if(auth()->user()->canVerifyAndCloseCA($cashAdvance) && in_array($exp->verification_status, ['PENDING', 'NEEDS_REVISION']))
                                        <button type="button" @click="showVerifyModal = true; verifyExpenseId = {{ $exp->id }}; verifyExpenseDesc = {{ \Illuminate\Support\Js::from($exp->description) }}" 
                                                class="btn-cyan min-w-[44px] min-h-[44px] md:min-w-[36px] md:min-h-[36px] p-1.5 rounded-lg shadow-sm inline-flex items-center justify-center"
                                                title="Verifikasi Transaksi" aria-label="Verifikasi Transaksi">
                                            <i data-lucide="check" class="w-4 h-4" aria-hidden="true"></i>
                                        </button>
                                    @endif

                                    <!-- Void by Finance -->
                                    @if((auth()->user()->isFinance() || auth()->user()->isDirektur()) && $exp->verification_status !== 'VOID')
                                        <button type="button" @click="showVoidModal = true; voidExpenseId = {{ $exp->id }}; voidExpenseDesc = {{ \Illuminate\Support\Js::from($exp->description) }}" class="min-w-[44px] min-h-[44px] md:min-w-[36px] md:min-h-[36px] inline-flex items-center justify-center p-1.5 text-rose-600 hover:text-rose-800 transition" title="VOID Transaksi" aria-label="VOID Transaksi">
                                            <i data-lucide="ban" class="w-4 h-4" aria-hidden="true"></i>
                                        </button>
                                    @endif
                                </div>
                            </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $hasAnyExpenseAction ? 6 : 5 }}" class="py-10 text-center text-slate-600 text-xs">
                                <i data-lucide="receipt" class="w-6 h-6 mx-auto text-slate-300 mb-1.5"></i>
                                Belum ada pengeluaran tercatat untuk Cash Advance ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot class="bg-slate-50 font-head font-bold border-t border-slate-200">
                    <tr>
                        <td colspan="2" class="py-2.5 px-3 text-right uppercase text-xs text-slate-600">Total Pengeluaran:</td>
                        <td class="py-2.5 px-3 text-right font-mono text-xs text-[#FF3C00]">
                            Rp {{ number_format($cashAdvance->expenses->where('verification_status', '!=', 'VOID')->sum('amount'), 0, ',', '.') }}
                        </td>
                        <td colspan="{{ $hasAnyExpenseAction ? 3 : 2 }}"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- ==================== MODALS SECTION (Design.md: Rounded 6px, Border 1px #DDDDDD, Primary #FF9900) ==================== -->

    <!-- Modal 1: Approve CA (Atasan / Direktur) -->
    <div x-show="showApproveModal" x-cloak 
        @keydown.escape.window="showApproveModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-retail-darkInk/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showApproveModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 class="text-base font-bold text-retail-ink mb-1">
                {{ auth()->user()->canApproveAtasanCA($cashAdvance) ? 'Setujui Cash Advance (Tahap 1: Atasan)' : 'Setujui Anggaran CA (Tahap 2: Direktur)' }}
            </h3>
            <p class="text-xs font-mono text-slate-500 mb-4">{{ $cashAdvance->ca_number }} &bull; {{ $cashAdvance->project_name }}</p>

            <form action="{{ route('cash-advances.approve', $cashAdvance) }}" method="POST" class="space-y-4">
                @csrf
                @if($cashAdvance->items->isNotEmpty())
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                        <span class="block text-[11px] font-bold text-slate-500 uppercase">Total Akumulasi RAB yang Disetujui</span>
                        <span class="block text-lg font-mono font-black text-[#FF3C00] mt-0.5">
                            Rp {{ number_format($cashAdvance->rab_total, 0, ',', '.') }}
                        </span>
                        <span class="block text-[11px] text-slate-500 mt-1">
                            Nominal mengikuti total RAB. Ubah item di tabel RAB jika perlu penyesuaian.
                        </span>
                    </div>
                @else
                    <div>
                        <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Nominal Disetujui (Rp) <span class="text-rose-500">*</span></label>
                        <input type="number" name="approved_amount" value="{{ old('approved_amount', (int)($cashAdvance->approved_amount ?: $cashAdvance->requested_amount)) }}" required min="1000" step="1"
                            class="w-full input-commerce font-mono font-bold text-slate-900">
                    </div>
                @endif
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Catatan Persetujuan (Opsional)</label>
                    <textarea name="approval_notes" rows="3" class="w-full input-commerce" placeholder="Contoh: Disetujui sesuai penyesuaian RAB."></textarea>
                </div>
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showApproveModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-primary text-xs py-1.5 px-3.5">Konfirmasi Persetujuan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: Reject CA -->
    <div x-show="showRejectModal" x-cloak 
        @keydown.escape.window="showRejectModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-retail-darkInk/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showRejectModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 class="text-base font-bold text-rose-700 mb-1">Tolak Cash Advance</h3>
            <p class="text-xs text-slate-500 mb-4">Pengajuan akan dibatalkan dan gembok pemohon dibuka kembali.</p>

            <form action="{{ route('cash-advances.reject', $cashAdvance) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Alasan Penolakan <span class="text-rose-500">*</span></label>
                    <textarea name="rejection_reason" rows="3" required class="w-full input-commerce" placeholder="Jelaskan alasan penolakan..."></textarea>
                </div>
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showRejectModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-danger text-xs py-1.5 px-3.5">Tolak Pengajuan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 3: Disburse CA (Finance) -->
    <div x-show="showDisburseModal" x-cloak 
        @keydown.escape.window="showDisburseModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-retail-darkInk/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showDisburseModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 class="text-base font-bold text-retail-ink mb-1">Kirim Bukti Transfer Pencairan (Direktur)</h3>
            <p class="text-xs text-slate-500 mb-4">Mencairkan dana sebesar <strong class="font-mono text-retail-ink">Rp {{ number_format($cashAdvance->approved_amount, 0, ',', '.') }}</strong>. Bukti transfer akan dikirimkan ke Karyawan dan Atasannya.</p>

            <form action="{{ route('cash-advances.disburse', $cashAdvance) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Tanggal Transfer <span class="text-rose-500">*</span></label>
                    <input type="date" name="disbursed_at" value="{{ date('Y-m-d') }}" max="{{ date('Y-m-d') }}" required
                        class="w-full input-commerce font-mono">
                </div>
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">No. Referensi Transfer <span class="text-rose-500">*</span></label>
                    <input type="text" name="disbursement_ref" required placeholder="Contoh: TRF-BCA-992102"
                        class="w-full input-commerce font-mono">
                </div>
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Upload Bukti Transfer (JPG, PNG, PDF) <span class="text-rose-500">*</span></label>
                    <input type="file" name="disbursement_proof" required accept="image/*,application/pdf"
                        class="w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-slate-200 file:text-retail-ink hover:file:bg-slate-300 cursor-pointer">
                </div>
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Catatan Tambahan</label>
                    <textarea name="disbursement_notes" rows="2" class="w-full input-commerce"></textarea>
                </div>
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showDisburseModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-primary text-xs py-1.5 px-3.5">Kirim Bukti Transfer</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 4: Mark Project Completed -->
    <div x-show="showCompleteModal" x-cloak 
        @keydown.escape.window="showCompleteModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-retail-darkInk/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showCompleteModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 class="text-base font-bold text-retail-ink mb-1">Tandai Proyek Selesai</h3>
            <p class="text-xs text-slate-600 mb-4 leading-relaxed">
                Pastikan semua pekerjaan sudah selesai. Sisa saldo saat ini: <strong class="font-mono">Rp {{ number_format($cashAdvance->current_balance, 0, ',', '.') }}</strong>.
                @if($cashAdvance->current_balance > 0)
                    Status akan berubah menjadi <strong>NEED_SETTLEMENT</strong> dan sisa kas harus dikembalikan ke rekening kantor.
                @else
                    Status akan berubah menjadi <strong>PENDING_VERIFICATION</strong> untuk verifikasi akhir Finance.
                @endif
            </p>

            <form action="{{ route('cash-advances.complete-project', $cashAdvance) }}" method="POST">
                @csrf
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showCompleteModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-success text-xs py-1.5 px-3.5">
                        <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                        <span>Ya, Selesaikan Proyek</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 5: Submit Refund Proof (Upload Transfer Sisa Dana) -->
    <div x-show="showRefundModal" x-cloak 
        @keydown.escape.window="showRefundModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-retail-darkInk/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showRefundModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 class="text-base font-bold text-retail-ink mb-1">Upload Bukti Transfer Refund</h3>
            <p class="text-xs text-slate-500 mb-4">Kembalikan sisa saldo ke rekening PT Technodrives Indonesia.</p>

            <form action="{{ route('cash-advances.submit-refund', $cashAdvance) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Nominal Yang Ditransfer (Rp) <span class="text-rose-500">*</span></label>
                    <input type="number" name="settlement_refund_amount" value="{{ (int)$cashAdvance->current_balance }}" required min="1" step="1"
                        class="w-full input-commerce font-mono font-bold text-slate-900">
                </div>
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Tanggal Transfer <span class="text-rose-500">*</span></label>
                    <input type="date" name="settlement_transferred_at" value="{{ date('Y-m-d') }}" max="{{ date('Y-m-d') }}" required
                        class="w-full input-commerce font-mono">
                </div>
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Bukti Transfer (JPG, PNG, PDF) <span class="text-rose-500">*</span></label>
                    <input type="file" name="settlement_refund_proof" required accept="image/*,application/pdf"
                        class="w-full text-xs text-slate-500 file:mr-3 file:py-2.5 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-slate-200 file:text-retail-ink hover:file:bg-slate-300 cursor-pointer">
                </div>
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Catatan</label>
                    <textarea name="settlement_notes" rows="2" class="w-full input-commerce"></textarea>
                </div>
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showRefundModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-primary text-xs py-1.5 px-3.5">Kirim Bukti Refund</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 6: Close CA (CLOSED) -->
    <div x-show="showCloseModal" x-cloak 
        @keydown.escape.window="showCloseModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-retail-darkInk/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showCloseModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 class="text-base font-bold text-retail-ink mb-1">Tutup Cash Advance (CLOSED)</h3>
            <p class="text-xs text-slate-600 mb-4 leading-relaxed">
                Semua transaksi akan dikunci permanen dan karyawan bisa mengajukan CA baru lagi. Pastikan seluruh struk sudah diperiksa.
            </p>

            <form action="{{ route('cash-advances.close', $cashAdvance) }}" method="POST">
                @csrf
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showCloseModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-primary text-xs py-1.5 px-3.5" style="background-color: #7E22CE; border-color: #6B21A8; color: #FFFFFF;">Konfirmasi Penutupan CA (CLOSED)</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 7: Direktur Override Gembok -->
    <div x-show="showUnlockModal" x-cloak 
        @keydown.escape.window="showUnlockModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-retail-darkInk/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showUnlockModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 class="text-base font-bold text-retail-ink mb-1">Buka Gembok Pengajuan (Pengecualian Direktur)</h3>
            <p class="text-xs text-slate-500 mb-4">Izin pengecualian hanya dari Direktur dan tercatat di audit log.</p>

            <form action="{{ route('cash-advances.unlock-gembok', $cashAdvance) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Alasan Pengecualian Tertulis <span class="text-rose-500">*</span></label>
                    <textarea name="unlock_reason" rows="3" required class="w-full input-commerce" placeholder="Contoh: Kebutuhan darurat proyek baru PLN sebelum audit proyek sebelumnya selesai."></textarea>
                </div>
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showUnlockModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-primary text-xs py-1.5 px-3.5" style="background-color: #D97706; border-color: #B45309; color: #FFFFFF;">Buka Gembok</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 8: Request Top-Up -->
    <div x-show="showTopupModal" x-cloak 
        @keydown.escape.window="showTopupModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-retail-darkInk/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showTopupModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-4xl w-full p-5 sm:p-6 shadow-lg max-h-[90vh] overflow-y-auto"
            x-data="{
                rabItems: [{ category: 'material', item_name: '', quantity: 1, unit: 'unit', unit_price: '' }],
                addRabItem() {
                    this.rabItems.push({ category: 'material', item_name: '', quantity: 1, unit: 'unit', unit_price: '' });
                },
                removeRabItem(idx) {
                    if (this.rabItems.length > 1) {
                        this.rabItems.splice(idx, 1);
                    }
                },
                itemSubtotal(item) {
                    const q = parseFloat(item.quantity) || 0;
                    const p = parseFloat(item.unit_price) || 0;
                    return Math.round(q * p * 100) / 100;
                },
                get totalRab() {
                    return this.rabItems.reduce((sum, item) => sum + this.itemSubtotal(item), 0);
                },
                formatRp(val) {
                    return 'Rp ' + Math.round(val || 0).toLocaleString('id-ID');
                }
            }">
            <h3 class="text-base font-bold text-retail-ink mb-1">Pengajuan Top-Up Dana CA (Rincian RAB)</h3>
            <p class="text-xs text-slate-500 mb-4">Isi rincian kebutuhan RAB tambahan. Tambahan dana akan dievaluasi oleh Atasan dan Finance.</p>

            <form action="{{ route('top-ups.store', $cashAdvance) }}" method="POST" class="space-y-4">
                @csrf
                <input type="hidden" name="amount" :value="totalRab">

                <div class="space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="block text-xs font-bold text-retail-ink uppercase mb-0">
                            Rincian RAB Tambahan <span class="text-rose-500">*</span>
                        </label>
                        <button type="button" @click="addRabItem()" class="btn-dark btn-sm px-3 py-1.5 text-xs rounded-full">
                            Tambah Baris Baru
                        </button>
                    </div>

                    <div class="border border-slate-200 rounded-xl overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs table-technodrives min-w-[680px]">
                                <thead>
                                    <tr>
                                        <th class="px-2.5 py-2 w-40">Kategori</th>
                                        <th class="px-2.5 py-2">Nama Kebutuhan</th>
                                        <th class="px-2.5 py-2 w-20 text-center">Qty</th>
                                        <th class="px-2.5 py-2 w-24">Satuan</th>
                                        <th class="px-2.5 py-2 w-36 text-right">Harga Satuan (Rp)</th>
                                        <th class="px-2.5 py-2 w-32 text-right">Subtotal</th>
                                        <th class="px-2.5 py-2 w-12 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    <template x-for="(item, idx) in rabItems" :key="idx">
                                        <tr>
                                            <td class="px-2.5 py-2 align-top">
                                                <select :name="'items[' + idx + '][category]'" x-model="item.category" required class="w-full input-commerce text-xs py-1.5">
                                                    <option value="material">Material &amp; Perlengkapan</option>
                                                    <option value="transport">Transportasi &amp; Bensin</option>
                                                    <option value="sewa_alat">Sewa Alat &amp; Kendaraan</option>
                                                    <option value="konsumsi">Konsumsi &amp; Makan</option>
                                                    <option value="lainnya">Lain-lain</option>
                                                </select>
                                            </td>
                                            <td class="px-2.5 py-2 align-top">
                                                <input type="text" :name="'items[' + idx + '][item_name]'" x-model="item.item_name" required
                                                    class="w-full input-commerce text-xs py-1.5"
                                                    placeholder="Contoh: Air mineral galon / Kabel NYM">
                                            </td>
                                            <td class="px-2.5 py-2 align-top">
                                                <input type="number" :name="'items[' + idx + '][quantity]'" x-model="item.quantity" required min="0.01" step="any"
                                                    class="w-full input-commerce text-xs py-1.5 text-center font-mono">
                                            </td>
                                            <td class="px-2.5 py-2 align-top">
                                                <input type="text" :name="'items[' + idx + '][unit]'" x-model="item.unit" required
                                                    class="w-full input-commerce text-xs py-1.5" placeholder="unit">
                                            </td>
                                            <td class="px-2.5 py-2 align-top">
                                                <input type="number" :name="'items[' + idx + '][unit_price]'" x-model="item.unit_price" required min="0" step="1"
                                                    class="w-full input-commerce text-xs py-1.5 text-right font-mono" placeholder="0">
                                            </td>
                                            <td class="px-2.5 py-2 align-middle text-right font-mono font-bold text-[#050A1E] whitespace-nowrap" x-text="formatRp(itemSubtotal(item))"></td>
                                            <td class="px-2.5 py-2 align-middle text-center">
                                                <button type="button" @click="removeRabItem(idx)" :disabled="rabItems.length <= 1"
                                                    class="inline-flex items-center justify-center w-11 h-11 sm:w-8 sm:h-8 rounded-lg text-rose-600 hover:bg-rose-50 disabled:opacity-30 disabled:cursor-not-allowed transition"
                                                    title="Hapus Baris" aria-label="Hapus Baris">
                                                    <span aria-hidden="true">&times;</span>
                                                </button>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                                <tfoot class="bg-slate-50 border-t border-slate-200">
                                    <tr>
                                        <td colspan="5" class="px-3 py-2.5 text-right font-head font-bold text-xs uppercase text-slate-600">
                                            Total Pengajuan Top-Up
                                        </td>
                                        <td class="px-3 py-2.5 text-right font-mono font-bold text-sm text-[#FF3C00] whitespace-nowrap" x-text="formatRp(totalRab)"></td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Alasan Kebutuhan Dana <span class="text-rose-500">*</span></label>
                    <textarea name="reason" rows="2" required class="w-full input-commerce" placeholder="Jelaskan rincian kebutuhan mendesak di lapangan..."></textarea>
                </div>
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showTopupModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-primary text-xs py-1.5 px-3.5">Kirim Pengajuan Top-Up</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 9: Verify Expense (Finance / Direktur) -->
    <div x-show="showVerifyModal" x-cloak 
        @keydown.escape.window="showVerifyModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-retail-darkInk/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showVerifyModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 class="text-base font-bold text-retail-ink mb-1">Verifikasi Struk Pengeluaran</h3>
            <p class="text-xs text-slate-500 mb-4" x-text="verifyExpenseDesc"></p>

            <form :action="'/expenses/' + verifyExpenseId + '/verify'" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Hasil Verifikasi <span class="text-rose-500">*</span></label>
                    <select name="status" x-model="verifyStatus" required class="w-full input-commerce font-bold text-xs">
                        <option value="VALID">Valid (Struk Sah &amp; Diakui)</option>
                        <option value="NEEDS_REVISION">Perlu Perbaikan (Kembalikan ke Karyawan)</option>
                        <option value="REJECTED">Ditolak (Kembalikan Saldo &amp; Jadi Hutang Karyawan)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Catatan Evaluasi</label>
                    <textarea name="verification_notes" rows="3" class="w-full input-commerce text-xs" placeholder="Catatan pemeriksa struk..."></textarea>
                </div>
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showVerifyModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-cyan text-xs py-1.5 px-3.5">Simpan Hasil Verifikasi</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 10: Void Expense (Finance) -->
    <div x-show="showVoidModal" x-cloak 
        @keydown.escape.window="showVoidModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-retail-darkInk/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showVoidModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 class="text-base font-bold text-rose-700 mb-1">VOID Transaksi Pengeluaran</h3>
            <p class="text-xs text-slate-500 mb-4" x-text="voidExpenseDesc"></p>

            <form :action="'/expenses/' + voidExpenseId + '/void'" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase mb-1">Alasan VOID Transaksi <span class="text-rose-500">*</span></label>
                    <textarea name="void_reason" rows="3" required class="w-full input-commerce" placeholder="Jelaskan alasan pembatalan transaksi..."></textarea>
                </div>
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showVoidModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-danger text-xs py-1.5 px-3.5">Konfirmasi VOID</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 11: Tolak Pengajuan Top-Up (Atasan / Finance / Direktur) -->
    <div x-show="showTopupRejectModal" x-cloak 
        @keydown.escape.window="showTopupRejectModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-[#050A1E]/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showTopupRejectModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 class="text-base font-bold text-rose-700 mb-1">Tolak Pengajuan Top-Up</h3>
            <p class="text-xs text-slate-500 mb-4" x-text="'Top-Up Sebesar ' + topupRejectAmount"></p>

            <form :action="'/top-ups/' + topupRejectId + '/reject'" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-800 uppercase mb-1">Alasan Penolakan <span class="text-rose-500">*</span></label>
                    <textarea name="rejection_reason" rows="3" required class="w-full input-commerce text-xs" placeholder="Tuliskan alasan penolakan top-up ini..."></textarea>
                </div>
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showTopupRejectModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-danger text-xs py-1.5 px-3.5">Konfirmasi Tolak Top-Up</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 12: Soft Delete Cash Advance -->
    <div x-show="showDeleteCaModal" x-cloak
        @keydown.escape.window="showDeleteCaModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-[#050A1E]/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showDeleteCaModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 class="text-base font-bold text-rose-700 mb-1">Hapus Cash Advance</h3>
            <p class="text-xs font-mono text-slate-600 mb-2">{{ $cashAdvance->ca_number }} - {{ $cashAdvance->project_name }}</p>
            <p class="text-xs text-slate-500 mb-4 leading-relaxed">
                Dipindahkan ke Arsip.
            </p>

            <form action="{{ route('cash-advances.destroy', $cashAdvance) }}" method="POST" class="space-y-4">
                @csrf
                @method('DELETE')
                <div>
                    <label class="block text-xs font-bold text-slate-800 uppercase mb-1">Alasan Penghapusan <span class="text-rose-500">*</span></label>
                    <textarea name="delete_reason" rows="3" required class="w-full input-commerce text-xs" placeholder="Jelaskan alasan penghapusan dokumen CA ini..."></textarea>
                </div>
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showDeleteCaModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-danger text-xs py-1.5 px-3.5">Konfirmasi Hapus</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 13: Soft Delete Expense -->
    <div x-show="showDeleteExpenseModal" x-cloak
        @keydown.escape.window="showDeleteExpenseModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-[#050A1E]/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showDeleteExpenseModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 class="text-base font-bold text-rose-700 mb-1">Hapus Transaksi Pengeluaran</h3>
            <p class="text-xs text-slate-600 font-semibold mb-2" x-text="deleteExpenseDesc"></p>
            <p class="text-xs text-slate-500 mb-4 leading-relaxed">
                Dipindahkan ke Arsip dan saldo kas disesuaikan otomatis.
            </p>

            <form :action="'/expenses/' + deleteExpenseId" method="POST" class="space-y-4">
                @csrf
                @method('DELETE')
                <div>
                    <label class="block text-xs font-bold text-slate-800 uppercase mb-1">Alasan Penghapusan <span class="text-rose-500">*</span></label>
                    <textarea name="delete_reason" rows="3" required class="w-full input-commerce text-xs" placeholder="Jelaskan alasan penghapusan transaksi..."></textarea>
                </div>
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showDeleteExpenseModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-danger text-xs py-1.5 px-3.5">Konfirmasi Hapus</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 14: Soft Delete Top-Up -->
    <div x-show="showDeleteTopupModal" x-cloak
        @keydown.escape.window="showDeleteTopupModal = false"
        role="dialog" aria-modal="true"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-[#050A1E]/75 z-[1060] flex items-center justify-center p-4">
        <div x-show="showDeleteTopupModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 class="text-base font-bold text-rose-700 mb-1">Hapus Pengajuan Top-Up</h3>
            <p class="text-xs font-mono text-slate-600 mb-2" x-text="'Top-Up Sebesar Rp ' + deleteTopupAmount"></p>
            <p class="text-xs text-slate-500 mb-4 leading-relaxed">
                Dipindahkan ke Arsip.
            </p>

            <form :action="'/top-ups/' + deleteTopupId" method="POST" class="space-y-4">
                @csrf
                @method('DELETE')
                <div>
                    <label class="block text-xs font-bold text-slate-800 uppercase mb-1">Alasan Penghapusan <span class="text-rose-500">*</span></label>
                    <textarea name="delete_reason" rows="3" required class="w-full input-commerce text-xs" placeholder="Jelaskan alasan penghapusan pengajuan Top-Up..."></textarea>
                </div>
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showDeleteTopupModal = false" class="btn-secondary py-1.5 px-3 text-xs">Batal</button>
                    <button type="submit" class="btn-danger text-xs py-1.5 px-3.5">Konfirmasi Hapus</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
    function rabAutoSaver(config) {
        return {
            url: config.url,
            deleteBaseUrl: config.deleteBaseUrl,
            csrf: config.csrf,
            rows: config.rows || [],
            overallNotes: config.overallNotes || '',
            saveState: 'idle',
            saveMessage: 'Auto-save aktif',
            timer: null,

            get activeRowCount() {
                return this.rows.filter(r => !r.deleted).length;
            },

            rowSubtotal(row) {
                if (row.deleted || row.status === 'REJECTED') return 0;
                const q = parseFloat(row.quantity) || 0;
                const p = parseFloat(row.unit_price) || 0;
                return Math.max(0, Math.round(q * p));
            },

            get totalRab() {
                return this.rows.reduce((sum, r) => sum + this.rowSubtotal(r), 0);
            },

            formatRupiah(val) {
                return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(val || 0));
            },

            scheduleSave() {
                this.saveState = 'saving';
                this.saveMessage = 'Menyimpan otomatis...';
                clearTimeout(this.timer);
                this.timer = setTimeout(() => this.saveNow(), 750);
            },

            async saveNow() {
                clearTimeout(this.timer);
                this.saveState = 'saving';
                this.saveMessage = 'Menyimpan otomatis...';

                try {
                    const activeItems = this.rows.filter(r => !r.deleted);
                    const response = await fetch(this.url, {
                        method: 'PUT',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrf,
                        },
                        body: JSON.stringify({
                            items: activeItems,
                            overall_notes: this.overallNotes
                        }),
                    });

                    if (!response.ok) {
                        throw new Error('Gagal menyimpan');
                    }

                    const data = await response.json();
                    this.saveState = 'saved';
                    this.saveMessage = `Tersimpan otomatis (${data.saved_at || 'baru saja'})`;
                } catch (e) {
                    this.saveState = 'error';
                    this.saveMessage = 'Gagal auto-save, klik Simpan manual';
                }
            },

            async deleteRow(idx) {
                const row = this.rows[idx];
                if (!row || this.activeRowCount <= 1) return;
                if (!confirm(`Hapus baris RAB "${row.item_name}"?`)) return;

                clearTimeout(this.timer);
                this.saveState = 'saving';
                this.saveMessage = 'Menghapus baris...';

                try {
                    const response = await fetch(`${this.deleteBaseUrl}/${row.id}`, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrf,
                        },
                    });

                    const data = await response.json();
                    if (!response.ok) {
                        throw new Error(data.message || 'Gagal menghapus baris');
                    }

                    row.deleted = true;
                    this.saveState = 'saved';
                    this.saveMessage = 'Baris dihapus';
                } catch (e) {
                    this.saveState = 'error';
                    this.saveMessage = e.message || 'Gagal menghapus baris';
                }
            }
        };
    }
</script>
@endpush