@extends('layouts.app')

@section('title', 'Tambah Pengguna Baru')
@section('page_title', 'Tambah Pengguna Baru')

@section('content')
<div class="w-full space-y-5">
    <!-- Top Navigation -->
    <div class="pb-2 border-b border-slate-200">
        <a href="{{ route('admin.users.index') }}" class="btn-secondary btn-sm px-3.5 py-1.5 d-inline-flex align-items-center gap-1.5 fw-semibold shadow-xs rounded-full text-xs font-head transition active:scale-95">
            <i data-lucide="arrow-left" class="w-4 h-4 text-slate-500"></i>
            <span>Kembali ke Daftar User</span>
        </a>
    </div>

    <div class="card-commerce p-4 sm:p-6 lg:p-7 w-full">
        <form action="{{ route('admin.users.store') }}" method="POST" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase tracking-wider mb-1">Nama Lengkap <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name') }}" required
                        class="w-full input-commerce">
                </div>

                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase tracking-wider mb-1">Email Kantor (@technodrives.co.id) <span class="text-rose-500">*</span></label>
                    <input type="email" name="email" value="{{ old('email') }}" required
                        class="w-full input-commerce font-mono" placeholder="nama@technodrives.co.id">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase tracking-wider mb-1">Password Awal <span class="text-rose-500">*</span></label>
                    <input type="password" name="password" required minlength="6"
                        class="w-full input-commerce" placeholder="Minimal 6 karakter">
                </div>

                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase tracking-wider mb-1">Nomor WhatsApp</label>
                    <input type="text" name="phone" value="{{ old('phone') }}"
                        class="w-full input-commerce font-mono" placeholder="08123456789">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase tracking-wider mb-1">Peran (Role) <span class="text-rose-500">*</span></label>
                    <select name="role" required class="w-full input-commerce font-bold">
                        <option value="karyawan">Karyawan (Lapangan)</option>
                        <option value="atasan">Atasan (Manager Langsung)</option>
                        <option value="finance">Finance (Admin Keuangan & Pajak)</option>
                        <option value="direktur">Direktur (Pimpinan Perusahaan)</option>
                        <option value="super_admin">Super Admin (Pengelola Teknis)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-retail-ink uppercase tracking-wider mb-1">Pasangkan Atasan Langsung</label>
                    <div class="border border-slate-200 rounded-xl p-2.5 bg-slate-50 max-h-40 overflow-y-auto space-y-1.5">
                        @foreach($managers as $mgr)
                            <label class="flex items-center gap-2 text-xs text-slate-800 cursor-pointer hover:bg-white px-2 py-1 rounded-lg">
                                <input type="checkbox" name="manager_ids[]" value="{{ $mgr->id }}"
                                    {{ in_array($mgr->id, old('manager_ids', [])) ? 'checked' : '' }}
                                    class="rounded border-slate-300 text-[#FF3C00] focus:ring-[#FF3C00]">
                                <span class="font-semibold">{{ $mgr->name }}</span>
                                <span class="text-[11px] text-slate-400">({{ $mgr->role }})</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- Tag Divisi / Departemen (Maksimal 10 Divisi dengan format Tag: [Nama Divisi]) -->
            <div x-data="{
                tags: {{ json_encode(old('departments', [])) }},
                newTag: '',
                maxTags: 10,
                addTag() {
                    let val = this.newTag.trim();
                    if (!val) return;
                    if (this.tags.length >= this.maxTags) return;
                    if (!this.tags.includes(val)) {
                        this.tags.push(val);
                    }
                    this.newTag = '';
                },
                removeTag(index) {
                    this.tags.splice(index, 1);
                }
            }" class="space-y-2 pt-2 border-t border-slate-100">
                <input type="hidden" name="departments" value="">
                <div class="flex items-center justify-between">
                    <label class="block text-xs font-bold text-retail-ink">
                        Departemen
                    </label>
                    <span class="text-xs font-mono px-2 py-0.5 rounded-[6px] font-bold"
                        :class="tags.length >= maxTags ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600'"
                        x-text="'# ' + tags.length + ' / ' + maxTags + ' Divisi'">
                    </span>
                </div>

                <!-- Tag Badges Display -->
                <div class="flex flex-wrap gap-1.5 min-h-[40px] p-2 bg-slate-50 rounded-lg border border-slate-200 items-center">
                    <template x-for="(tag, index) in tags" :key="index">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-mono font-medium bg-[#050A1E] text-white shadow-sm border border-[#050A1E]">
                            <span class="text-[#FFC704] font-bold">#</span>
                            <span x-text="tag"></span>
                            <button type="button" @click="removeTag(index)" class="text-slate-300 hover:text-[#FF3C00] ml-1 p-1.5 -mr-1 inline-flex items-center justify-center min-w-[28px] min-h-[28px] transition font-bold" title="Hapus tag" :aria-label="'Hapus tag ' + tag"><span aria-hidden="true">&times;</span></button>
                            <input type="hidden" name="departments[]" :value="tag">
                        </span>
                    </template>
                    <div x-show="tags.length === 0" class="inline-flex items-center space-x-1.5 py-0.5 px-2 rounded bg-white text-slate-600 font-mono text-xs border border-dashed border-slate-300">
                        <span class="font-bold">#</span>
                        <span class="font-sans italic">Tidak ada tag</span>
                    </div>
                </div>

                <!-- Input to Add New Tag -->
                <div class="flex flex-wrap sm:flex-nowrap items-center gap-2">
                    <div class="relative flex-1 min-w-0 w-full sm:w-auto">
                        <span class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none text-slate-500 font-mono font-bold text-xs">
                            #
                        </span>
                        <input type="text" x-model="newTag" @keydown.enter.prevent="addTag()"
                            placeholder="Nama divisi..."
                            :disabled="tags.length >= maxTags"
                            class="w-full input-commerce text-xs py-1.5 pl-6 disabled:bg-slate-100 disabled:cursor-not-allowed">
                    </div>
                    <button type="button" @click="addTag()"
                        :disabled="tags.length >= maxTags || !newTag.trim()"
                        class="min-h-[44px] sm:min-h-[38px] px-3 py-2 bg-[#161A2B] hover:bg-[#FF3C00] text-white text-xs font-bold rounded-lg transition flex items-center space-x-1.5 disabled:opacity-40 disabled:hover:bg-[#161A2B] disabled:cursor-not-allowed cursor-pointer flex-shrink-0 shadow-sm">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                        <span>Tambah Tag</span>
                    </button>
                </div>
            </div>

            <!-- Bank Details for Reimbursements -->
            <div class="pt-3 border-t border-slate-100 space-y-2">
                <span class="text-xs font-bold text-retail-ink block">Rekening Bank Karyawan (Reimbursement)</span>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <div>
                        <input type="text" name="bank_name" value="{{ old('bank_name') }}" placeholder="Bank (BCA, Mandiri, BNI)" class="w-full input-commerce text-xs py-1.5 font-mono">
                    </div>
                    <div>
                        <input type="text" name="bank_account_number" value="{{ old('bank_account_number') }}" placeholder="No. Rekening" class="w-full input-commerce text-xs py-1.5 font-mono">
                    </div>
                    <div>
                        <input type="text" name="bank_account_holder" value="{{ old('bank_account_holder') }}" placeholder="Atas Nama" class="w-full input-commerce text-xs py-1.5">
                    </div>
                </div>
            </div>

            <div class="pt-3 flex justify-end space-x-2 border-t border-slate-100">
                <a href="{{ route('admin.users.index') }}" class="btn-secondary py-2 px-5 text-xs rounded-full">Batal</a>
                <button type="submit" class="btn-brand py-2 px-6 text-xs rounded-full">Simpan User</button>
            </div>
        </form>
    </div>
</div>
@endsection