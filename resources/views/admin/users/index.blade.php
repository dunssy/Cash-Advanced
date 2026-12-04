@extends('layouts.app')

@section('title', 'Kelola Pengguna - Super Admin')
@section('page_title', 'Kelola Pengguna Sistem')

@section('content')
<div class="space-y-6">

    <!-- Action & Search Toolbar -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <a href="{{ route('admin.users.create') }}" class="btn-brand rounded-full self-start">
            <i data-lucide="user-plus" class="w-4 h-4"></i>
            <span>Tambah User Baru</span>
        </a>

        <form action="{{ route('admin.users.index') }}" method="GET" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto">
            <div class="relative flex-grow sm:w-64">
                <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 pointer-events-none">
                    <i data-lucide="search" class="w-4 h-4"></i>
                </span>
                <input type="text" name="search" value="{{ request('search') }}"
                    class="w-full pl-10 input-commerce text-xs bg-white border border-slate-300 rounded-[12px] shadow-sm focus:border-[#FF3C00]"
                    placeholder="Cari nama, email, divisi...">
            </div>
            <select name="role" onchange="this.form.submit()" class="input-commerce text-xs font-head font-semibold text-slate-800 bg-white border border-slate-300 rounded-[12px] shadow-sm">
                <option value="">Semua Role</option>
                <option value="karyawan" {{ request('role') === 'karyawan' ? 'selected' : '' }}>Karyawan</option>
                <option value="atasan" {{ request('role') === 'atasan' ? 'selected' : '' }}>Atasan</option>
                <option value="finance" {{ request('role') === 'finance' ? 'selected' : '' }}>Finance</option>
                <option value="direktur" {{ request('role') === 'direktur' ? 'selected' : '' }}>Direktur</option>
                <option value="super_admin" {{ request('role') === 'super_admin' ? 'selected' : '' }}>Super Admin</option>
            </select>
            @if(request('search') || request('role'))
                <div class="flex items-center gap-2">
                    <a href="{{ route('admin.users.index') }}" class="btn-secondary py-2 px-3.5 text-xs rounded-full shadow-sm">Reset</a>
                </div>
            @endif
        </form>
    </div>

    <!-- User Table -->
    <div id="live-search-results" class="card-commerce overflow-hidden transition-opacity duration-150">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs table-technodrives">
                <thead>
                    <tr>
                        <th class="px-4 py-3">Nama & Email</th>
                        <th class="px-4 py-3">Peran (Role)</th>
                        <th class="px-4 py-3">Atasan Langsung</th>
                        <th class="px-4 py-3">Departemen</th>
                        <th class="px-4 py-3">Rekening Bank (Reimburse)</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-sans">
                    @forelse($users as $u)
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="flex items-center space-x-3">
                                    @if($u->avatar_url)
                                        <img src="{{ $u->avatar_url }}" alt="{{ $u->name }}" class="w-9 h-9 rounded-full object-cover border border-slate-200 flex-shrink-0 shadow-sm">
                                    @else
                                        <div class="w-9 h-9 rounded-full bg-[#FF3C00] text-white flex items-center justify-center font-head font-bold text-xs uppercase flex-shrink-0 shadow-sm">
                                            {{ $u->initials }}
                                        </div>
                                    @endif
                                    <div class="min-w-0">
                                        <span class="font-bold text-slate-900 block">{{ $u->name }}</span>
                                        <span class="text-xs text-slate-500 font-mono">{{ $u->email }}</span>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="text-xs uppercase font-bold text-slate-800">
                                    {{ $u->role }}
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if($u->manager)
                                    <span class="font-bold text-slate-800">{{ $u->manager->name }}</span>
                                    <span class="block text-xs font-mono text-slate-600">({{ $u->manager->role }})</span>
                                @else
                                    <span class="text-slate-500 font-mono text-xs">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-700">
                                <div class="flex flex-wrap gap-1 max-w-xs">
                                    @forelse($u->departments as $dept)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-mono font-medium bg-slate-100 text-[#050A1E] border border-slate-300">
                                            <span class="text-[#FF3C00] font-bold mr-1">#</span>{{ $dept }}
                                        </span>
                                    @empty
                                        <span class="text-slate-400 font-mono text-xs">-</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap font-mono text-xs">
                                @if($u->bank_name)
                                    <span class="font-bold text-slate-800">{{ $u->bank_name }} - {{ $u->bank_account_number }}</span>
                                    <span class="block text-xs text-slate-600 font-sans">a.n {{ $u->bank_account_holder }}</span>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                @if($u->is_active)
                                    <span class="badge-retail bg-emerald-50 text-emerald-800 border-emerald-300">
                                        Aktif
                                    </span>
                                @else
                                    <span class="badge-retail bg-slate-100 text-slate-600 border-slate-300">
                                        Nonaktif
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <a href="{{ route('admin.users.edit', $u) }}" class="btn-secondary py-1 px-3.5 text-xs rounded-full">
                                    <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                    <span>Edit</span>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-400">Belum ada data user.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection