@extends('layouts.app')

@section('title', 'Ajukan Cash Advance Baru')
@section('page_title', 'Form Pengajuan Cash Advance')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<style>
    .flatpickr-day.selected, .flatpickr-day.selected:hover {
        background: #FF3C00 !important;
        border-color: #FF3C00 !important;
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

        @php
            $defaultItems = old('items', [
                ['category' => 'material', 'item_name' => '', 'quantity' => 1, 'unit' => 'unit', 'unit_price' => '', 'notes' => ''],
            ]);
            if (!is_array($defaultItems) || count($defaultItems) === 0) {
                $defaultItems = [['category' => 'material', 'item_name' => '', 'quantity' => 1, 'unit' => 'unit', 'unit_price' => '', 'notes' => '']];
            }
            $defaultDueDate = old('due_date', now()->addDays(7)->format('Y-m-d'));
        @endphp
        <form id="ca-create-form" action="{{ route('cash-advances.store') }}" method="POST" enctype="multipart/form-data" class="space-y-6"
            x-data="caCreateForm(@js(old('category', '')), @js($defaultItems), @js($defaultDueDate), @js(old('project_name', '')), @js(old('atasan_id', auth()->user()->manager_id ?? '')), @js(old('purpose', '')))"
            @submit="clearDraft()">
            @csrf

            <!-- Indikator Auto-Save Draft -->
            <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                <div class="flex items-center gap-2 text-slate-600">
                    <span class="w-2 h-2 rounded-full" :class="draftSavedAt ? 'bg-emerald-500' : 'bg-slate-300'"></span>
                    <span x-text="draftSavedAt ? ('Draft formulir tersimpan otomatis (' + draftSavedAt + ')') : 'Auto-save draft formulir aktif'"></span>
                </div>
                <button type="button" x-show="draftSavedAt" @click="resetDraft()"
                    class="text-[11px] font-head font-semibold text-rose-600 hover:text-rose-800 underline">
                    Reset Draft
                </button>
            </div>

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
            <!-- Nama Proyek -->
            <div>
                <label for="project_name_input" class="block text-xs font-head font-bold text-[#050A1E] uppercase tracking-wider mb-1.5">
                    Nama Proyek <span class="text-rose-500">*</span>
                </label>
                <input id="project_name_input" type="text" name="project_name" x-model="projectName" required
                    class="w-full input-commerce"
                    placeholder="Masukkan nama proyek atau kebutuhan...">
                <p class="text-[11px] text-bodygrey mt-1">Kode proyek akan dibuat otomatis oleh sistem.</p>
            </div>

            @if(!auth()->user()->isKaryawan())
            <!-- Upload File Lampiran (Hanya untuk non-Karyawan jika diperlukan) -->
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
            @endif

            <!-- Tujuan Proyek (Catatan Deskripsi Sederhana) -->
            <div>
                <label for="purpose_input" class="block text-xs font-head font-bold text-[#050A1E] uppercase tracking-wider mb-1.5">
                    Catatan / Deskripsi Tujuan Proyek <span class="text-rose-500">*</span>
                </label>
                <textarea id="purpose_input" name="purpose" x-model="purpose" rows="3" required
                    class="w-full input-commerce leading-relaxed"
                    placeholder="Tulis catatan singkat tujuan proyek dan kebutuhan operasional..."></textarea>
            </div>

            <!-- Pilih Atasan & Target Tanggal Selesai Proyek (Kalender) -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <!-- Pilih Atasan Penyetuju -->
                <div>
                    <label for="atasan_id_select" class="block text-xs font-head font-bold text-[#050A1E] uppercase tracking-wider mb-1.5">
                        Atasan Penyetuju (Approve Man) @if(auth()->user()->isKaryawan())<span class="text-rose-500">*</span>@endif
                    </label>
                    @if(auth()->user()->isKaryawan())
                        <select id="atasan_id_select" name="atasan_id" x-model="atasanId" required class="w-full input-commerce bg-white">
                            <option value="">-- Pilih Atasan Anda --</option>
                            @foreach($atasans as $atasan)
                                <option value="{{ $atasan->id }}">
                                    {{ $atasan->name }}@if($atasan->department) ({{ $atasan->department }})@endif
                                </option>
                            @endforeach
                        </select>
                        <p class="text-[11px] text-bodygrey mt-1">Pilih atasan langsung Anda. Atasan & Direktur berhak meninjau dan menyesuaikan RAB sebelum pencairan.</p>
                    @else
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600 flex items-center gap-2">
                            <i data-lucide="shield-check" class="w-4 h-4 text-[#FF3C00] flex-shrink-0"></i>
                            <span>Pengajuan oleh <strong>{{ strtoupper(auth()->user()->role) }}</strong> diteruskan langsung ke <strong>Direktur</strong> untuk persetujuan & transfer.</span>
                        </div>
                    @endif
                </div>

                <!-- Target Waktu Beres Proyek (Kalender) -->
                <div>
                    <label for="due_date_picker" class="block text-xs font-head font-bold text-[#050A1E] uppercase tracking-wider mb-1.5">
                        Target Tanggal Proyek Selesai (Kalender) <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 pointer-events-none">
                            <i data-lucide="calendar-days" class="w-4 h-4 text-[#FF3C00]"></i>
                        </span>
                        <input id="due_date_picker" type="text" name="due_date" x-model="dueDate" required readonly
                            class="w-full pl-10 input-commerce bg-white font-mono font-semibold text-[#050A1E] cursor-pointer"
                            placeholder="Klik untuk pilih tanggal selesai di kalender...">
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 mt-2">
                        <span class="text-[11px] text-slate-500 font-semibold mr-1">Pilih cepat:</span>
                        <button type="button" @click="setQuickDueDate(7)"
                            class="px-2.5 py-1 rounded-full text-[11px] font-head font-semibold border border-slate-200 bg-slate-50 hover:bg-[#FF3C00] hover:text-white hover:border-[#FF3C00] transition">
                            +1 Minggu (7 Hari)
                        </button>
                        <button type="button" @click="setQuickDueDate(14)"
                            class="px-2.5 py-1 rounded-full text-[11px] font-head font-semibold border border-slate-200 bg-slate-50 hover:bg-[#FF3C00] hover:text-white hover:border-[#FF3C00] transition">
                            +2 Minggu (14 Hari)
                        </button>
                        <button type="button" @click="setQuickDueDate(30)"
                            class="px-2.5 py-1 rounded-full text-[11px] font-head font-semibold border border-slate-200 bg-slate-50 hover:bg-[#FF3C00] hover:text-white hover:border-[#FF3C00] transition">
                            +1 Bulan (30 Hari)
                        </button>
                    </div>
                    <p class="text-[11px] text-slate-600 mt-1 font-mono" x-text="dueDateSummary"></p>
                </div>
            </div>

            <!-- Rencana Anggaran Biaya (RAB) By Sistem (Tabel Sederhana ala Excel/Word) -->
            <div class="border border-slate-300 rounded-xl overflow-hidden bg-white">
                <div class="px-4 py-2.5 bg-slate-100 border-b border-slate-300 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <i data-lucide="table" class="w-4 h-4 text-[#FF3C00]"></i>
                        <h3 class="text-xs font-head font-bold uppercase tracking-wider text-[#050A1E] mb-0">
                            Rencana Anggaran Biaya (RAB) <span class="text-rose-500">*</span>
                        </h3>
                    </div>
                    <button type="button" @click="addItem()"
                        class="px-3 py-1 rounded-md bg-[#050A1E] hover:bg-[#FF3C00] text-white text-xs font-head font-semibold inline-flex items-center gap-1 transition">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                        <span>Tambah Baris</span>
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-50 text-slate-700 border-b border-slate-300 font-head uppercase text-[11px]">
                                <th class="border-r border-slate-200 py-2 px-2.5 text-center w-10">No</th>
                                <th class="border-r border-slate-200 py-2 px-2.5 text-left w-40">Kategori</th>
                                <th class="border-r border-slate-200 py-2 px-2.5 text-left min-w-[180px]">Uraian / Nama Item *</th>
                                <th class="border-r border-slate-200 py-2 px-2.5 text-center w-20">Qty *</th>
                                <th class="border-r border-slate-200 py-2 px-2.5 text-left w-24">Satuan *</th>
                                <th class="border-r border-slate-200 py-2 px-2.5 text-right w-36">Harga Satuan (Rp) *</th>
                                <th class="border-r border-slate-200 py-2 px-2.5 text-right w-36">Jumlah (Rp)</th>
                                <th class="border-r border-slate-200 py-2 px-2.5 text-left min-w-[150px]">Keterangan</th>
                                <th class="py-2 px-2 text-center w-12">Hapus</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <template x-for="(item, index) in items" :key="index">
                                <tr class="hover:bg-slate-50/60">
                                    <td class="border-r border-slate-200 py-1.5 px-2 text-center font-mono text-slate-500" x-text="index + 1"></td>
                                    <td class="border-r border-slate-200 p-1">
                                        <select :name="'items[' + index + '][category]'" x-model="item.category" required
                                            class="w-full border border-slate-200 rounded px-2 py-1.5 text-xs bg-white focus:border-[#FF3C00] focus:outline-none">
                                            <option value="material">Material</option>
                                            <option value="transport">Transportasi</option>
                                            <option value="sewa_alat">Sewa Alat</option>
                                            <option value="konsumsi">Konsumsi</option>
                                            <option value="lainnya">Lainnya</option>
                                        </select>
                                    </td>
                                    <td class="border-r border-slate-200 p-1">
                                        <input type="text" :name="'items[' + index + '][item_name]'" x-model="item.item_name" required
                                            class="w-full border border-slate-200 rounded px-2 py-1.5 text-xs focus:border-[#FF3C00] focus:outline-none"
                                            placeholder="Contoh: Kertas A4 80gr">
                                    </td>
                                    <td class="border-r border-slate-200 p-1">
                                        <input type="number" :name="'items[' + index + '][quantity]'" x-model.number="item.quantity" required min="0.01" step="0.01"
                                            class="w-full border border-slate-200 rounded px-2 py-1.5 text-xs font-mono text-center focus:border-[#FF3C00] focus:outline-none">
                                    </td>
                                    <td class="border-r border-slate-200 p-1">
                                        <input type="text" :name="'items[' + index + '][unit]'" x-model="item.unit" required
                                            class="w-full border border-slate-200 rounded px-2 py-1.5 text-xs focus:border-[#FF3C00] focus:outline-none"
                                            placeholder="rim / unit">
                                    </td>
                                    <td class="border-r border-slate-200 p-1">
                                        <input type="number" :name="'items[' + index + '][unit_price]'" x-model.number="item.unit_price" required min="0" step="1"
                                            class="w-full border border-slate-200 rounded px-2 py-1.5 text-xs font-mono text-right focus:border-[#FF3C00] focus:outline-none"
                                            placeholder="50000">
                                    </td>
                                    <td class="border-r border-slate-200 py-1.5 px-2.5 text-right font-mono font-bold text-[#050A1E] whitespace-nowrap bg-slate-50/50"
                                        x-text="formatRupiah(itemSubtotal(item))"></td>
                                    <td class="border-r border-slate-200 p-1">
                                        <input type="text" :name="'items[' + index + '][notes]'" x-model="item.notes"
                                            class="w-full border border-slate-200 rounded px-2 py-1.5 text-xs focus:border-[#FF3C00] focus:outline-none"
                                            placeholder="Opsional...">
                                    </td>
                                    <td class="p-1 text-center">
                                        <button type="button" @click="removeItem(index)" x-show="items.length > 1"
                                            class="p-1.5 text-rose-600 hover:bg-rose-50 rounded transition" title="Hapus baris">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                        <tfoot>
                            <tr class="bg-slate-100 border-t-2 border-slate-300">
                                <td colspan="6" class="border-r border-slate-200 py-2.5 px-3 text-right font-head font-bold text-xs uppercase text-[#050A1E]">
                                    Total Nominal Pengajuan (Akumulasi RAB)
                                </td>
                                <td class="border-r border-slate-200 py-2.5 px-2.5 text-right font-mono font-black text-sm text-[#FF3C00] whitespace-nowrap"
                                    x-text="formatRupiah(totalRab)"></td>
                                <td colspan="2" class="py-2 px-2.5 text-[11px] text-slate-500">Min. Rp 10.000</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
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
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/id.js"></script>
    <script>
        function caCreateForm(initialCategory, initialItems, initialDueDate, initialProjectName, initialAtasanId, initialPurpose) {
            const DRAFT_KEY = 'ca_create_draft_{{ auth()->id() }}';
            const hasOldInput = @json(session()->hasOldInput());

            return {
                selectedCategory: initialCategory || '',
                items: initialItems || [],
                dueDate: initialDueDate || '',
                projectName: initialProjectName || '',
                atasanId: initialAtasanId ? String(initialAtasanId) : '',
                purpose: initialPurpose || '',
                draftSavedAt: '',
                fpInstance: null,

                init() {
                    if (!hasOldInput) {
                        this.restoreDraft();
                    }

                    this.$watch('selectedCategory', () => this.saveDraft());
                    this.$watch('items', () => this.saveDraft(), { deep: true });
                    this.$watch('dueDate', () => this.saveDraft());
                    this.$watch('projectName', () => this.saveDraft());
                    this.$watch('atasanId', () => this.saveDraft());
                    this.$watch('purpose', () => this.saveDraft());

                    this.$nextTick(() => {
                        const el = document.getElementById('due_date_picker');
                        if (el && typeof flatpickr !== 'undefined') {
                            this.fpInstance = flatpickr(el, {
                                locale: 'id',
                                dateFormat: 'Y-m-d',
                                altInput: true,
                                altFormat: 'd F Y',
                                minDate: 'today',
                                defaultDate: this.dueDate,
                                onChange: (selectedDates, dateStr) => {
                                    this.dueDate = dateStr;
                                }
                            });
                        } else if (el) {
                            el.removeAttribute('readonly');
                            el.type = 'date';
                        }
                    });
                },

                saveDraft() {
                    try {
                        const payload = {
                            selectedCategory: this.selectedCategory,
                            items: this.items,
                            dueDate: this.dueDate,
                            projectName: this.projectName,
                            atasanId: this.atasanId,
                            purpose: this.purpose,
                            savedAt: new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' })
                        };
                        localStorage.setItem(DRAFT_KEY, JSON.stringify(payload));
                        this.draftSavedAt = payload.savedAt;
                    } catch (e) {}
                },

                restoreDraft() {
                    try {
                        const raw = localStorage.getItem(DRAFT_KEY);
                        if (!raw) return;
                        const data = JSON.parse(raw);
                        if (data.selectedCategory) this.selectedCategory = data.selectedCategory;
                        if (Array.isArray(data.items) && data.items.length > 0) this.items = data.items;
                        if (data.dueDate) this.dueDate = data.dueDate;
                        if (data.projectName) this.projectName = data.projectName;
                        if (data.atasanId) this.atasanId = String(data.atasanId);
                        if (data.purpose) this.purpose = data.purpose;
                        if (data.savedAt) this.draftSavedAt = data.savedAt;
                    } catch (e) {}
                },

                resetDraft() {
                    this.clearDraft();
                    this.selectedCategory = '';
                    this.projectName = '';
                    this.purpose = '';
                    this.items = [{ category: 'material', item_name: '', quantity: 1, unit: 'unit', unit_price: '', notes: '' }];
                },

                clearDraft() {
                    try {
                        localStorage.removeItem(DRAFT_KEY);
                        this.draftSavedAt = '';
                    } catch (e) {}
                },

                setQuickDueDate(days) {
                    const d = new Date();
                    d.setDate(d.getDate() + days);
                    const yyyy = d.getFullYear();
                    const mm = String(d.getMonth() + 1).padStart(2, '0');
                    const dd = String(d.getDate()).padStart(2, '0');
                    const formatted = `${yyyy}-${mm}-${dd}`;
                    this.dueDate = formatted;
                    if (this.fpInstance) {
                        this.fpInstance.setDate(formatted, true);
                    }
                },

                get dueDateSummary() {
                    if (!this.dueDate) return 'Klik kolom tanggal atau tombol cepat di atas.';
                    const today = new Date();
                    today.setHours(0, 0, 0, 0);
                    const target = new Date(this.dueDate + 'T00:00:00');
                    const diffDays = Math.round((target - today) / (1000 * 60 * 60 * 24));
                    return `Durasi proyek: ${diffDays} hari dari hari ini (beres tanggal ${target.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })})`;
                },

                addItem() {
                    this.items.push({
                        category: 'material',
                        item_name: '',
                        quantity: 1,
                        unit: 'unit',
                        unit_price: '',
                        notes: ''
                    });
                    this.$nextTick(() => {
                        if (typeof lucide !== 'undefined') lucide.createIcons();
                    });
                },

                removeItem(index) {
                    if (this.items.length > 1) {
                        this.items.splice(index, 1);
                    }
                },

                itemSubtotal(item) {
                    const q = parseFloat(item.quantity) || 0;
                    const p = parseFloat(item.unit_price) || 0;
                    return Math.max(0, Math.round(q * p));
                },

                get totalRab() {
                    return this.items.reduce((sum, item) => sum + this.itemSubtotal(item), 0);
                },

                formatRupiah(val) {
                    return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(val || 0));
                }
            };
        }
    </script>
@endpush
