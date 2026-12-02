@extends('layouts.app')

@section('title', 'Notifikasi')
@section('page_title', 'Notifikasi')

@section('content')
<div class="space-y-3.5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-slate-600 mb-0">Riwayat notifikasi untuk akun Anda.</p>

        <form action="{{ route('notifications.read-all') }}" method="POST">
            @csrf
            <button type="submit" class="btn-secondary inline-flex items-center gap-2 text-xs rounded-full">
                <i class="bi bi-check2-all"></i>
                Tandai semua sudah dibaca
            </button>
        </form>
    </div>

    <div class="card-commerce overflow-hidden">
        <div class="divide-y divide-slate-100">
            @forelse($notifications as $notification)
                <article class="p-4 sm:p-5 {{ $notification->is_read ? 'bg-white' : 'bg-orange-50/40' }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-head font-bold text-sm text-[#050A1E] mb-0">
                                    {{ $notification->title }}
                                </h2>
                                <span class="badge-retail text-xs">{{ ucfirst($notification->type) }}</span>
                                @unless($notification->is_read)
                                    <span class="text-xs font-semibold text-[#FF3C00]">Baru</span>
                                @endunless
                            </div>
                            <p class="text-sm text-slate-600 mt-2 mb-0 whitespace-pre-line">{{ $notification->message }}</p>
                            <time class="block text-xs text-slate-400 mt-2" datetime="{{ $notification->created_at->toIso8601String() }}">
                                {{ $notification->created_at->format('d/m/Y H:i') }}
                            </time>
                        </div>

                        @unless($notification->is_read)
                            <form action="{{ route('notifications.read', $notification) }}" method="POST" class="flex-shrink-0">
                                @csrf
                                <button type="submit" class="btn-secondary inline-flex items-center gap-1.5 text-xs rounded-full">
                                    <i class="bi {{ $notification->link ? 'bi-arrow-up-right' : 'bi-check2' }}"></i>
                                    {{ $notification->link ? 'Buka' : 'Tandai dibaca' }}
                                </button>
                            </form>
                        @endunless
                    </div>
                </article>
            @empty
                <div class="px-4 py-10 text-center">
                    <i class="bi bi-bell-slash text-3xl text-slate-300"></i>
                    <p class="text-sm text-slate-500 mt-2 mb-0">Belum ada notifikasi.</p>
                </div>
            @endforelse
        </div>
    </div>

    <div>
        {{ $notifications->links() }}
    </div>
</div>
@endsection
