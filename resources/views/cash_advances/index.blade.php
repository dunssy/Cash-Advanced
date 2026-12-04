@extends('layouts.app')

@section('title', auth()->user()->isKaryawan() ? 'Cash Advance Saya' : 'Daftar Cash Advance')
@section('page_title', auth()->user()->isKaryawan() ? 'Cash Advance Saya' : 'Daftar Cash Advance')

@section('content')
<div class="space-y-3.5 -mt-2" x-data="{
    showDeleteCaModal: false,
    deleteCaId: null,
    deleteCaNumber: '',
    deleteCaProject: ''
}">

    <!-- Print Only Header -->
    <div class="hidden print:block mb-6 border-b-2 border-[#050A1E] pb-3">
        <div class="flex items-center justify-between">
            <div class="flex items-center space-x-3">
                <img src="{{ asset('assets/images/logo.png') }}" alt="PT Technodrives" class="h-8 w-auto">
                <div>
                    <h1 class="text-base font-bold font-head text-[#050A1E]">PT TECHNODRIVES INDONESIA</h1>
                    <h2 class="text-xs font-semibold font-head text-[#FF3C00]">Laporan {{ auth()->user()->isKaryawan() ? 'Cash Advance Saya' : 'Daftar Cash Advance' }}</h2>
                </div>
            </div>
            <div class="text-right text-xs text-[#7A7A7A] font-body">
                <p>Dicetak: {{ date('d/m/Y H:i') }} WIB</p>
                <p>Oleh: <strong>{{ auth()->user()->name }}</strong> ({{ strtoupper(auth()->user()->role) }})</p>
                @if(request('status'))<p class="font-bold text-[#050A1E]">Filter Status: {{ request('status') }}</p>@endif
            </div>
        </div>
    </div>

    <!-- Filter Status & Search Form (Clean & Tanpa Background Putih) -->
    <div class="no-print">
        <form action="{{ route('cash-advances.index') }}" method="GET" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-2.5">
            <div class="relative flex-grow">
                <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 pointer-events-none">
                    <i data-lucide="search" class="w-4 h-4"></i>
                </span>
                <input type="text" name="search" value="{{ request('search') }}"
                    class="w-full pl-10 input-commerce text-xs sm:text-sm bg-white border border-slate-300 rounded-[12px] shadow-sm focus:border-[#FF3C00]"
                    placeholder="Cari nomor CA, nama proyek, atau nama karyawan...">
            </div>

            <div class="w-full sm:w-56 flex-shrink-0">
                <select name="category" onchange="this.form.submit()" class="w-full input-commerce text-xs font-head font-semibold text-slate-800 bg-white border border-slate-300 rounded-[12px] shadow-sm">
                    <option value="">Semua Kategori</option>
                    @foreach(\App\Models\CashAdvance::CATEGORIES as $catKey => $catLabel)
                        <option value="{{ $catKey }}" {{ request('category') === $catKey ? 'selected' : '' }}>
                            {{ $catLabel }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="w-full sm:w-52 flex-shrink-0">
                <select name="status" onchange="this.form.submit()" class="w-full input-commerce text-xs font-head font-semibold text-slate-800 bg-white border border-slate-300 rounded-[12px] shadow-sm">
                    <option value="">Semua Status</option>
                    <option value="DRAFT" {{ request('status') === 'DRAFT' ? 'selected' : '' }}>Draf (Belum Submit)</option>
                    <option value="PENDING_APPROVAL" {{ request('status') === 'PENDING_APPROVAL' ? 'selected' : '' }}>Menunggu Persetujuan</option>
                    <option value="ACTIVE" {{ request('status') === 'ACTIVE' ? 'selected' : '' }}>Aktif (Berjalan)</option>
                    <option value="NEED_SETTLEMENT" {{ request('status') === 'NEED_SETTLEMENT' ? 'selected' : '' }}>Penyelesaian Kas</option>
                    <option value="PENDING_VERIFICATION" {{ request('status') === 'PENDING_VERIFICATION' ? 'selected' : '' }}>Verifikasi Akhir</option>
                    <option value="CLOSED" {{ request('status') === 'CLOSED' ? 'selected' : '' }}>Selesai</option>
                    <option value="OVERDUE" {{ request('status') === 'OVERDUE' ? 'selected' : '' }}>Lewat Jatuh Tempo</option>
                </select>
            </div>

            <div class="flex items-center space-x-2">
                @if(request('search') || request('status') || request('category'))
                    <a href="{{ route('cash-advances.index') }}" class="btn-secondary py-2 px-4 text-xs rounded-full shadow-sm">
                        Reset
                    </a>
                @endif
                <a href="{{ route('cash-advances.index', array_merge(request()->query(), ['export' => 'docx'])) }}" class="btn-secondary py-2 px-4 text-xs inline-flex items-center gap-1.5 rounded-full shadow-sm" title="Cetak Laporan Word (.docx)">
                    <i data-lucide="printer" class="w-3.5 h-3.5 text-[#FF3C00]"></i>
                    <span>Laporan CA</span>
                </a>
                @if(auth()->user()->isFinance() || auth()->user()->isDirektur() || auth()->user()->isSuperAdmin())
                    <a href="{{ route('soft-deletes.index') }}" class="btn-secondary py-2 px-4 text-xs inline-flex items-center gap-1.5 rounded-full shadow-sm" title="Arsip Data Terhapus">
                        <i data-lucide="archive" class="w-3.5 h-3.5 text-[#FF3C00]"></i>
                        <span>Arsip Terhapus</span>
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Table & Mobile Cards -->
    <div id="live-search-results" class="card-commerce overflow-hidden transition-opacity duration-150">
        <!-- Mobile Card List View (md:hidden - Tidak perlu geser horizontal) -->
        <div class="md:hidden divide-y divide-slate-100">
            @forelse($cashAdvances as $ca)
                <div class="p-4 bg-white hover:bg-slate-50 transition space-y-3 group">
                    <a href="{{ route('cash-advances.show', $ca) }}" class="block space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-head font-bold text-xs text-white bg-[#050A1E] px-2.5 py-1 rounded-md">
                                {{ $ca->ca_number }}
                            </span>
                            <span class="badge-retail text-xs
                                {{ $ca->status === 'DRAFT' ? 'bg-slate-100 text-slate-700 border-slate-300' : '' }}
                                {{ $ca->status === 'PENDING_APPROVAL' ? ($ca->approved_by ? 'bg-sky-50 text-sky-800 border-sky-300' : 'badge-pending-approval') : '' }}
                                {{ $ca->status === 'REJECTED' ? 'badge-rejected' : '' }}
                                {{ $ca->status === 'ACTIVE' ? 'badge-active' : '' }}
                                {{ $ca->status === 'NEED_SETTLEMENT' ? 'badge-need-settlement' : '' }}
                                {{ $ca->status === 'PENDING_VERIFICATION' ? 'badge-pending-verification' : '' }}
                                {{ $ca->status === 'CLOSED' ? 'badge-closed' : '' }}
                            ">
                                @if($ca->status === 'DRAFT') Draf (Belum Submit) @endif
                                @if($ca->status === 'PENDING_APPROVAL')
                                    {{ $ca->approved_by ? 'Disetujui Direktur • Menunggu Transfer' : ($ca->atasan_approved_by ? 'Disetujui Atasan • Menunggu Direktur' : 'Menunggu Persetujuan') }}
                                @endif
                                @if($ca->status === 'REJECTED') Ditolak @endif
                                @if($ca->status === 'ACTIVE') Aktif @endif
                                @if($ca->status === 'NEED_SETTLEMENT') Penyelesaian Kas @endif
                                @if($ca->status === 'PENDING_VERIFICATION') Verifikasi Akhir @endif
                                @if($ca->status === 'CLOSED') Selesai @endif
                            </span>
                        </div>

                        <div>
                            <h3 class="font-head font-bold text-sm text-[#050A1E] leading-snug">{{ $ca->project_name }}</h3>
                            <div class="flex flex-wrap items-center gap-1.5 text-xs text-[#7A7A7A] mt-1 font-body">
                                <span class="font-medium text-slate-800">{{ $ca->user->name }}</span>
                                <span>&bull;</span>
                                <span>{{ $ca->user->department ?: 'Staff' }}</span>
                                @if($ca->category)
                                    <span>&bull;</span>
                                    <span class="text-slate-600">{{ $ca->category_label }}</span>
                                @endif
                            </div>
                        </div>

                        <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                            <span class="text-xs font-head text-[#7A7A7A] uppercase font-bold">Sisa Saldo Kas</span>
                            <span class="font-head font-extrabold text-sm {{ $ca->status === 'CLOSED' ? 'text-emerald-700' : ($ca->current_balance > 0 ? 'text-[#FF3C00]' : 'text-slate-800') }}">
                                @if($ca->status === 'CLOSED')
                                    <span class="inline-flex items-center gap-1">
                                        <i data-lucide="check" class="w-3.5 h-3.5 stroke-[2.5] text-emerald-600"></i>
                                        <span>Rp 0 (Lunas)</span>
                                    </span>
                                @else
                                    Rp {{ number_format($ca->current_balance, 0, ',', '.') }}
                                @endif
                            </span>
                        </div>
                    </a>

                    @php
                        $durStart = $ca->project_start_date ?? $ca->disbursed_at ?? $ca->created_at;
                        $durEnd = $ca->due_date ?? ($ca->status === 'CLOSED' ? $ca->closed_at : null);
                    @endphp
                    <div class="flex items-center justify-between pt-2 border-t border-slate-100 font-head gap-2">
                        <div>
                            <span class="text-xs text-slate-800 font-mono font-semibold block">
                                {{ $durStart ? $durStart->format('d/m/Y') : '-' }} - {{ $durEnd ? $durEnd->format('d/m/Y') : '-' }}
                            </span>
                            @if($ca->status === 'ACTIVE' || $ca->status === 'NEED_SETTLEMENT')
                                @if($ca->is_overdue)
                                    <span class="badge-retail bg-rose-100 text-rose-800 border-rose-300 font-bold text-[11px] mt-0.5">Lewat Jatuh Tempo</span>
                                @elseif($durEnd)
                                    <span class="text-[11px] text-slate-500">{{ $ca->days_remaining }} hari tersisa</span>
                                @endif
                            @elseif($ca->status === 'CLOSED')
                                <span class="text-[11px] text-emerald-700 font-semibold inline-flex items-center gap-1 mt-0.5">
                                    <i data-lucide="check-circle" class="w-3 h-3"></i>
                                    <span>Selesai</span>
                                </span>
                            @elseif($ca->planned_duration_days !== null)
                                <span class="text-[11px] text-slate-500">{{ $ca->planned_duration_days }} hari</span>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            @if($ca->canBeSoftDeletedBy(auth()->user()))
                                <button type="button"
                                    @click="showDeleteCaModal = true; deleteCaId = {{ $ca->id }}; deleteCaNumber = {{ \Illuminate\Support\Js::from($ca->ca_number) }}; deleteCaProject = {{ \Illuminate\Support\Js::from($ca->project_name) }}"
                                    class="inline-flex items-center justify-center gap-1 min-h-[44px] px-3.5 py-2 rounded-[10px] bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-600 hover:text-white text-xs font-head font-bold transition"
                                    title="Hapus Cash Advance">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                    <span>Hapus</span>
                                </button>
                            @endif
                            <a href="{{ route('cash-advances.show', $ca) }}" class="inline-flex items-center justify-center gap-1.5 min-h-[44px] px-4 py-2 rounded-[10px] bg-[#050A1E] text-white text-xs font-head font-bold shadow-sm group-hover:bg-[#FF3C00] transition">
                                <span>Buka CA</span>
                                <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                            </a>
                        </div>
                    </div>
                </div>
            @empty
                <div class="py-12 text-center text-[#7A7A7A] text-sm font-body">
                    Tidak ada Cash Advance yang cocok dengan pencarian.
                </div>
            @endforelse
        </div>

        <!-- Desktop Table View (hidden md:block) -->
        <div class="hidden md:block">
            <table class="w-full text-left text-xs table-technodrives [&_th]:!px-3 [&_td]:!px-3">
                <thead>
                    <tr>
                        @if(!auth()->user()->isKaryawan())
                            <th class="whitespace-nowrap">No. CA</th>
                            <th class="whitespace-nowrap">Pemohon</th>
                        @endif
                        <th>Proyek</th>
                        <th class="text-right whitespace-nowrap">Sisa Saldo</th>
                        <th class="text-center whitespace-nowrap">Durasi</th>
                        <th class="text-center whitespace-nowrap">Status</th>
                        <th class="text-center whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($cashAdvances as $ca)
                        <tr class="hover:bg-slate-50/80 transition">
                            @if(!auth()->user()->isKaryawan())
                                <td class="font-head font-bold text-[#050A1E] whitespace-nowrap">
                                    {{ $ca->ca_number }}
                                </td>
                                <td class="max-w-[170px]">
                                    <span class="font-head font-bold text-[#050A1E] block truncate">{{ $ca->user->name }}</span>
                                    <span class="block text-[11px] text-[#7A7A7A] font-body truncate" title="{{ $ca->user->department }}">{{ $ca->user->department }}</span>
                                </td>
                            @endif
                            <td>
                                @if(auth()->user()->isKaryawan())
                                    <div class="flex items-center space-x-2">
                                        <span class="font-head font-bold text-xs text-white bg-[#050A1E] px-2 py-0.5 rounded-md inline-block whitespace-nowrap">
                                            {{ $ca->ca_number }}
                                        </span>
                                        <span class="font-head font-bold text-sm text-[#050A1E] block truncate max-w-sm">{{ $ca->project_name }}</span>
                                    </div>
                                    @if($ca->project_code || $ca->category)
                                        <div class="flex items-center gap-2 mt-0.5 flex-wrap">
                                            @if($ca->project_code)
                                                <span class="text-xs font-mono text-[#7A7A7A]">{{ $ca->project_code }}</span>
                                            @endif
                                            @if($ca->category)
                                                <span class="text-xs text-slate-600">&bull; {{ $ca->category_label }}</span>
                                            @endif
                                        </div>
                                    @endif
                                @else
                                    <span class="font-medium text-[#050A1E] block">{{ $ca->project_name }}</span>
                                    <div class="flex items-center gap-2 mt-0.5 flex-wrap">
                                        <span class="text-xs font-head text-[#7A7A7A]">{{ $ca->project_code ?: '-' }}</span>
                                        @if($ca->category)
                                            <span class="text-xs text-slate-600">&bull; {{ $ca->category_label }}</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="text-right font-head font-extrabold whitespace-nowrap {{ $ca->status === 'CLOSED' || $ca->current_balance == 0 ? 'text-emerald-700' : 'text-[#FF3C00]' }}">
                                @if($ca->status === 'CLOSED')
                                    <span class="inline-flex items-center gap-1 text-emerald-700">
                                        <i data-lucide="check" class="w-3.5 h-3.5 stroke-[2.5]"></i>
                                        <span>Rp 0 (Lunas)</span>
                                    </span>
                                @elseif($ca->current_balance == 0 && ($ca->status === 'ACTIVE' || $ca->status === 'PENDING_VERIFICATION'))
                                    <span class="text-slate-600 font-bold">Rp 0</span>
                                @else
                                    Rp {{ number_format($ca->current_balance, 0, ',', '.') }}
                                @endif
                            </td>
                            @php
                                $durStart = $ca->project_start_date ?? $ca->disbursed_at ?? $ca->created_at;
                                $durEnd = $ca->due_date ?? ($ca->status === 'CLOSED' ? $ca->closed_at : null);
                            @endphp
                            <td class="text-center font-head whitespace-nowrap">
                                <span class="text-[#050A1E] font-mono font-semibold text-xs block">
                                    {{ $durStart ? $durStart->format('d/m/Y') : '-' }} - {{ $durEnd ? $durEnd->format('d/m/Y') : '-' }}
                                </span>
                                @if($ca->status === 'ACTIVE' || $ca->status === 'NEED_SETTLEMENT')
                                    @if($ca->is_overdue)
                                        <span class="badge-retail badge-rejected mt-1">Lewat Jatuh Tempo</span>
                                    @elseif($durEnd)
                                        <span class="text-[#7A7A7A] text-[11px] block mt-0.5">{{ $ca->days_remaining }} hr tersisa</span>
                                    @endif
                                @elseif($ca->status === 'CLOSED')
                                    <span class="text-emerald-700 text-[11px] font-semibold block mt-0.5">Selesai</span>
                                @elseif($ca->planned_duration_days !== null)
                                    <span class="text-[#7A7A7A] text-[11px] block mt-0.5">{{ $ca->planned_duration_days }} hr</span>
                                @endif
                            </td>
                            <td class="text-center whitespace-nowrap">
                                <span class="badge-retail
                                    {{ $ca->status === 'DRAFT' ? 'bg-slate-100 text-slate-700 border-slate-300' : '' }}
                                    {{ $ca->status === 'PENDING_APPROVAL' ? ($ca->approved_by ? 'bg-sky-50 text-sky-800 border-sky-300' : 'badge-pending-approval') : '' }}
                                    {{ $ca->status === 'REJECTED' ? 'badge-rejected' : '' }}
                                    {{ $ca->status === 'ACTIVE' ? 'badge-active' : '' }}
                                    {{ $ca->status === 'NEED_SETTLEMENT' ? 'badge-need-settlement' : '' }}
                                    {{ $ca->status === 'PENDING_VERIFICATION' ? 'badge-pending-verification' : '' }}
                                    {{ $ca->status === 'CLOSED' ? 'badge-closed' : '' }}
                                ">
                                    @if($ca->status === 'DRAFT') Draf (Belum Submit) @endif
                                    @if($ca->status === 'PENDING_APPROVAL')
                                        {{ $ca->approved_by ? 'Disetujui Direktur • Menunggu Transfer' : ($ca->atasan_approved_by ? 'Disetujui Atasan • Menunggu Direktur' : 'Menunggu Persetujuan') }}
                                    @endif
                                    @if($ca->status === 'REJECTED') Ditolak @endif
                                    @if($ca->status === 'ACTIVE') Aktif @endif
                                    @if($ca->status === 'NEED_SETTLEMENT') Penyelesaian Kas @endif
                                    @if($ca->status === 'PENDING_VERIFICATION') Verifikasi Akhir @endif
                                    @if($ca->status === 'CLOSED') Selesai @endif
                                </span>
                            </td>
                            <td class="text-center whitespace-nowrap no-print">
                                <div class="inline-flex items-center justify-center gap-1.5">
                                    <a href="{{ route('cash-advances.show', $ca) }}" class="btn-secondary py-1 px-3 text-xs inline-flex items-center space-x-1">
                                        <span>Detail</span>
                                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                                    </a>
                                    @if($ca->canBeSoftDeletedBy(auth()->user()))
                                        <button type="button"
                                            @click="showDeleteCaModal = true; deleteCaId = {{ $ca->id }}; deleteCaNumber = {{ \Illuminate\Support\Js::from($ca->ca_number) }}; deleteCaProject = {{ \Illuminate\Support\Js::from($ca->project_name) }}"
                                            class="min-w-[44px] min-h-[44px] md:min-w-[36px] md:min-h-[36px] inline-flex items-center justify-center p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg border border-rose-200 transition"
                                            title="Hapus Cash Advance" aria-label="Hapus Cash Advance {{ $ca->ca_number }}">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ auth()->user()->isKaryawan() ? 5 : 7 }}" class="py-12 text-center text-[#7A7A7A] text-sm font-body">
                                Tidak ada Cash Advance yang cocok dengan pencarian.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($cashAdvances->hasPages())
            <div class="p-4 bg-slate-50 border-t border-retail-surface">
                {{ $cashAdvances->links() }}
            </div>
        @endif
    </div>

    <!-- Modal Soft Delete Cash Advance -->
    <div x-show="showDeleteCaModal" x-cloak
        @keydown.escape.window="showDeleteCaModal = false"
        role="dialog" aria-modal="true" aria-labelledby="delete-ca-modal-title"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-[#050A1E]/75 z-[1060] flex items-center justify-center p-4 no-print">
        <div x-show="showDeleteCaModal"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="card-commerce max-w-md w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto shadow-lg">
            <h3 id="delete-ca-modal-title" class="text-base font-bold text-rose-700 mb-1">Hapus Cash Advance</h3>
            <p class="text-xs font-mono text-slate-600 mb-2" x-text="deleteCaNumber + ' - ' + deleteCaProject"></p>
            <p class="text-xs text-slate-500 mb-4 leading-relaxed">
                Dipindahkan ke Arsip.
            </p>

            <form :action="'/cash-advances/' + deleteCaId" method="POST" class="space-y-4">
                @csrf
                @method('DELETE')
                <div>
                    <label for="delete-ca-reason" class="block text-xs font-bold text-slate-800 uppercase mb-1">Alasan Penghapusan <span class="text-rose-500">*</span></label>
                    <textarea id="delete-ca-reason" name="delete_reason" rows="3" required class="w-full input-commerce text-xs" placeholder="Jelaskan alasan penghapusan dokumen CA ini..."></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showDeleteCaModal = false" class="btn-secondary min-h-[44px] sm:min-h-[36px] py-2 px-4 text-xs">Batal</button>
                    <button type="submit" class="btn-danger min-h-[44px] sm:min-h-[36px] text-xs py-2 px-4">Konfirmasi Hapus</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection