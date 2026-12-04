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
        <div class="text-xs font-mono fw-bold text-slate-600">
            No: <span class="text-[#050A1E]">{{ $previewCaNumber }}</span>
        </div>
        @endif
    </div>

    <div class="card-commerce p-4 sm:p-7 w-full">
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
            $isEditDraft = isset($cashAdvance) && $cashAdvance->status === 'DRAFT';
            $draftItemsFromDb = $isEditDraft
                ? $cashAdvance->items->map(fn ($item) => [
                    'category' => $item->category,
                    'item_name' => $item->item_name,
                    'quantity' => (float) $item->quantity,
                    'unit' => $item->unit,
                    'unit_price' => (float) $item->unit_price,
                    'notes' => $item->notes ?? '',
                ])->values()->toArray()
                : [];
            $defaultItems = old('items', !empty($draftItemsFromDb) ? $draftItemsFromDb : [
                ['category' => 'material', 'item_name' => '', 'quantity' => 1, 'unit' => 'unit', 'unit_price' => '', 'notes' => ''],
            ]);
            if (!is_array($defaultItems) || count($defaultItems) === 0) {
                $defaultItems = [['category' => 'material', 'item_name' => '', 'quantity' => 1, 'unit' => 'unit', 'unit_price' => '', 'notes' => '']];
            }
            $defaultProjectStartDate = old('project_start_date', $isEditDraft && $cashAdvance->project_start_date ? $cashAdvance->project_start_date->format('Y-m-d') : now()->format('Y-m-d'));
            $defaultDueDate = old('due_date', $isEditDraft && $cashAdvance->due_date ? $cashAdvance->due_date->format('Y-m-d') : now()->addDays(7)->format('Y-m-d'));
            $defaultCategory = old('category', $isEditDraft ? ($cashAdvance->category ?? '') : '');
            $defaultProjectName = old('project_name', $isEditDraft ? ($cashAdvance->project_name === 'Draf Pengajuan CA' ? '' : $cashAdvance->project_name) : '');
            $defaultAtasanId = old('atasan_id', $isEditDraft ? ($cashAdvance->atasan_id ?? auth()->user()->manager_id ?? '') : (auth()->user()->manager_id ?? ''));
            $defaultPurpose = old('purpose', $isEditDraft ? ($cashAdvance->purpose ?? '') : '');
        @endphp
        <form id="ca-create-form" action="{{ $isEditDraft ? route('cash-advances.update', $cashAdvance) : route('cash-advances.store') }}" method="POST" enctype="multipart/form-data" class="space-y-6"
            x-data="caCreateForm(@js($defaultCategory), @js($defaultItems), @js($defaultProjectStartDate), @js($defaultDueDate), @js($defaultProjectName), @js($defaultAtasanId), @js($defaultPurpose), {{ $isEditDraft ? 'true' : 'false' }})">
            @csrf
            @if($isEditDraft)
                @method('PUT')
            @endif

            <!-- Kategori Pengajuan CA -->
            <div>
                <label class="block text-xs font-head font-semibold text-[#050A1E] mb-2">
                    Kategori Pengajuan CA <span class="text-rose-500">*</span>
                </label>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    @foreach(\App\Models\CashAdvance::CATEGORIES as $catKey => $catLabel)
                        @php
                            $style = \App\Models\CashAdvance::CATEGORY_STYLES[$catKey];
                        @endphp
                        <label class="relative flex flex-col gap-2 p-3.5 rounded-[14px] border cursor-pointer transition select-none focus-within:ring-2 focus-within:ring-[#FF3C00] focus-within:ring-offset-2"
                            :class="selectedCategory === '{{ $catKey }}' ? '{{ $style['card_active'] }}' : 'bg-white border-slate-200 hover:border-slate-300 hover:bg-slate-50/70'">
                            <input type="radio" name="category" value="{{ $catKey }}" x-model="selectedCategory" required class="sr-only">
                            <div class="flex items-center justify-between gap-2">
                                <span class="badge-retail text-xs font-head font-bold border {{ $style['badge_pill'] }}">
                                    {{ $style['color_name'] }}
                                </span>
                                <span class="w-2.5 h-2.5 rounded-full transition"
                                    :class="selectedCategory === '{{ $catKey }}' ? '{{ $style['dot'] }} ring-2 ring-offset-1 ring-slate-400' : 'bg-slate-200'"></span>
                            </div>
                            <div class="min-w-0">
                                <span class="block text-xs font-head font-bold text-[#050A1E] leading-snug">{{ $catLabel }}</span>
                                <span class="block text-xs text-slate-500 mt-0.5 leading-snug">{{ $style['desc'] }}</span>
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>
            <!-- Nama Proyek -->
            <div>
                <label for="project_name_input" class="block text-xs font-head font-bold text-[#050A1E] mb-1.5">
                    Nama Proyek <span class="text-rose-500">*</span>
                </label>
                <input id="project_name_input" type="text" name="project_name" x-model="projectName" required
                    class="w-full input-commerce"
                    placeholder="Masukkan nama proyek atau kebutuhan...">
            </div>

            <!-- Tujuan Proyek (Catatan Deskripsi Sederhana) -->
            <div>
                <label for="purpose_input" class="block text-xs font-head font-semibold text-[#050A1E] mb-1.5">
                    Tujuan Proyek <span class="text-rose-500">*</span>
                </label>
                <textarea id="purpose_input" name="purpose" x-model="purpose" rows="3" required
                    class="w-full input-commerce leading-relaxed"
                    placeholder="Jelaskan tujuan proyek dan kebutuhan dananya..."></textarea>
            </div>

            <!-- Pilih Atasan, Tanggal Proyek Dimulai, & Target Tanggal Selesai Proyek -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-5 items-start">
                <!-- Pilih Atasan Penyetuju -->
                <div class="md:col-span-2 lg:col-span-5">
                    <label for="atasan_id_select" class="block text-xs font-head font-bold text-[#050A1E] mb-1.5 whitespace-nowrap">
                        Atasan Penyetuju @if(auth()->user()->isKaryawan())<span class="text-rose-500">*</span>@endif
                    </label>
                    @if(auth()->user()->isKaryawan())
                        @php
                            $approverList = ($atasans ?? auth()->user()->allowedApprovers())->values();
                        @endphp
                        @if($approverList->count() === 1)
                            @php $lockedAtasan = $approverList->first(); @endphp
                            <input type="hidden" name="atasan_id" value="{{ $lockedAtasan->id }}">
                            <div class="w-full input-commerce bg-slate-100 text-slate-800 flex items-center justify-between gap-2 cursor-not-allowed select-none">
                                <span class="truncate font-semibold">
                                    {{ $lockedAtasan->name }}@if($lockedAtasan->department) ({{ $lockedAtasan->department }})@endif
                                </span>
                                <i data-lucide="lock" class="w-3.5 h-3.5 text-slate-500 flex-shrink-0" title="Atasan ditetapkan oleh Direktur"></i>
                            </div>
                        @elseif($approverList->count() > 1)
                            <select id="atasan_id_select" name="atasan_id" x-model="atasanId" required class="w-full input-commerce bg-white">
                                @foreach($approverList as $atasan)
                                    <option value="{{ $atasan->id }}">
                                        {{ $atasan->name }}@if($atasan->department) ({{ $atasan->department }})@endif
                                    </option>
                                @endforeach
                            </select>
                        @else
                            <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800">
                                Belum ada Atasan penyetuju yang ditetapkan oleh Direktur.
                            </div>
                        @endif
                    @else
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600 flex items-center gap-2">
                            <i data-lucide="shield-check" class="w-4 h-4 text-[#FF3C00] flex-shrink-0"></i>
                            <span>Pengajuan <strong>{{ strtoupper(auth()->user()->role) }}</strong> langsung diteruskan ke <strong>Direktur</strong>.</span>
                        </div>
                    @endif
                </div>

                <!-- Tanggal Proyek Dimulai -->
                <div class="lg:col-span-3">
                    <label for="project_start_date_picker" class="block text-xs font-head font-semibold text-[#050A1E] mb-1.5 whitespace-nowrap">
                        Tanggal Proyek Dimulai <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 pointer-events-none">
                            <i data-lucide="calendar" class="w-4 h-4 text-[#FF3C00]"></i>
                        </span>
                        <input id="project_start_date_picker" type="text" name="project_start_date" x-model="projectStartDate" required readonly
                            class="w-full pl-10 input-commerce bg-white font-mono font-semibold text-[#050A1E] cursor-pointer"
                            placeholder="Pilih tanggal mulai...">
                    </div>
                </div>

                <!-- Target Tanggal Proyek Selesai -->
                <div class="lg:col-span-4">
                    <label for="due_date_picker" class="block text-xs font-head font-semibold text-[#050A1E] mb-1.5 whitespace-nowrap">
                        Target Tanggal Proyek Selesai <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 pointer-events-none">
                            <i data-lucide="calendar-days" class="w-4 h-4 text-[#FF3C00]"></i>
                        </span>
                        <input id="due_date_picker" type="text" name="due_date" x-model="dueDate" required readonly
                            class="w-full pl-10 input-commerce bg-white font-mono font-semibold text-[#050A1E] cursor-pointer"
                            placeholder="Pilih tanggal selesai...">
                    </div>
                    <p class="text-[11px] text-slate-600 mt-1 font-mono" x-text="dueDateSummary"></p>
                </div>
            </div>

            <!-- Rencana Anggaran Biaya (RAB) By Sistem (Tabel Sederhana ala Excel/Word) -->
            <div class="border border-slate-300 rounded-xl overflow-hidden bg-white">
                <div class="px-4 py-2.5 bg-slate-100 border-b border-slate-300 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <i data-lucide="table" class="w-4 h-4 text-[#FF3C00]"></i>
                        <h3 class="text-xs font-head font-bold text-[#050A1E] mb-0">
                            Rencana Anggaran Biaya (RAB) <span class="text-rose-500">*</span>
                        </h3>
                    </div>
                    <button type="button" @click="addItem()"
                        class="min-h-[44px] sm:min-h-[36px] px-3.5 py-2 rounded-md bg-[#050A1E] hover:bg-[#FF3C00] text-white text-xs font-head font-semibold inline-flex items-center gap-1.5 transition">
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
                                            class="w-full border border-slate-200 rounded px-2 py-1.5 text-xs bg-white focus:border-[#FF3C00] focus:ring-2 focus:ring-[#FF3C00]/25">
                                            <option value="material">Material</option>
                                            <option value="transport">Transportasi</option>
                                            <option value="sewa_alat">Sewa Alat</option>
                                            <option value="konsumsi">Konsumsi</option>
                                            <option value="lainnya">Lainnya</option>
                                        </select>
                                    </td>
                                    <td class="border-r border-slate-200 p-1">
                                        <input type="text" :name="'items[' + index + '][item_name]'" x-model="item.item_name" required
                                            class="w-full border border-slate-200 rounded px-2 py-1.5 text-xs focus:border-[#FF3C00] focus:ring-2 focus:ring-[#FF3C00]/25"
                                            placeholder="Contoh: Kertas A4 80gr">
                                    </td>
                                    <td class="border-r border-slate-200 p-1">
                                        <input type="number" :name="'items[' + index + '][quantity]'" x-model.number="item.quantity" required min="0.01" step="0.01"
                                            class="w-full border border-slate-200 rounded px-2 py-1.5 text-xs font-mono text-center focus:border-[#FF3C00] focus:ring-2 focus:ring-[#FF3C00]/25">
                                    </td>
                                    <td class="border-r border-slate-200 p-1">
                                        <input type="text" :name="'items[' + index + '][unit]'" x-model="item.unit" required
                                            class="w-full border border-slate-200 rounded px-2 py-1.5 text-xs focus:border-[#FF3C00] focus:ring-2 focus:ring-[#FF3C00]/25"
                                            placeholder="rim / unit">
                                    </td>
                                    <td class="border-r border-slate-200 p-1">
                                        <input type="number" :name="'items[' + index + '][unit_price]'" x-model.number="item.unit_price" required min="0" step="1"
                                            class="w-full border border-slate-200 rounded px-2 py-1.5 text-xs font-mono text-right focus:border-[#FF3C00] focus:ring-2 focus:ring-[#FF3C00]/25"
                                            placeholder="50000">
                                    </td>
                                    <td class="border-r border-slate-200 py-1.5 px-2.5 text-right font-mono font-bold text-[#050A1E] whitespace-nowrap bg-slate-50/50"
                                        x-text="formatRupiah(itemSubtotal(item))"></td>
                                    <td class="border-r border-slate-200 p-1">
                                        <input type="text" :name="'items[' + index + '][notes]'" x-model="item.notes"
                                            class="w-full border border-slate-200 rounded px-2 py-1.5 text-xs focus:border-[#FF3C00] focus:ring-2 focus:ring-[#FF3C00]/25"
                                            placeholder="Opsional...">
                                    </td>
                                    <td class="p-1 text-center">
                                        <button type="button" @click="removeItem(index)" x-show="items.length > 1"
                                            class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] inline-flex items-center justify-center p-1.5 text-rose-600 hover:bg-rose-50 rounded transition" title="Hapus baris" aria-label="Hapus baris">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                        <tfoot>
                            <tr class="bg-slate-100 border-t-2 border-slate-300">
                                <td colspan="6" class="border-r border-slate-200 py-2.5 px-3 text-right font-head font-bold text-xs uppercase text-[#050A1E]">
                                    Total RAB
                                </td>
                                <td class="border-r border-slate-200 py-2.5 px-2.5 text-right font-mono font-black text-sm text-[#FF3C00] whitespace-nowrap"
                                    x-text="formatRupiah(totalRab)"></td>
                                <td colspan="2" class="py-2 px-2.5 text-[11px] text-slate-500">Min. Rp 10.000</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <div class="pt-3 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5 sm:gap-3 border-t border-slate-100">
                <a href="{{ $isEditDraft ? route('cash-advances.show', $cashAdvance) : route('cash-advances.index') }}" class="btn-secondary py-2.5 px-4 text-xs text-center justify-center rounded-full w-full sm:w-auto">
                    Batal
                </a>
                <button type="submit" name="submit_action" value="draft" formnovalidate class="btn-dark py-2.5 px-5 text-xs justify-center rounded-full inline-flex items-center gap-1.5 w-full sm:w-auto">
                    <i data-lucide="save" class="w-4 h-4 text-amber-400"></i>
                    <span>Simpan Draf</span>
                </button>
                <button type="submit" name="submit_action" value="submit" class="btn-primary py-2.5 px-5 justify-center rounded-full inline-flex items-center gap-1.5 w-full sm:w-auto">
                    <i data-lucide="send" class="w-4 h-4"></i>
                    <span>Submit Pengajuan CA</span>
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
        function caCreateForm(initialCategory, initialItems, initialProjectStartDate, initialDueDate, initialProjectName, initialAtasanId, initialPurpose, isEditDraft = false) {
            return {
                selectedCategory: initialCategory || '',
                items: initialItems || [],
                projectStartDate: initialProjectStartDate || '',
                dueDate: initialDueDate || '',
                projectName: initialProjectName || '',
                atasanId: initialAtasanId ? String(initialAtasanId) : '',
                purpose: initialPurpose || '',
                fpStartInstance: null,
                fpInstance: null,

                init() {
                    this.$watch('projectStartDate', (val) => {
                        if (this.fpInstance && val) {
                            const todayStr = new Date().toISOString().slice(0, 10);
                            const minDue = val > todayStr ? val : todayStr;
                            this.fpInstance.set('minDate', minDue);
                            if (this.dueDate && this.dueDate < minDue) {
                                this.dueDate = minDue;
                                this.fpInstance.setDate(minDue, true);
                            }
                        }
                    });

                    this.$nextTick(() => {
                        const startEl = document.getElementById('project_start_date_picker');
                        if (startEl && typeof flatpickr !== 'undefined') {
                            this.fpStartInstance = flatpickr(startEl, {
                                locale: 'id',
                                dateFormat: 'Y-m-d',
                                altInput: true,
                                altFormat: 'd F Y',
                                defaultDate: this.projectStartDate,
                                onChange: (selectedDates, dateStr) => {
                                    this.projectStartDate = dateStr;
                                }
                            });
                        } else if (startEl) {
                            startEl.removeAttribute('readonly');
                            startEl.type = 'date';
                        }

                        const el = document.getElementById('due_date_picker');
                        if (el && typeof flatpickr !== 'undefined') {
                            const todayStr = new Date().toISOString().slice(0, 10);
                            const minDue = (this.projectStartDate && this.projectStartDate > todayStr) ? this.projectStartDate : 'today';
                            this.fpInstance = flatpickr(el, {
                                locale: 'id',
                                dateFormat: 'Y-m-d',
                                altInput: true,
                                altFormat: 'd F Y',
                                minDate: minDue,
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

                get dueDateSummary() {
                    if (!this.dueDate) return 'Klik kolom tanggal di atas.';
                    const start = this.projectStartDate ? new Date(this.projectStartDate + 'T00:00:00') : new Date();
                    start.setHours(0, 0, 0, 0);
                    const target = new Date(this.dueDate + 'T00:00:00');
                    const diffDays = Math.round((target - start) / (1000 * 60 * 60 * 24));
                    return `Durasi proyek: ${diffDays} hari (${start.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })} - ${target.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })})`;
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
