@extends('layouts.app')

@section('title', 'Catat Pengeluaran Struk - ' . $cashAdvance->ca_number)
@section('page_title', 'Catat Pengeluaran Struk')

@section('content')
<div class="w-full" x-data="expenseForm()">
    <!-- Top Navigation -->
    <div class="mb-4 pb-2 border-b border-slate-200">
        <a href="{{ route('cash-advances.show', $cashAdvance) }}" class="btn-secondary btn-sm px-3.5 py-1.5 d-inline-flex align-items-center gap-1.5 fw-semibold shadow-xs rounded-full text-xs font-head transition active:scale-95">
            <i data-lucide="arrow-left" class="w-4 h-4 text-slate-500"></i>
            <span>Kembali ke CA {{ $cashAdvance->ca_number }}</span>
        </a>
    </div>

    <!-- Saldo Header Widget (PT Technodrives Navy Summary Band) -->
    <div class="mb-5 p-4 sm:p-5 rounded-[15px] bg-[#050A1E] text-white border border-cardborder shadow-md flex flex-col sm:flex-row sm:items-center justify-between gap-3 sm:gap-4">
        <div class="min-w-0">
            <span class="text-xs text-[#FF3C00] uppercase tracking-wider block font-head font-bold">
                <span x-show="numericAmount === 0">Sisa Saldo Kas Aktif</span>
                <span x-show="numericAmount > 0 && !isTalangan" x-cloak>Estimasi Sisa Saldo Setelah Transaksi</span>
                <span x-show="numericAmount > 0 && isTalangan" x-cloak>Sisa Saldo Kas Aktif (Talangan)</span>
            </span>
            <span class="text-xl sm:text-2xl font-head font-bold mt-0.5 block transition-colors"
                :class="isOverBalance ? 'text-rose-400' : 'text-white'">
                Rp <span x-text="formatRupiah(remainingBalance)">{{ \App\Support\Money::format($cashAdvance->current_balance) }}</span>
            </span>
            <span x-show="numericAmount > 0 && !isTalangan" x-cloak class="text-[11px] font-mono text-slate-300 mt-0.5 block">
                Saldo awal Rp {{ \App\Support\Money::format($cashAdvance->current_balance) }} &minus; Rp <span x-text="formatRupiah(numericAmount)"></span>
            </span>
        </div>
        <div class="min-w-0 text-left sm:text-right">
            <span class="text-xs text-slate-600 uppercase font-semibold block font-head">Proyek</span>
            <span class="text-xs font-bold text-white max-w-xs sm:max-w-md truncate block font-head">{{ $cashAdvance->project_name }}</span>
            <span class="text-xs font-mono text-[#FF3C00] block">{{ $cashAdvance->ca_number }}</span>
        </div>
    </div>

    <div class="card-commerce p-4 sm:p-6 lg:p-7 w-full">
        <form action="{{ route('expenses.store', $cashAdvance) }}" method="POST" enctype="multipart/form-data" class="space-y-5">
            @csrf

            @if($cashAdvance->items->isNotEmpty())
                <!-- 0. Pilih Item RAB yang Sudah Diajukan -->
                <div class="space-y-1.5">
                    <label for="rab-item-select" class="block text-xs font-bold text-retail-ink mb-0">
                        Item RAB (Opsional)
                    </label>
                    <select name="cash_advance_item_id" id="rab-item-select" x-model="selectedRabId" @change="onSelectRabItem()"
                        class="w-full input-commerce bg-white text-xs">
                        <option value="">Pengeluaran di luar RAB</option>
                        @foreach($cashAdvance->items as $rabItem)
                            @php
                                $realized = $rabItem->realized_amount;
                                $remaining = max(0, (float) $rabItem->subtotal - $realized);
                            @endphp
                            <option value="{{ $rabItem->id }}"
                                data-category="{{ $rabItem->category }}"
                                data-name="{{ $rabItem->item_name }}"
                                data-subtotal="{{ (float) $rabItem->subtotal }}"
                                data-remaining="{{ $remaining }}"
                                {{ (string) old('cash_advance_item_id') === (string) $rabItem->id ? 'selected' : '' }}>
                                {{ $rabItem->item_name }} ({{ $rabItem->category_label }}) • Anggaran: Rp {{ \App\Support\Money::format($rabItem->subtotal) }} • Sisa: Rp {{ \App\Support\Money::format($remaining) }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <!-- 1. Tanggal Transaksi -->
            <div>
                <label class="block text-xs font-bold text-retail-ink mb-1.5">
                    Tanggal Transaksi <span class="text-rose-500">*</span>
                </label>
                @php
                    $minDate = $cashAdvance->disbursed_at ? $cashAdvance->disbursed_at->format('Y-m-d') : '2020-01-01';
                @endphp
                <input type="date" name="transaction_date" value="{{ old('transaction_date', date('Y-m-d')) }}" max="{{ date('Y-m-d') }}" min="{{ $minDate }}" required
                    class="w-full input-commerce font-mono">
            </div>

            <!-- 2. Nominal Pengeluaran -->
            <div>
                <label class="block text-xs font-bold text-retail-ink mb-1.5">
                    Nominal Transaksi (Rp) <span class="text-rose-500">*</span>
                </label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-xs font-mono font-bold text-slate-500">Rp</span>
                    <input type="hidden" name="amount" :value="amount">
                    <input type="text" inputmode="decimal" autocomplete="off" :value="formatAmount(amount)" @input="updateAmount($event)" required
                        class="w-full pl-11 input-commerce font-mono font-bold text-sm sm:text-base text-retail-ink"
                        :class="isOverBalance ? 'border-rose-500 bg-rose-50/50' : ''"
                        placeholder="Contoh: 150.000 atau 150.000,50">
                </div>

                <!-- Live Saldo Guard Alert -->
                <div x-show="isOverBalance" x-cloak 
                    x-transition:enter="transition ease-out duration-150 transform"
                    x-transition:enter-start="opacity-0 -translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-100 transform"
                    x-transition:leave-start="opacity-100 translate-y-0"
                    x-transition:leave-end="opacity-0 -translate-y-1"
                    class="mt-2.5 p-4 bg-rose-50 border border-rose-300 rounded-xl text-xs text-rose-900 flex items-start space-x-3">
                    <i data-lucide="alert-octagon" class="w-4 h-4 text-rose-600 flex-shrink-0 mt-0.5"></i>
                    <div class="leading-relaxed">
                        <span class="font-bold">Saldo Anda tidak cukup.</span> Sisa kas: <strong class="font-mono">Rp {{ \App\Support\Money::format($cashAdvance->current_balance) }}</strong>. Kurangi nominal, ajukan Top-Up, atau pilih <strong>Talangan Pribadi</strong> di bawah jika Anda membayar dengan uang sendiri.
                    </div>
                </div>
            </div>

            <!-- 3. Kategori Pengeluaran -->
            <div>
                <label class="block text-xs font-bold text-retail-ink mb-1.5">
                    Kategori Pengeluaran <span class="text-rose-500">*</span>
                </label>
                <select name="category" x-model="category" required class="w-full input-commerce">
                    <option value="" disabled>-- Pilih Kategori --</option>
                    <option value="material" {{ old('category') === 'material' ? 'selected' : '' }}>Material & Perlengkapan</option>
                    <option value="transport" {{ old('category') === 'transport' ? 'selected' : '' }}>Transportasi & Bensin</option>
                    <option value="sewa_alat" {{ old('category') === 'sewa_alat' ? 'selected' : '' }}>Sewa Alat</option>
                    <option value="konsumsi" {{ old('category') === 'konsumsi' ? 'selected' : '' }}>Konsumsi & Penginapan Tim</option>
                    <option value="lainnya" {{ old('category') === 'lainnya' ? 'selected' : '' }}>Lain-lain Operasional</option>
                </select>
            </div>

            <!-- 4. Keterangan Barang / Jasa -->
            <div>
                <label class="block text-xs font-bold text-retail-ink uppercase tracking-wider mb-1.5">
                    Keterangan Pengeluaran <span class="text-rose-500">*</span>
                </label>
                <input type="text" name="description" x-model="description" required
                    class="w-full input-commerce"
                    placeholder="Contoh: Beli kabel ducting & konektor MC4 10 pcs">
            </div>

            <!-- 5. Nama Vendor & No Faktur -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase tracking-wider mb-1.5">
                        Nama Toko / Vendor <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" name="vendor_name" value="{{ old('vendor_name') }}" required
                        class="w-full input-commerce"
                        placeholder="Contoh: Toko Listrik Terang Abadi">
                </div>
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase tracking-wider mb-1.5">
                        No. Faktur / NPWP Vendor (Opsional)
                    </label>
                    <input type="text" name="vendor_tax_number" value="{{ old('vendor_tax_number') }}"
                        class="w-full input-commerce font-mono"
                        placeholder="Contoh: 01.234.567.8-901.000">
                </div>
            </div>

            <!-- 6. Catatan Tambahan (Opsional) -->
            <div>
                <label class="block text-xs font-bold text-retail-ink uppercase tracking-wider mb-1.5">
                    Catatan Tambahan (Opsional)
                </label>
                <textarea name="notes" rows="2" class="w-full input-commerce text-xs"
                    placeholder="Catatan pendukung terkait transaksi ini...">{{ old('notes') }}</textarea>
            </div>

            <!-- 7. Toggle Opsi Khusus: Tanpa Struk & Talangan Pribadi -->
            <div class="space-y-3 pt-2 border-t border-slate-100">
                <span class="block text-xs font-bold text-retail-ink uppercase tracking-wider">Kondisi Khusus Transaksi:</span>

                <!-- Checkbox Talangan Pribadi -->
                <label class="flex items-start space-x-3 p-3 bg-amber-50/70 border border-amber-200 rounded-xl cursor-pointer hover:bg-amber-50 transition">
                    <input type="checkbox" name="is_talangan" value="1" x-model="isTalangan"
                        class="mt-0.5 rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                    <div>
                        <span class="text-xs font-bold text-amber-900 block font-head">Talangan Pribadi</span>
                        <span class="text-xs text-amber-800 block font-body">
                            Pakai uang pribadi saat saldo kas habis (diganti saat settlement).
                        </span>
                    </div>
                </label>

                <!-- Input Alasan Darurat jika Talangan dicentang -->
                <div x-show="isTalangan" x-cloak class="p-3 bg-amber-50 rounded-xl border border-amber-300 space-y-2">
                    <label class="block text-xs font-bold text-amber-950 uppercase">
                        Alasan Kondisi Darurat Talangan <span class="text-rose-500">*</span>
                    </label>
                    <textarea name="talangan_emergency_reason" rows="2"
                        class="w-full input-commerce bg-white"
                        placeholder="Contoh: Pekerjaan malam hari butuh genset tambahan, saldo kas habis dan bank sudah tutup...">{{ old('talangan_emergency_reason') }}</textarea>
                </div>

                <!-- Checkbox Tanpa Struk Fisik -->
                <label class="flex items-start space-x-3 p-3 bg-slate-50 border border-slate-200 rounded-xl cursor-pointer hover:bg-slate-100 transition">
                    <input type="checkbox" name="is_lost_receipt" value="1" x-model="isLostReceipt"
                        class="mt-0.5 rounded border-slate-300 text-slate-800 focus:ring-slate-500">
                    <div>
                        <span class="text-xs font-bold text-slate-800 block font-head">Tanpa Struk Fisik</span>
                        <span class="text-xs text-slate-600 block font-body">
                            Wajib unggah surat pernyataan bermaterai.
                        </span>
                    </div>
                </label>
            </div>

            <!-- 8. Upload File: Struk Foto ATAU Surat Pernyataan -->
            <div class="pt-2 border-t border-slate-100">
                <!-- Jika Lost Receipt: Upload Surat Pernyataan -->
                <div x-show="isLostReceipt" x-cloak class="space-y-3">
                    <label class="block text-xs font-bold text-retail-ink uppercase tracking-wider">
                        Unggah Surat Pernyataan Kehilangan Struk (Bertanda Tangan &amp; Bermaterai) <span class="text-rose-500">*</span>
                    </label>

                    <!-- Input file utama yang dikirim ke server -->
                    <input type="file" name="lost_receipt_statement_file" id="lost-receipt-main-input" accept="image/*,.pdf" class="hidden">
                    <!-- Input picker galeri atau dokumen PDF -->
                    <input type="file" id="lost-receipt-picker-input" accept="image/*,.pdf" class="hidden">

                    <div class="flex flex-wrap items-center gap-2.5">
                        <button type="button" id="btn-open-lost-receipt"
                            class="btn-brand py-2.5 px-4 text-xs inline-flex items-center gap-2 rounded-xl shadow-xs">
                            <i data-lucide="image" class="w-4 h-4"></i>
                            <span>Pilih Foto atau PDF dari Galeri</span>
                        </button>
                        <span id="lost-receipt-counter" class="text-xs font-mono text-slate-500 ml-auto">0/1 file dipilih</span>
                    </div>

                    <!-- Preview Thumbnail Surat Pernyataan -->
                    <div id="lost-receipt-preview-grid" class="hidden grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3 pt-1"></div>

                    <p class="text-xs text-slate-600">
                        Pilih 1 foto atau berkas PDF surat pernyataan yang bertanda tangan dan bermaterai.
                    </p>
                </div>

                <!-- Jika Normal: Upload Foto Struk / Nota (Maksimal 5) -->
                <div x-show="!isLostReceipt" class="space-y-3">
                    <label class="block text-xs font-bold text-retail-ink uppercase tracking-wider">
                        Foto Struk Transaksi (1-5 Foto atau PDF) <span class="text-rose-500">*</span>
                    </label>

                    <!-- Input file utama yang dikirim ke server -->
                    <input type="file" name="receipts[]" id="receipts-main-input" multiple accept="image/*,.pdf" class="hidden">
                    <!-- Input khusus galeri atau dokumen PDF -->
                    <input type="file" id="receipts-gallery-input" multiple accept="image/*,.pdf" class="hidden">

                    <div class="flex flex-wrap items-center gap-2.5">
                        <button type="button" id="btn-open-gallery"
                            class="btn-brand py-2.5 px-4 text-xs inline-flex items-center gap-2 rounded-xl shadow-xs">
                            <i data-lucide="image" class="w-4 h-4"></i>
                            <span>Pilih Foto atau PDF dari Galeri</span>
                        </button>
                        <span id="receipts-counter" class="text-xs font-mono text-slate-500 ml-auto">0/5 file dipilih</span>
                    </div>

                    <!-- Preview Thumbnail Struk -->
                    <div id="receipts-preview-grid" class="hidden grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3 pt-1"></div>
                </div>
            </div>

            <!-- Tombol Aksi -->
            <div class="pt-3 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-3 border-t border-slate-100">
                <a href="{{ route('cash-advances.show', $cashAdvance) }}" class="btn-secondary py-2.5 px-5 text-xs text-center justify-center rounded-full">
                    Batal
                </a>
                <button type="submit" class="btn-brand py-2.5 px-6 justify-center rounded-full disabled:opacity-50 disabled:cursor-not-allowed" :disabled="isOverBalance">
                    <i data-lucide="check" class="w-4 h-4"></i>
                    <span>Simpan Pengeluaran</span>
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function expenseForm() {
    return {
        selectedRabId: @json((string) old('cash_advance_item_id', '')),
        category: @json((string) old('category', '')),
        description: @json((string) old('description', '')),
        displayAmount: @json(old('amount') ? \App\Support\Money::format(old('amount')) : ''),
        amount: @json((string) old('amount', '')),
        isTalangan: {{ old('is_talangan') ? 'true' : 'false' }},
        isLostReceipt: {{ old('is_lost_receipt') ? 'true' : 'false' }},
        currentBalance: {{ (float) $cashAdvance->current_balance }},
        onSelectRabItem() {
            const select = document.getElementById('rab-item-select');
            if (!select) return;
            const opt = select.options[select.selectedIndex];
            if (!opt || !opt.value) return;
            const cat = opt.getAttribute('data-category');
            const name = opt.getAttribute('data-name');
            const remaining = parseFloat(opt.getAttribute('data-remaining'));
            const subtotal = parseFloat(opt.getAttribute('data-subtotal'));
            const prefill = Number.isFinite(remaining) && remaining > 0
                ? remaining
                : (Number.isFinite(subtotal) && subtotal > 0 ? subtotal : 0);

            if (cat) this.category = cat;
            if (name) this.description = name;
            if (prefill > 0) {
                this.amount = String(prefill);
                this.displayAmount = this.formatRupiah(prefill);
            }
        },
        get numericAmount() {
            const n = parseFloat(this.amount);
            return Number.isFinite(n) && n > 0 ? n : 0;
        },
        get remainingBalance() {
            if (this.isTalangan) return this.currentBalance;
            return Math.max(0, Math.round((this.currentBalance - this.numericAmount) * 100) / 100);
        },
        get isOverBalance() {
            if (this.isTalangan) return false;
            return this.numericAmount > this.currentBalance;
        },
        formatRupiah(val) {
            const num = Math.round((parseFloat(val) || 0) * 100) / 100;
            const hasDec = Math.abs(num - Math.round(num)) >= 0.005;
            return num.toLocaleString('id-ID', {
                minimumFractionDigits: hasDec ? 2 : 0,
                maximumFractionDigits: 2
            });
        },
        formatAmount() {
            return this.displayAmount;
        },
        updateAmount(e) {
            let raw = String(e.target.value || '').replace(/[^0-9.,]/g, '');
            if (raw.includes(',')) {
                const parts = raw.split(',');
                const intDigits = parts[0].replace(/\./g, '').replace(/^0+(?=\d)/, '');
                const decDigits = parts.slice(1).join('').replace(/\./g, '').slice(0, 2);
                const intFormatted = intDigits ? intDigits.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '0';
                this.displayAmount = intFormatted + ',' + decDigits;
                this.amount = (intDigits || '0') + (decDigits ? '.' + decDigits : '');
            } else {
                const dotCount = (raw.match(/\./g) || []).length;
                const lastDotIdx = raw.lastIndexOf('.');
                const afterLastDot = lastDotIdx >= 0 ? raw.slice(lastDotIdx + 1) : '';
                if (dotCount === 1 && afterLastDot.length <= 2 && raw.length > 0) {
                    const intDigits = raw.slice(0, lastDotIdx).replace(/^0+(?=\d)/, '');
                    const intFormatted = intDigits ? intDigits.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '0';
                    this.displayAmount = intFormatted + ',' + afterLastDot;
                    this.amount = (intDigits || '0') + (afterLastDot ? '.' + afterLastDot : '');
                } else {
                    const intDigits = raw.replace(/\./g, '').replace(/^0+(?=\d)/, '');
                    this.displayAmount = intDigits ? intDigits.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '';
                    this.amount = intDigits;
                }
            }
            e.target.value = this.displayAmount;
        }
    };
}

document.addEventListener('DOMContentLoaded', function () {
    function initFileUploader({ mainInputId, pickerInputId, buttonId, previewGridId, counterId, maxFiles, maxAlert }) {
        const mainInput = document.getElementById(mainInputId);
        const pickerInput = document.getElementById(pickerInputId);
        const btnOpen = document.getElementById(buttonId);
        const previewGrid = document.getElementById(previewGridId);
        const counterEl = document.getElementById(counterId);

        if (!mainInput || !pickerInput || !btnOpen || !previewGrid || !counterEl) {
            return;
        }

        let selectedFiles = [];

        function syncMainInput() {
            const dt = new DataTransfer();
            selectedFiles.forEach((file) => dt.items.add(file));
            mainInput.files = dt.files;
            counterEl.textContent = `${selectedFiles.length}/${maxFiles} file dipilih`;
            renderPreviews();
        }

        function addFiles(fileList) {
            const incoming = Array.from(fileList || []);
            if (maxFiles === 1 && incoming.length > 0) {
                selectedFiles = [incoming[0]];
                syncMainInput();
                return;
            }
            for (const file of incoming) {
                if (selectedFiles.length >= maxFiles) {
                    alert(maxAlert);
                    break;
                }
                selectedFiles.push(file);
            }
            syncMainInput();
        }

        function renderPreviews() {
            previewGrid.innerHTML = '';
            if (selectedFiles.length === 0) {
                previewGrid.classList.add('hidden');
                return;
            }
            previewGrid.classList.remove('hidden');

            selectedFiles.forEach((file, idx) => {
                const card = document.createElement('div');
                card.className = 'relative border border-slate-200 rounded-xl bg-slate-50 overflow-hidden p-1.5 flex flex-col items-center';

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'absolute top-1.5 right-1.5 w-9 h-9 sm:w-7 sm:h-7 rounded-full bg-rose-600 text-white text-sm font-bold flex items-center justify-center shadow hover:bg-rose-700 transition z-10';
                removeBtn.setAttribute('aria-label', 'Hapus file ' + file.name);
                removeBtn.title = 'Hapus file';
                removeBtn.textContent = '×';
                removeBtn.addEventListener('click', function () {
                    selectedFiles.splice(idx, 1);
                    syncMainInput();
                });
                card.appendChild(removeBtn);

                if (file.type && file.type.startsWith('image/')) {
                    const img = document.createElement('img');
                    img.className = 'w-full h-24 object-cover rounded-lg';
                    img.alt = file.name;
                    const reader = new FileReader();
                    reader.onload = function (e) {
                        img.src = e.target.result;
                    };
                    reader.readAsDataURL(file);
                    card.appendChild(img);
                } else {
                    const pdfBox = document.createElement('div');
                    pdfBox.className = 'w-full h-24 rounded-lg bg-slate-100 flex flex-col items-center justify-center text-slate-500 p-2';
                    pdfBox.innerHTML = '<span class="text-xs font-bold uppercase">PDF</span>';
                    card.appendChild(pdfBox);
                }

                const nameEl = document.createElement('span');
                nameEl.className = 'text-[11px] text-slate-600 truncate w-full text-center mt-1 px-1';
                nameEl.textContent = file.name;
                card.appendChild(nameEl);

                previewGrid.appendChild(card);
            });
        }

        btnOpen.addEventListener('click', function () {
            pickerInput.value = '';
            pickerInput.click();
        });

        pickerInput.addEventListener('change', function () {
            if (this.files.length > 0) {
                addFiles(this.files);
            }
        });
    }

    initFileUploader({
        mainInputId: 'receipts-main-input',
        pickerInputId: 'receipts-gallery-input',
        buttonId: 'btn-open-gallery',
        previewGridId: 'receipts-preview-grid',
        counterId: 'receipts-counter',
        maxFiles: 5,
        maxAlert: 'Maksimal 5 foto atau file struk per transaksi.',
    });

    initFileUploader({
        mainInputId: 'lost-receipt-main-input',
        pickerInputId: 'lost-receipt-picker-input',
        buttonId: 'btn-open-lost-receipt',
        previewGridId: 'lost-receipt-preview-grid',
        counterId: 'lost-receipt-counter',
        maxFiles: 1,
        maxAlert: 'Maksimal 1 file surat pernyataan.',
    });
});
</script>
@endpush
@endsection
