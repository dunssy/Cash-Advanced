@extends('layouts.app')

@section('title', 'Rincian per Cash Advance')
@section('page_title', 'Rincian per Cash Advance')

@section('content')
<div class="space-y-3.5">

    <!-- Toolbar Pemilihan CA & Tombol Aksi (Tanpa Background & Clean) -->
    <div class="no-print pb-1">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <!-- Form Pemilihan Dokumen CA (Tanpa Background & Otomatis) -->
            <form action="{{ route('reports.rincian-ca') }}" method="GET" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 flex-grow">
                <label for="ca_selector" class="text-xs font-head font-bold text-[#050A1E] uppercase tracking-wider whitespace-nowrap mb-0">
                    Pilih Cash Advance:
                </label>
                <div class="w-full sm:max-w-xl">
                    <select id="ca_selector" name="ca_id" onchange="this.form.submit()" class="w-full input-commerce font-mono text-xs py-2 bg-white cursor-pointer hover:border-slate-400 focus:border-[#FF3C00] shadow-sm">
                        @foreach($allCAs ?? [] as $ca)
                            @php
                                $caStatusLabel = match($ca->status) {
                                    'PENDING_APPROVAL' => $ca->approved_by ? 'Disetujui • Menunggu Pencairan' : 'Menunggu Persetujuan',
                                    'REJECTED' => 'Ditolak',
                                    'ACTIVE' => 'Aktif',
                                    'NEED_SETTLEMENT' => 'Penyelesaian Kas',
                                    'PENDING_VERIFICATION' => 'Verifikasi Akhir',
                                    'CLOSED' => 'Selesai',
                                    default => $ca->status,
                                };
                            @endphp
                            <option value="{{ $ca->id }}" {{ $selectedCA && $selectedCA->id === $ca->id ? 'selected' : '' }}>
                                {{ $ca->ca_number }} &bull; {{ $ca->project_name }} ({{ $ca->user->name }}) [{{ $caStatusLabel }}]
                            </option>
                        @endforeach
                    </select>
                </div>
            </form>

            <!-- Tombol Aksi Dokumen (Ekspor Excel & Cetak Dokumen) -->
            @if($selectedCA)
                <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 flex-shrink-0">
                    <a href="{{ route('reports.rincian-ca', ['ca_id' => $selectedCA->id, 'export' => 'csv']) }}" class="btn-primary text-xs py-2 px-3.5 shadow-xs justify-center">
                        <i class="bi bi-file-earmark-spreadsheet"></i>
                        <span>Ekspor Excel</span>
                    </a>
                    <a href="{{ route('reports.rincian-ca', ['ca_id' => $selectedCA->id, 'export' => 'docx']) }}" class="btn-dark text-xs py-2 px-3.5 shadow-xs justify-center">
                        <i class="bi bi-file-earmark-word"></i>
                        <span>Cetak Word (.docx)</span>
                    </a>
                </div>
            @endif
        </div>
    </div>

    @if($selectedCA)
        <!-- Printable Report Sheet -->
        <div class="card-commerce p-4 sm:p-8 print-full">
            <!-- Company Letterhead Header -->
            <div class="border-b-2 border-slate-900 pb-3 mb-4 flex flex-col sm:flex-row print:flex-row sm:items-start sm:justify-between gap-2.5">
                <div>
                    <h2 class="text-base sm:text-xl font-bold text-retail-darkInk tracking-tight">PT TECHNODRIVES INDONESIA</h2>
                    <p class="text-xs text-slate-600">Engineering, Drives & Automation Systems</p>
                    <p class="text-xs text-slate-500 font-mono">Jl. Rungkut Industri Raya No. 45, Surabaya, Jawa Timur</p>
                </div>
                <div class="text-left sm:text-right print:text-right border-t border-slate-200 sm:border-t-0 pt-2 sm:pt-0">
                    <h3 class="text-xs sm:text-sm font-bold uppercase text-slate-800 leading-snug">
                        LEMBAR PERTANGGUNGJAWABAN<br>CASH ADVANCE
                    </h3>
                    <span class="text-xs font-mono font-bold text-retail-orange block mt-0.5">{{ $selectedCA->ca_number }}</span>
                    <span class="text-xs font-mono text-slate-600 block">Dicetak: {{ date('d/m/Y H:i') }}</span>
                </div>
            </div>

            <!-- Project & Personnel Details -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3.5 sm:gap-6 p-3.5 sm:p-5 bg-slate-50 rounded-[15px] border border-slate-200 text-xs mb-5 font-mono">
                <div class="lg:col-span-3">
                    <span class="text-slate-600 block text-xs uppercase font-bold font-sans mb-1">Nama Karyawan</span>
                    <span class="font-bold text-slate-900 text-sm font-sans block leading-tight">{{ $selectedCA->user->name }}</span>
                    <span class="text-slate-500 block text-xs font-sans mt-0.5">{{ $selectedCA->user->department }}</span>
                </div>
                <div class="lg:col-span-4">
                    <span class="text-slate-600 block text-xs uppercase font-bold font-sans mb-1">Proyek & Kode</span>
                    <span class="font-bold text-slate-900 text-sm font-sans block leading-snug">{{ $selectedCA->project_name }}</span>
                    <span class="text-slate-500 block text-xs mt-0.5 font-mono">{{ $selectedCA->project_code ?: '-' }}</span>
                </div>
                <div class="lg:col-span-3 lg:ps-6 lg:border-s lg:border-slate-200">
                    <span class="text-slate-600 block text-xs uppercase font-bold font-sans mb-1">Tanggal Dicairkan</span>
                    <span class="font-bold text-slate-800 font-mono text-sm block">{{ $selectedCA->disbursed_at ? $selectedCA->disbursed_at->format('d/m/Y') : '-' }}</span>
                    <span class="text-slate-500 block text-xs mt-0.5 font-mono">Ref: {{ $selectedCA->disbursement_ref ?: '-' }}</span>
                </div>
                <div class="lg:col-span-2 text-left lg:text-right print:text-right lg:ps-2">
                    <span class="text-slate-600 block text-xs uppercase font-bold font-sans mb-1">Status CA</span>
                    <div class="mt-1 flex justify-start lg:justify-end print:justify-end">
                        @php
                            $selectedStatusLabel = match($selectedCA->status) {
                                'PENDING_APPROVAL' => $selectedCA->approved_by ? 'Disetujui • Menunggu Pencairan' : 'Menunggu Persetujuan',
                                'REJECTED' => 'Ditolak',
                                'ACTIVE' => 'Aktif (Berjalan)',
                                'NEED_SETTLEMENT' => 'Penyelesaian Kas',
                                'PENDING_VERIFICATION' => 'Verifikasi Akhir',
                                'CLOSED' => 'Selesai',
                                default => $selectedCA->status,
                            };
                        @endphp
                        <span class="badge-retail bg-white border border-slate-300 shadow-sm">
                            {{ $selectedStatusLabel }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Summary Table of Balances -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5 sm:gap-3 text-center mb-5 font-mono">
                <div class="p-2.5 sm:p-3 bg-slate-50 rounded-xl border border-slate-200">
                    <span class="block text-[11px] sm:text-xs font-bold uppercase text-slate-500 font-sans">CA Disetujui</span>
                    <span class="block text-xs sm:text-sm font-bold text-slate-800 mt-1">
                        Rp {{ number_format($selectedCA->approved_amount ?: $selectedCA->requested_amount, 0, ',', '.') }}
                    </span>
                </div>
                <div class="p-2.5 sm:p-3 bg-slate-50 rounded-xl border border-slate-200">
                    <span class="block text-[11px] sm:text-xs font-bold uppercase text-slate-500 font-sans">Top-Up</span>
                    <span class="block text-xs sm:text-sm font-bold text-emerald-700 mt-1">
                        Rp {{ number_format($selectedCA->disbursed_topups_total, 0, ',', '.') }}
                    </span>
                </div>
                <div class="p-2.5 sm:p-3 bg-slate-50 rounded-xl border border-slate-200">
                    <span class="block text-[11px] sm:text-xs font-bold uppercase text-slate-500 font-sans">Pengeluaran</span>
                    <span class="block text-xs sm:text-sm font-bold text-rose-700 mt-1">
                        Rp {{ number_format($selectedCA->recorded_expenses_total, 0, ',', '.') }}
                    </span>
                </div>
                <div class="p-2.5 sm:p-3 bg-slate-50 rounded-xl border border-slate-200">
                    <span class="block text-[11px] sm:text-xs font-bold uppercase text-slate-500 font-sans">Sisa Saldo Kas</span>
                    <span class="block text-xs sm:text-sm font-extrabold {{ $selectedCA->status === 'CLOSED' ? 'text-emerald-700' : 'text-retail-ink' }} mt-1">
                        @if($selectedCA->status === 'CLOSED')
                            Rp 0 (Lunas)
                        @else
                            Rp {{ number_format($selectedCA->current_balance, 0, ',', '.') }}
                        @endif
                    </span>
                </div>
                <div class="p-2.5 sm:p-3 bg-amber-50 rounded-xl border border-amber-300 col-span-1 sm:col-span-2 lg:col-span-1">
                    <span class="block text-[11px] sm:text-xs font-bold uppercase text-amber-900 font-sans">Hasil Settlement</span>
                    <span class="block text-xs sm:text-sm font-black {{ $selectedCA->status === 'CLOSED' ? 'text-emerald-700' : 'text-amber-900' }} mt-1">
                        @if($selectedCA->status === 'CLOSED')
                            Rp 0 (Selesai)
                        @else
                            Rp {{ number_format($selectedCA->settlement_result, 0, ',', '.') }}
                        @endif
                    </span>
                </div>
            </div>

            <!-- Mobile Expenses Card View -->
            <div class="md:hidden print:hidden border border-slate-200 rounded-[15px] overflow-hidden divide-y divide-slate-100">
                @forelse($selectedCA->expenses as $idx => $exp)
                    <div class="p-3.5 space-y-2 {{ $exp->verification_status === 'VOID' ? 'line-through opacity-45 bg-slate-50' : 'bg-white' }}">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-mono text-slate-500">#{{ $idx + 1 }} &bull; {{ $exp->transaction_date->format('d/m/Y') }}</span>
                            <span class="badge-retail text-[11px] uppercase font-bold
                                {{ $exp->verification_status === 'VALID' ? 'bg-[#16A34A] text-white shadow-sm' : '' }}
                                {{ $exp->verification_status === 'PENDING' ? 'bg-[#FFC704] text-[#050A1E]' : '' }}
                                {{ $exp->verification_status === 'NEEDS_REVISION' ? 'bg-white border-2 border-[#FF3C00] text-[#FF3C00]' : '' }}
                                {{ $exp->verification_status === 'REJECTED' ? 'bg-[#DC2626] text-white shadow-sm' : '' }}
                                {{ $exp->verification_status === 'VOID' ? 'bg-[#F4F4F4] text-[#7A7A7A] border border-[#E1E1E1] line-through' : '' }}
                            ">
                                {{ match($exp->verification_status) {
                                    'VALID' => 'Sah',
                                    'PENDING' => 'Menunggu Verifikasi',
                                    'NEEDS_REVISION' => 'Perlu Perbaikan',
                                    'REJECTED' => 'Ditolak',
                                    'VOID' => 'Dibatalkan',
                                    default => $exp->verification_status,
                                } }}
                            </span>
                        </div>
                        <div>
                            <p class="font-bold text-slate-900 text-xs leading-snug">{{ $exp->description }}</p>
                            @if($exp->is_talangan)
                                <span class="inline-block text-[11px] text-amber-700 font-semibold font-mono">[Talangan Pribadi]</span>
                            @endif
                        </div>
                        <div class="flex items-center justify-between gap-2 pt-1">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="badge-retail text-[11px] bg-slate-100 text-slate-700 border-slate-200">{{ $exp->category_label }}</span>
                                <span class="text-[11px] text-slate-500">{{ $exp->vendor_name }}</span>
                            </div>
                            <span class="font-mono font-bold text-xs text-slate-900 whitespace-nowrap">
                                Rp {{ number_format($exp->amount, 0, ',', '.') }}
                            </span>
                        </div>
                    </div>
                @empty
                    <div class="py-8 text-center text-slate-600 text-xs">Belum ada pengeluaran tercatat.</div>
                @endforelse
                <div class="p-3.5 bg-slate-50 flex items-center justify-between border-t border-retail-surface">
                    <span class="text-xs font-bold uppercase text-slate-700">Total Pengeluaran Valid</span>
                    <span class="font-mono font-bold text-sm text-retail-ink">Rp {{ number_format($selectedCA->valid_expenses_total, 0, ',', '.') }}</span>
                </div>
            </div>

            <!-- Detailed Expenses Table (Desktop & Print) -->
            <div class="hidden md:block print:block border border-slate-200 rounded-[15px] overflow-hidden">
                <div class="overflow-x-auto">
                <table class="w-full text-left text-xs min-w-[700px] table-technodrives">
                    <thead>
                        <tr>
                            <th class="px-3 py-2.5">No</th>
                            <th class="px-3 py-2.5">Tanggal</th>
                            <th class="px-3 py-2.5">Keterangan</th>
                            <th class="px-3 py-2.5">Vendor</th>
                            <th class="px-3 py-2.5">Kategori</th>
                            <th class="px-3 py-2.5 text-right">Nominal (Rp)</th>
                            <th class="px-3 py-2.5 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($selectedCA->expenses as $idx => $exp)
                            <tr class="{{ $exp->verification_status === 'VOID' ? 'line-through opacity-40 bg-slate-50' : '' }}">
                                <td class="px-3 py-2 font-mono text-slate-600">{{ $idx + 1 }}</td>
                                <td class="px-3 py-2 font-mono whitespace-nowrap">{{ $exp->transaction_date->format('d/m/Y') }}</td>
                                <td class="px-3 py-2">
                                    <span class="font-medium text-slate-900">{{ $exp->description }}</span>
                                    @if($exp->is_talangan)
                                        <span class="block text-xs text-amber-700 font-semibold font-mono">[Talangan Pribadi]</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-slate-600">{{ $exp->vendor_name }}</td>
                                <td class="px-3 py-2 whitespace-nowrap">
                                    <span class="badge-retail text-xs bg-slate-100 text-slate-700 border-slate-200">
                                        {{ $exp->category_label }}
                                    </span>
                                </td>
                                <td class="px-3 py-2 text-right font-mono font-bold whitespace-nowrap text-slate-900">
                                    {{ number_format($exp->amount, 0, ',', '.') }}
                                </td>
                                <td class="px-3 py-2 text-center whitespace-nowrap">
                                    <span class="badge-retail text-xs uppercase font-bold
                                        {{ $exp->verification_status === 'VALID' ? 'bg-[#16A34A] text-white shadow-sm' : '' }}
                                        {{ $exp->verification_status === 'PENDING' ? 'bg-[#FFC704] text-[#050A1E]' : '' }}
                                        {{ $exp->verification_status === 'NEEDS_REVISION' ? 'bg-white border-2 border-[#FF3C00] text-[#FF3C00]' : '' }}
                                        {{ $exp->verification_status === 'REJECTED' ? 'bg-[#DC2626] text-white shadow-sm' : '' }}
                                        {{ $exp->verification_status === 'VOID' ? 'bg-[#F4F4F4] text-[#7A7A7A] border border-[#E1E1E1] line-through' : '' }}
                                    ">
                                        {{ match($exp->verification_status) {
                                    'VALID' => 'Sah',
                                    'PENDING' => 'Menunggu Verifikasi',
                                    'NEEDS_REVISION' => 'Perlu Perbaikan',
                                    'REJECTED' => 'Ditolak',
                                    'VOID' => 'Dibatalkan',
                                    default => $exp->verification_status,
                                } }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-8 text-center text-slate-600 text-xs">Belum ada pengeluaran tercatat.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-slate-50 font-bold border-t border-retail-surface font-mono">
                        <tr>
                            <td colspan="5" class="px-3 py-2 text-right uppercase text-xs font-sans">Total Pengeluaran Valid</td>
                            <td class="px-3 py-2 text-right text-sm text-retail-ink">
                                Rp {{ number_format($selectedCA->valid_expenses_total, 0, ',', '.') }}
                            </td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
                </div>
            </div>

            @php
                $expensesWithReceipts = $selectedCA->expenses->filter(fn ($exp) => $exp->attachments && $exp->attachments->isNotEmpty());
            @endphp
            @if($expensesWithReceipts->isNotEmpty())
                <div class="pt-4 border-t border-slate-200 space-y-3">
                    <h4 class="font-bold text-slate-900 font-head text-xs uppercase tracking-wider">
                        Lampiran Struk Pengeluaran ({{ $expensesWithReceipts->sum(fn ($e) => $e->attachments->count()) }} Berkas)
                    </h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        @foreach($selectedCA->expenses as $idx => $exp)
                            @foreach($exp->attachments as $att)
                                @php
                                    $ext = strtolower(pathinfo($att->file_path, PATHINFO_EXTENSION));
                                    $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'], true);
                                @endphp
                                <div class="border border-slate-200 rounded-xl p-3 bg-slate-50/70 space-y-2 break-inside-avoid">
                                    <div class="text-xs font-semibold text-slate-800 truncate" title="{{ $exp->description }}">
                                        #{{ $idx + 1 }} • {{ $exp->transaction_date->format('d/m/Y') }} • {{ $exp->description }}
                                    </div>
                                    <div class="flex items-center justify-between text-[11px] text-slate-500">
                                        <span>{{ $exp->vendor_name ?: '-' }}</span>
                                        <span class="font-mono font-bold text-slate-800">Rp {{ number_format($exp->amount, 0, ',', '.') }}</span>
                                    </div>
                                    @if($isImage)
                                        <a href="{{ $att->url }}" target="_blank" class="block overflow-hidden rounded-lg border border-slate-200 bg-white">
                                            <img src="{{ $att->url }}" alt="{{ $att->file_name }}" class="w-full h-44 object-contain bg-white">
                                        </a>
                                    @else
                                        <a href="{{ $att->url }}" target="_blank" class="flex items-center justify-center gap-2 h-24 rounded-lg border border-dashed border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:border-[#FF3C00] hover:text-[#FF3C00]">
                                            <i data-lucide="file-text" class="w-4 h-4"></i>
                                            <span class="truncate max-w-[180px]">{{ $att->file_name ?: 'Buka Dokumen' }}</span>
                                        </a>
                                    @endif
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                </div>
            @endif

            @php
                $direksiName = $selectedCA->approver?->name
                    ?: (\App\Models\User::where('role', 'direktur')->where('is_active', true)->orderBy('id')->value('name') ?: '(...........................)');
                $atasanName = $selectedCA->atasanApprover?->name
                    ?: ($selectedCA->atasan?->name ?: ($selectedCA->user?->manager?->name ?: '(...........................)'));
            @endphp
            <div class="pt-6 mt-2 border-t border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-6 text-center text-xs break-inside-avoid">
                <div class="space-y-12">
                    <p class="text-slate-600 font-sans">Dibuat Oleh (Pemohon),</p>
                    <div>
                        <p class="font-bold text-slate-900 underline">{{ $selectedCA->user?->name ?: '(...........................)' }}</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">{{ $selectedCA->user?->department ?: ucfirst($selectedCA->user?->role ?? 'Karyawan') }}</p>
                    </div>
                </div>
                <div class="space-y-12">
                    <p class="text-slate-600 font-sans">Disetujui Oleh (Atasan),</p>
                    <div>
                        <p class="font-bold text-slate-900 underline">{{ $atasanName }}</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">Atasan Langsung</p>
                    </div>
                </div>
                <div class="space-y-12">
                    <p class="text-slate-600 font-sans">Disetujui Oleh (Direksi),</p>
                    <div>
                        <p class="font-bold text-slate-900 underline">{{ $direksiName }}</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">Direksi</p>
                    </div>
                </div>
            </div>
        </div>
    @else
        <div class="card-commerce p-8 text-center text-slate-500">
            <i class="bi bi-file-earmark-x text-3xl text-slate-400 d-block mb-2"></i>
            <p class="font-head font-bold text-sm text-[#050A1E]">Belum Ada Data Cash Advance</p>
            <p class="text-xs text-bodygrey mt-1">Belum ada Cash Advance untuk ditampilkan.</p>
        </div>
    @endif

</div>
@endsection