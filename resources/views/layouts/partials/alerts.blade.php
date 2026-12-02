{{-- Global Alert via Laravel Notify (mckenziearts/laravel-notify) --}}
@php
    if (!session()->has('notify')) {
        if (session('error')) {
            notify()->error()->title('Gagal')->message((string) session('error'))->duration(6000)->send();
        } elseif (isset($errors) && $errors->any()) {
            notify()->error()->title('Validasi Formulir')->message(implode(' • ', $errors->all()))->duration(7000)->send();
        } elseif (session('warning')) {
            notify()->warning()->title('Peringatan')->message((string) session('warning'))->duration(6000)->send();
        } elseif (session('success')) {
            notify()->success()->title('Berhasil')->message((string) session('success'))->duration(5000)->send();
        } elseif (session('info')) {
            notify()->info()->title('Informasi')->message((string) session('info'))->duration(5000)->send();
        }
    }
@endphp

<x-notify::notify />

@php
    session()->forget('notify');
@endphp
