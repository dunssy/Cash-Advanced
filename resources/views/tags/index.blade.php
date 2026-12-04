@extends('layouts.app')

@section('title', 'Kelola Tag Divisi')
@section('page_title', 'Kelola Tag Divisi & Syarat Pengajuan')

@section('content')
<div class="space-y-4">

    <div class="card-commerce p-3.5 sm:p-4 bg-white flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <span class="text-xs text-slate-600">Aturan: Tag <strong>Atasan</strong> dikelola oleh <strong>Direktur</strong>; tag <strong>Karyawan</strong> dikelola oleh <strong>Atasan/Direktur</strong>.</span>
        <form action="{{ route('tags.index') }}" method="GET" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 flex-shrink-0 w-full sm:w-auto">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama atau tag..." aria-label="Cari nama atau tag divisi"
                class="input-commerce text-xs py-1.5 px-3 w-full sm:w-52">
            @if(auth()->user()->isDirektur() || auth()->user()->isSuperAdmin())
                <select name="role" onchange="this.form.submit()" aria-label="Filter role"
                    class="input-commerce text-xs py-1.5 px-3 font-head font-semibold text-slate-800 bg-white w-full sm:w-44">
                    <option value="">Semua Role</option>
                    <option value="direktur" {{ request('role') === 'direktur' ? 'selected' : '' }}>Direktur</option>
                    <option value="atasan" {{ request('role') === 'atasan' ? 'selected' : '' }}>Atasan</option>
                    <option value="karyawan" {{ request('role') === 'karyawan' ? 'selected' : '' }}>Karyawan</option>
                    <option value="finance" {{ request('role') === 'finance' ? 'selected' : '' }}>Finance</option>
                    <option value="super_admin" {{ request('role') === 'super_admin' ? 'selected' : '' }}>Super Admin</option>
                </select>
            @endif
            @if(request('search') || request('role'))
                <a href="{{ route('tags.index') }}" class="btn-secondary text-xs py-1.5 px-3 rounded-full text-center">Reset</a>
            @endif
        </form>
    </div>

    <div id="live-search-results" class="grid grid-cols-1 md:grid-cols-2 gap-4 transition-opacity duration-150">
        @forelse($users as $u)
            @php
                $isEligible = !$u->isKaryawan() || $u->hasAnyAtasan();
                $actorUser = auth()->user();
                $canEditTags = $actorUser->isDirektur() || $actorUser->isSuperAdmin() || ($actorUser->isAtasan() && !$u->isAtasan() && $u->id !== $actorUser->id);
                $managerNames = $u->managers->pluck('name')->toArray();
                if ($u->manager && !in_array($u->manager->name, $managerNames, true)) {
                    $managerNames[] = $u->manager->name;
                }
            @endphp
            <div class="card-commerce p-4 sm:p-5 bg-white space-y-3"
                x-data="{
                    tags: {{ json_encode($u->departments ?? []) }},
                    newTag: '',
                    maxTags: 10,
                    addTag() {
                        const val = this.newTag.trim();
                        if (!val || this.tags.length >= this.maxTags) return;
                        if (!this.tags.includes(val)) this.tags.push(val);
                        this.newTag = '';
                    },
                    removeTag(idx) {
                        this.tags.splice(idx, 1);
                    }
                }">
                <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-2.5">
                    <div class="min-w-0">
                        <h3 class="text-sm font-head font-bold text-[#050A1E] truncate mb-0">{{ $u->name }}</h3>
                        <span class="text-[11px] font-mono text-slate-500 block">{{ $u->email }}</span>
                        <span class="text-[11px] text-slate-500 block mt-0.5">
                            Atasan: <strong>{{ !empty($managerNames) ? implode(', ', $managerNames) : '-' }}</strong>
                        </span>
                    </div>
                    <span class="text-[11px] font-bold uppercase text-slate-600 flex-shrink-0">
                        {{ $u->role }}
                    </span>
                </div>

                @if(!$canEditTags)
                    <div class="min-h-[38px] p-2 bg-slate-50 rounded-xl border border-slate-200 flex flex-wrap items-center gap-1.5">
                        @forelse($u->departments ?? [] as $tag)
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-mono font-semibold bg-[#161A2B] text-white">
                                <span class="text-[#FFC704] font-bold">#</span>
                                <span>{{ $tag }}</span>
                            </span>
                        @empty
                            <span class="text-xs italic text-slate-600">Belum ada tag divisi</span>
                        @endforelse
                    </div>
                    <p class="text-[11px] text-slate-500">
                        Dikelola oleh <strong>Direktur</strong>.
                    </p>
                @elseif(!$isEligible && !(auth()->user()->isSuperAdmin() || auth()->user()->isDirektur()))
                    <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800">
                        Karyawan belum memiliki atasan sehingga belum dapat diberi tag divisi.
                    </div>
                @else
                    <form action="{{ route('tags.update', $u) }}" method="POST" class="space-y-3">
                        @csrf
                        @method('PUT')

                        @if((auth()->user()->isSuperAdmin() || auth()->user()->isDirektur()) && isset($allAtasans) && $allAtasans->isNotEmpty())
                            @php
                                $userMgrIds = $u->managers->pluck('id')->toArray();
                                if ($u->manager_id && !in_array($u->manager_id, $userMgrIds)) {
                                    $userMgrIds[] = $u->manager_id;
                                }
                            @endphp
                            <input type="hidden" name="sync_managers" value="1">
                            <div>
                                <span class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Pasangkan Atasan:</span>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($allAtasans as $mgrOption)
                                        @if($mgrOption->id !== $u->id)
                                            <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 text-[11px] cursor-pointer hover:border-[#FF3C00]">
                                                <input type="checkbox" name="manager_ids[]" value="{{ $mgrOption->id }}"
                                                    {{ in_array($mgrOption->id, $userMgrIds) ? 'checked' : '' }}
                                                    class="rounded border-slate-300 text-[#FF3C00] focus:ring-[#FF3C00]">
                                                <span class="font-semibold text-slate-800">{{ $mgrOption->name }}</span>
                                            </label>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div class="min-h-[34px] flex flex-wrap items-center gap-1.5">
                            <template x-for="(tag, idx) in tags" :key="idx">
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-mono font-semibold bg-[#161A2B] text-white">
                                    <span class="text-[#FFC704] font-bold">#</span>
                                    <span x-text="tag"></span>
                                    <button type="button" @click="removeTag(idx)" class="bg-transparent border-0 text-slate-300 hover:text-[#FF3C00] ml-0.5 p-1.5 -mr-1 inline-flex items-center justify-center min-w-[28px] min-h-[28px] font-bold" title="Hapus tag" :aria-label="'Hapus tag ' + tag"><span aria-hidden="true">&times;</span></button>
                                    <input type="hidden" name="departments[]" :value="tag">
                                </span>
                            </template>
                            <span x-show="tags.length === 0" class="text-xs italic text-slate-600">Belum ada tag divisi</span>
                        </div>

                        <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                            <input type="text" x-model="newTag" @keydown.enter.prevent="addTag()"
                                placeholder="Tambah nama divisi..."
                                :disabled="tags.length >= maxTags"
                                class="input-commerce text-xs py-2 px-3 flex-1 min-w-0 w-full sm:w-auto">
                            <div class="flex items-center gap-2 flex-shrink-0">
                                <button type="button" @click="addTag()" :disabled="tags.length >= maxTags || !newTag.trim()"
                                    class="btn-dark min-h-[44px] sm:min-h-[36px] text-xs py-2 px-3 rounded-xl disabled:opacity-40 disabled:cursor-not-allowed flex-1 sm:flex-initial justify-center">
                                    Tambah
                                </button>
                                <button type="submit" class="btn-primary min-h-[44px] sm:min-h-[36px] text-xs py-2 px-3.5 rounded-xl flex-1 sm:flex-initial justify-center">
                                    Simpan
                                </button>
                            </div>
                        </div>
                    </form>
                @endif
            </div>
        @empty
            <div class="col-span-full card-commerce p-8 text-center text-xs text-slate-600">
                Tidak ada data pengguna yang ditemukan.
            </div>
        @endforelse
    </div>

</div>
@endsection
