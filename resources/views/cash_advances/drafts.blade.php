@extends('layouts.app')

@section('title', 'Draft Pengajuan CA')
@section('page_title', 'Draft Pengajuan Cash Advance')

@section('content')
<div class="space-y-4">

    <div class="flex justify-end">
        @if(auth()->user()->canSubmitCashAdvance() && !auth()->user()->isFinance() && !auth()->user()->isDirektur())
            <a href="{{ route('cash-advances.create') }}" class="btn-primary text-xs py-2 px-4 inline-flex items-center gap-1.5">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Ajukan CA Baru</span>
            </a>
        @endif
    </div>

    <div class="card-commerce overflow-hidden">
        @if($drafts->isEmpty())
            <div class="p-10 text-center space-y-3">
                <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto">
                    <i data-lucide="file-text" class="w-6 h-6"></i>
                </div>
                <div>
                    <h3 class="text-sm font-head font-bold text-[#050A1E]">Belum Ada Draft Tersimpan</h3>
                </div>
            </div>
        @else
            <!-- Mobile Card View (md:hidden) -->
            <div class="md:hidden divide-y divide-slate-100">
                @foreach($drafts as $draft)
                    <div class="p-4 space-y-2.5">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <span class="font-mono font-bold text-xs text-[#050A1E] block">{{ $draft->ca_number }}</span>
                                <span class="font-bold text-sm text-slate-900 block leading-snug mt-0.5">{{ $draft->project_name ?: 'Draf Pengajuan CA' }}</span>
                            </div>
                            <span class="badge-retail text-[11px] font-semibold flex-shrink-0 {{ $draft->category_badge_classes }}">
                                {{ $draft->category_label }}
                            </span>
                        </div>
                        @if($draft->purpose)
                            <p class="text-xs text-slate-500 line-clamp-2 mb-0">{{ $draft->purpose }}</p>
                        @endif
                        <div class="flex items-center justify-between text-xs pt-1">
                            <span class="text-slate-500 font-mono">{{ $draft->items->count() }} item RAB &bull; {{ $draft->updated_at->format('d/m/Y H:i') }}</span>
                            <span class="font-mono font-bold text-[#FF3C00]">Rp {{ number_format($draft->requested_amount, 0, ',', '.') }}</span>
                        </div>
                        <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100">
                            <a href="{{ route('cash-advances.edit', $draft) }}" class="btn-primary min-h-[44px] py-2 px-3 text-xs rounded-full justify-center inline-flex items-center gap-1">
                                <i data-lucide="pencil" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                <span>Lanjutkan</span>
                            </a>
                            <a href="{{ route('cash-advances.show', $draft) }}" class="btn-secondary min-h-[44px] py-2 px-3 text-xs rounded-full justify-center inline-flex items-center text-center">
                                Detail
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- Desktop Table View (hidden md:block) -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs table-technodrives">
                    <thead>
                        <tr>
                            <th class="px-4 py-3">No. CA</th>
                            <th class="px-4 py-3">Proyek</th>
                            <th class="px-4 py-3">Kategori</th>
                            <th class="px-4 py-3 text-center">Item RAB</th>
                            <th class="px-4 py-3 text-right">Estimasi Total</th>
                            <th class="px-4 py-3">Terakhir Diubah</th>
                            <th class="px-4 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($drafts as $draft)
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="px-4 py-3 font-mono font-bold text-[#050A1E] whitespace-nowrap">
                                    {{ $draft->ca_number }}
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-bold text-slate-900 block">{{ $draft->project_name ?: 'Draf Pengajuan CA' }}</span>
                                    @if($draft->purpose)
                                        <span class="text-[11px] text-slate-500 block truncate max-w-xs">{{ $draft->purpose }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="badge-retail text-[11px] font-semibold {{ $draft->category_badge_classes }}">
                                        {{ $draft->category_label }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center font-mono">
                                    {{ $draft->items->count() }} item
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-bold text-[#FF3C00] whitespace-nowrap">
                                    Rp {{ number_format($draft->requested_amount, 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-3 font-mono text-slate-500 whitespace-nowrap">
                                    {{ $draft->updated_at->format('d/m/Y H:i') }}
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a href="{{ route('cash-advances.edit', $draft) }}" class="btn-primary py-1.5 px-3 text-xs rounded-full inline-flex items-center gap-1">
                                            <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                            <span>Lanjutkan</span>
                                        </a>
                                        <a href="{{ route('cash-advances.show', $draft) }}" class="btn-secondary py-1.5 px-3 text-xs rounded-full">
                                            Detail
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($drafts->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $drafts->links() }}
                </div>
            @endif
        @endif
    </div>

</div>
@endsection
