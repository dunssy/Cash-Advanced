@extends('layouts.app')

@section('title', 'Ajukan Cash Advance Baru')
@section('page_title', 'Form Pengajuan Cash Advance')

@push('styles')
<style>
    .ck-editor__editable_inline {
        min-height: 220px;
        border-bottom-left-radius: 12px !important;
        border-bottom-right-radius: 12px !important;
        font-family: var(--td-font-body);
        font-size: 0.875rem;
        line-height: 1.6;
        padding: 0.75rem 1rem !important;
    }
    .ck.ck-toolbar {
        border-top-left-radius: 12px !important;
        border-top-right-radius: 12px !important;
        background-color: #f8fafc !important;
        border-color: #cbd5e1 !important;
    }
    .ck.ck-editor__main > .ck-editor__editable:not(.ck-focused) {
        border-color: #cbd5e1 !important;
    }
    .ck.ck-editor__main > .ck-editor__editable.ck-focused {
        border-color: #FF3C00 !important;
        box-shadow: 0 0 0 1px rgba(255, 60, 0, 0.25) !important;
    }
</style>
@endpush

@section('content')
<div class="w-full space-y-6">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 pb-2 border-bottom">
        <div>
            <a href="{{ route('cash-advances.index') }}" class="btn-secondary btn-sm px-3.5 py-1.5 d-inline-flex align-items-center gap-1.5 fw-semibold shadow-xs rounded-full text-xs font-head transition active:scale-95">
                <i data-lucide="arrow-left" class="w-4 h-4 text-slate-500"></i>
                <span>Kembali ke Daftar CA</span>
            </a>
        </div>
        @if(isset($previewCaNumber))
        <div class="px-3.5 py-1.5 bg-white rounded-full border shadow-xs d-flex align-items-center gap-2">
            <span class="text-muted text-uppercase fw-bold" style="font-size: 11px;">Nomor Dokumen:</span>
            <span class="font-mono fw-bold text-dark text-xs">{{ $previewCaNumber }}</span>
        </div>
        @endif
    </div>

    <div class="card-commerce p-6 sm:p-7 w-full">
        @if(isset($errors) && $errors->any())
            <div class="mb-5 p-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl text-xs font-medium space-y-1">
                <div class="font-bold font-head flex items-center space-x-1.5 text-rose-700">
                    <i data-lucide="alert-circle" class="w-4 h-4 flex-shrink-0"></i>
                    <span>Mohon periksa kembali isian formulir:</span>
                </div>
                <ul class="list-disc list-inside space-y-0.5 pl-2 text-rose-700">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form id="ca-create-form" action="{{ route('cash-advances.store') }}" method="POST" enctype="multipart/form-data" class="space-y-6"
            x-data="{ selectedCategory: @js(old('category', '')) }">
            @csrf

            <!-- Kategori Pengajuan CA (Berwarna: Hijau / Merah / Kuning) -->
            <div>
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <label class="block text-xs font-head font-bold text-[#050A1E] uppercase tracking-wider mb-0">
                        Kategori Pengajuan CA <span class="text-rose-500">*</span>
                    </label>
                    <div class="flex flex-wrap items-center gap-1.5">
                        @foreach(\App\Models\CashAdvance::CATEGORIES as $catKey => $catLabel)
                            @php
                                $style = \App\Models\CashAdvance::CATEGORY_STYLES[$catKey];
                            @endphp
                            <span class="badge-retail text-[11px] font-bold inline-flex items-center gap-1.5 {{ $style['badge'] }}">
                                <span class="w-2 h-2 rounded-full {{ $style['dot'] }}"></span>
                                <span>{{ $style['color_name'] }}: {{ $catLabel }}</span>
                            </span>
                        @endforeach
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    @foreach(\App\Models\CashAdvance::CATEGORIES as $catKey => $catLabel)
                        @php
                            $style = \App\Models\CashAdvance::CATEGORY_STYLES[$catKey];
                        @endphp
                        <label class="relative flex flex-col gap-2 p-3.5 rounded-[14px] border cursor-pointer transition select-none"
                            :class="selectedCategory === '{{ $catKey }}' ? '{{ $style['card_active'] }}' : 'bg-white border-slate-200 hover:border-slate-300 hover:bg-slate-50/70'">
                            <input type="radio" name="category" value="{{ $catKey }}" x-model="selectedCategory" required class="sr-only">
                            <div class="flex items-center justify-between gap-2">
                                <span class="badge-retail text-[10px] font-head font-bold uppercase tracking-wider border {{ $style['badge_pill'] }}">
                                    {{ $style['color_name'] }}
                                </span>
                                <span class="w-2.5 h-2.5 rounded-full transition"
                                    :class="selectedCategory === '{{ $catKey }}' ? '{{ $style['dot'] }} ring-2 ring-offset-1 ring-slate-400' : 'bg-slate-200'"></span>
                            </div>
                            <div class="min-w-0">
                                <span class="block text-xs font-head font-bold text-[#050A1E] leading-snug">{{ $catLabel }}</span>
                                <span class="block text-[11px] text-slate-500 mt-0.5 leading-snug">{{ $style['desc'] }}</span>
                            </div>
                        </label>
                    @endforeach
                </div>
                <p class="text-[11px] text-bodygrey mt-1.5">Pilih warna kategori sesuai kebutuhan pengajuan agar Atasan dapat memfilter CA berdasarkan kategori.</p>
            </div>
            <!-- Nama Proyek (Otomatis dari nama file yang diupload) -->
            <div>
                <label for="project_name_input" class="block text-xs font-head font-bold text-[#050A1E] uppercase tracking-wider mb-1.5">
                    Nama Proyek <span class="text-rose-500">*</span>
                </label>
                <input id="project_name_input" type="text" name="project_name" value="{{ old('project_name') }}" required
                    class="w-full input-commerce"
                    placeholder="Otomatis terisi dari nama file yang diupload, atau ketik manual...">
                <p class="text-[11px] text-bodygrey mt-1">Nama proyek akan menjadi nama file lampiran serta kode proyek otomatis dibuat oleh sistem.</p>
            </div>

            <!-- Upload File Lampiran (Nama file otomatis mengisi Nama Proyek) -->
            <div>
                <label for="ca_attachment_input" class="block text-xs font-head font-bold text-[#050A1E] uppercase tracking-wider mb-1.5">
                    Lampiran Dokumen / Proposal Proyek
                </label>
                <input id="ca_attachment_input" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                    class="w-full input-commerce bg-white text-xs file:mr-3 file:py-1.5 file:px-3.5 file:rounded-full file:border-0 file:text-xs file:font-head file:font-semibold file:bg-[#050A1E] file:text-white hover:file:bg-[#FF3C00] cursor-pointer">
                <p class="text-[11px] text-bodygrey mt-1">
                    Maksimal 1 file (PDF, JPG, PNG, DOC, atau DOCX, maks 10 MB).
                </p>
                <p id="ca_attachment_name" class="text-xs font-mono font-semibold text-[#FF3C00] mt-1"></p>
            </div>


            <!-- Tujuan Proyek (CKEditor 5) -->
            <div>
                <label for="purpose_ckeditor" class="block text-xs font-head font-bold text-[#050A1E] uppercase tracking-wider mb-1.5">
                    Tujuan Proyek <span class="text-rose-500">*</span>
                </label>
                <textarea id="purpose_ckeditor" name="purpose"
                    data-upload-url="{{ route('cash-advances.ckeditor-upload') }}"
                    class="w-full input-commerce leading-relaxed"
                    placeholder="Jelaskan tujuan proyek dan kebutuhan dana operasional...">{{ old('purpose') }}</textarea>
                <p id="purpose_ckeditor_error" class="hidden text-xs font-semibold text-rose-600 mt-1.5">
                    Tujuan proyek wajib diisi sebelum mengirim pengajuan.
                </p>
                <p class="text-[11px] text-bodygrey mt-1">Gunakan editor untuk menyusun poin tujuan proyek atau menyisipkan gambar pendukung langsung di dalam uraian.</p>
            </div>

            <!-- Nominal Pengajuan -->
            <div>
                <label for="requested_amount_input" class="block text-xs font-head font-bold text-[#050A1E] uppercase tracking-wider mb-1.5">
                    Nominal Pengajuan (Rp) <span class="text-rose-500">*</span>
                </label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-xs font-head font-bold text-slate-400">Rp</span>
                    <input id="requested_amount_input" type="number" name="requested_amount" value="{{ old('requested_amount') }}" required min="10000" step="1"
                        class="w-full pl-11 input-commerce font-head font-bold text-[#050A1E]"
                        placeholder="10000000">
                </div>
                <p class="text-[11px] text-bodygrey mt-1">Nominal yang diajukan akan dievaluasi oleh pimpinan sebelum dicairkan Finance.</p>
            </div>

            <div class="pt-3 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-3 border-t border-slate-100">
                <a href="{{ route('cash-advances.index') }}" class="btn-secondary py-2.5 px-4 text-xs text-center justify-center rounded-full">
                    Batal
                </a>
                <button type="submit" class="btn-primary py-2.5 px-5 justify-center rounded-full">
                    <i data-lucide="send" class="w-4 h-4"></i>
                    <span>Kirim Pengajuan CA</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
    @vite(['resources/js/ckeditor-ca.js'])
@endpush
