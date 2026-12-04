@extends('layouts.app')

@section('title', 'Pengaturan Batasan Sistem')
@section('page_title', 'Pengaturan Batasan Sistem')

@section('content')
<div class="w-full space-y-6">

    <!-- Top Navigation -->
    <div class="mb-4 pb-2 border-b border-slate-200">
        <a href="{{ route('dashboard') }}" class="btn-secondary btn-sm px-3.5 py-1.5 d-inline-flex align-items-center gap-1.5 fw-semibold shadow-xs rounded-full text-xs font-head transition active:scale-95">
            <i data-lucide="arrow-left" class="w-4 h-4 text-slate-500"></i>
            <span>Kembali ke Dashboard</span>
        </a>
    </div>

    <div class="card-commerce p-4 sm:p-6 lg:p-7 w-full">
        <form action="{{ route('admin.settings.update') }}" method="POST" class="space-y-6">
            @csrf

            <div class="divide-y divide-slate-100">
                @foreach($settings as $setting)
                    <div class="py-4 first:pt-0 last:pb-0 grid grid-cols-1 lg:grid-cols-12 gap-4 lg:gap-6 items-start">
                        <div class="lg:col-span-4">
                            <label for="setting-{{ $setting->key }}" class="block text-xs font-bold text-retail-ink font-head">{{ $setting->label }}</label>
                            @if($setting->description)
                                <p class="text-xs text-slate-500 mt-1 leading-relaxed">{{ $setting->description }}</p>
                            @endif
                        </div>

                        <div class="lg:col-span-8">
                            @if($setting->type === 'boolean')
                                <select id="setting-{{ $setting->key }}" name="settings[{{ $setting->key }}]" class="w-full input-commerce font-semibold">
                                    <option value="1" {{ (string) $setting->value === '1' ? 'selected' : '' }}>Aktif</option>
                                    <option value="0" {{ (string) $setting->value === '0' ? 'selected' : '' }}>Nonaktif</option>
                                </select>
                            @elseif($setting->type === 'secret')
                                <input id="setting-{{ $setting->key }}" type="password" name="settings[{{ $setting->key }}]" value=""
                                    placeholder="{{ !empty($setting->value) ? '•••••••• (tersimpan, kosongkan jika tidak diubah)' : 'Kosongkan jika tidak digunakan' }}"
                                    class="w-full input-commerce font-mono">
                            @elseif($setting->type === 'number')
                                <input id="setting-{{ $setting->key }}" type="number" name="settings[{{ $setting->key }}]" value="{{ $setting->value }}" required
                                    class="w-full input-commerce font-mono font-bold">
                            @else
                                @php
                                    $isOptionalSetting = str_starts_with($setting->key, 'google_oauth_') || str_starts_with($setting->key, 'whatsapp_');
                                @endphp
                                <input id="setting-{{ $setting->key }}" type="text" name="settings[{{ $setting->key }}]" value="{{ $setting->value }}"
                                    {{ $isOptionalSetting ? '' : 'required' }}
                                    placeholder="{{ $isOptionalSetting ? 'Opsional' : '' }}"
                                    class="w-full input-commerce font-mono">
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="pt-5 border-t border-slate-100 flex justify-end">
                <button type="submit" class="btn-brand py-2.5 px-6 text-xs rounded-full">
                    <i data-lucide="save" class="w-4 h-4"></i>
                    <span>Simpan Pengaturan Sistem</span>
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
