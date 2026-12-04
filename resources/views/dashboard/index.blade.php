@extends('layouts.app')

@section('title', 'Dashboard')
@section('page_title', 'Dashboard')

@section('content')
<div class="container-fluid px-0">

    <!-- ACTIVE CA COUNTDOWN & SALDO WIDGET (For Field Engineers / Karyawan with running CA) -->
    @if($stats['my_active_ca'])
        @php
            $myCa = $stats['my_active_ca'];
            $daysLeft = $myCa->days_remaining;
            $isOverdue = $myCa->is_overdue;
        @endphp
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 15px; overflow: hidden;">
            <div class="card-header bg-light border-bottom py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <strong class="small text-uppercase font-head text-dark">CA Berjalan</strong>
                </div>
                <div>
                    @if($isOverdue)
                        <span class="badge text-bg-danger px-2.5 py-1">
                            <i class="bi bi-exclamation-octagon me-1"></i>OVERDUE
                        </span>
                    @else
                        <span class="badge {{ $daysLeft <= 7 ? 'text-bg-warning' : 'text-bg-info' }} px-2.5 py-1 font-mono">
                            <i class="bi bi-clock me-1"></i>{{ $daysLeft }} Hari Tersisa
                        </span>
                    @endif
                </div>
            </div>

            <div class="card-body p-4">
                <div class="row g-4 align-items-center">
                    <div class="col-lg-5">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span class="badge text-bg-dark font-mono">{{ $myCa->ca_number }}</span>
                            <small class="text-muted font-mono">Due: {{ $myCa->due_date ? $myCa->due_date->format('d/m/Y') : '-' }}</small>
                        </div>
                        <h4 class="h5 fw-bold text-dark font-head mb-1">{{ $myCa->project_name }}</h4>
                        <p class="text-muted small mb-2">{{ $myCa->purpose }}</p>
                        <a href="{{ route('cash-advances.show', $myCa) }}" class="small fw-bold text-decoration-none d-inline-flex align-items-center gap-1" style="color: #FF3C00;">
                            <span>Rincian CA</span>
                            <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>

                    <div class="col-lg-7">
                        <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center justify-content-sm-end gap-3">
                            <div class="text-sm-end">
                                <small class="text-uppercase fw-bold text-danger font-head d-block" style="font-size: 12px;">Sisa Saldo Kas</small>
                                <span class="h3 fw-bold text-dark font-mono mb-0 d-block mt-0.5 text-nowrap">
                                    Rp {{ number_format($myCa->current_balance, 0, ',', '.') }}
                                </span>
                            </div>
                            <a href="{{ route('expenses.create', $myCa) }}" class="btn-brand btn-sm px-3.5 py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-1.5 shadow-sm text-nowrap flex-shrink-0">
                                <i class="bi bi-camera"></i>
                                <span>Catat Struk</span>
                            </a>
                        </div>
                    </div>

                    @php
                        $totalBudget = $myCa->approved_amount + $myCa->disbursed_topups_total;
                        $percentUsed = ($totalBudget > 0) ? min(100, round(($myCa->recorded_expenses_total / $totalBudget) * 100)) : 0;
                    @endphp
                    <div class="col-12 pt-2 border-top">
                        <div class="d-flex flex-column flex-sm-row justify-content-between gap-1 small font-mono text-muted mb-1.5">
                            <span>Realisasi Pengeluaran:</span>
                            <strong class="text-dark">{{ $percentUsed }}% (Rp {{ number_format($myCa->recorded_expenses_total, 0, ',', '.') }} / Rp {{ number_format($totalBudget, 0, ',', '.') }})</strong>
                        </div>
                        <div class="progress" style="height: 8px;">
                            <div class="progress-bar" role="progressbar" style="width: {{ $percentUsed }}%; background-color: #FF3C00;" aria-valuenow="{{ $percentUsed }}" aria-valuemin="0" aria-valuemax="100"></div>
                        </div>
                    </div>
                </div>
            </div>

            @if($myCa->is_low_balance)
                <div class="card-footer bg-danger-subtle text-danger-emphasis py-2 px-4 d-flex flex-column flex-sm-row align-items-start align-items-sm-center justify-content-between gap-2 small">
                    <span class="d-flex align-items-center gap-1.5">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span>Saldo CA tersisa &lt; 20%.</span>
                    </span>
                    <a href="{{ route('cash-advances.show', $myCa) }}#topup" class="fw-bold text-danger text-decoration-none text-nowrap">Ajukan Top-Up</a>
                </div>
            @endif
        </div>
    @endif

    <!-- PENDING APPROVAL CA WIDGET (CA yang sudah disubmit & menunggu approval) -->
    @if(isset($stats['my_pending_cas']) && $stats['my_pending_cas']->isNotEmpty())
        @foreach($stats['my_pending_cas'] as $pendingCa)
            @php
                if ($pendingCa->approved_by) {
                    $stageLabel = 'Disetujui • Menunggu Pencairan';
                    $stageBadge = 'bg-info-subtle text-info-emphasis border border-info-subtle';
                } elseif ($pendingCa->atasan_approved_by || $pendingCa->user->isAtasan() || $pendingCa->user->isFinance()) {
                    $stageLabel = 'Menunggu Approval Direktur';
                    $stageBadge = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                } else {
                    $stageLabel = 'Menunggu Approval Atasan';
                    $stageBadge = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                }
            @endphp
            <div class="card border-0 shadow-sm mb-4" style="border-radius: 15px; overflow: hidden;">
                <div class="card-header bg-light border-bottom py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <strong class="small text-uppercase font-head text-dark">Pengajuan CA</strong>
                    </div>
                    <span class="badge {{ $stageBadge }} px-2.5 py-1 font-head" style="font-size: 11px;">
                        <i class="bi bi-hourglass-split me-1"></i>{{ $stageLabel }}
                    </span>
                </div>

                <div class="card-body p-4">
                    <div class="row g-3 align-items-center">
                        <div class="col-lg-6">
                            <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                                <span class="badge text-bg-dark font-mono">{{ $pendingCa->ca_number }}</span>
                                <small class="text-muted font-mono">Diajukan: {{ $pendingCa->created_at->format('d/m/Y H:i') }}</small>
                            </div>
                            <h4 class="h5 fw-bold text-dark font-head mb-1">{{ $pendingCa->project_name }}</h4>
                            <p class="text-muted small mb-0">{{ $pendingCa->purpose }}</p>
                        </div>

                        <div class="col-lg-6">
                            <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center justify-content-sm-end gap-3">
                                <div class="text-sm-end">
                                    <small class="text-uppercase fw-bold text-secondary font-head d-block" style="font-size: 11px;">Total Pengajuan RAB</small>
                                    <span class="h4 fw-bold text-dark font-mono mb-0 d-block mt-0.5 text-nowrap">
                                        Rp {{ number_format($pendingCa->requested_amount, 0, ',', '.') }}
                                    </span>
                                </div>
                                <a href="{{ route('cash-advances.show', $pendingCa) }}" class="btn-secondary btn-sm px-3.5 py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-1.5 text-nowrap flex-shrink-0">
                                    <span>Detail</span>
                                    <i class="bi bi-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    @endif

    @if(!$stats['my_active_ca'] && (!isset($stats['my_pending_cas']) || $stats['my_pending_cas']->isEmpty()) && auth()->user()->isKaryawan())
        <!-- Clean Empty State for Karyawan when no active or pending CA -->
        <div class="card border-0 shadow-sm mb-4 text-center py-5 px-4" style="border-radius: 15px;">
            <div class="rounded-circle bg-light text-secondary d-inline-flex align-items-center justify-content-center mx-auto mb-3" style="width: 56px; height: 56px;">
                <i class="bi bi-receipt fs-3"></i>
            </div>
            <h5 class="fw-bold text-dark font-head mb-3">Belum Ada CA Aktif</h5>
            @if(auth()->user()->canSubmitCashAdvance())
                <div>
                    <a href="{{ route('cash-advances.create') }}" class="btn-brand btn-sm px-4 py-2 fw-semibold d-inline-flex align-items-center gap-2 shadow-sm">
                        <i class="bi bi-plus-circle"></i>
                        <span>Ajukan CA Baru</span>
                    </a>
                </div>
            @endif
        </div>
    @endif

    <!-- EXECUTIVE FINANCIAL SUMMARY: TOTAL DANA CA BEREDAR (FLOAT) -->
    @if(auth()->user()->isFinance() || auth()->user()->isDirektur())
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 15px;">
            <div class="card-body p-4 d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
                <div>
                    <span class="fw-bold text-secondary small d-block mb-1">
                        Total Dana CA Beredar (Float)
                    </span>
                    <div class="h2 fw-bold text-dark font-head mb-0">
                        Rp {{ number_format($stats['total_active_float'], 0, ',', '.') }}
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- OPERATIONAL ACTION QUEUE (ADMINLTE SMALL BOXES) -->
    @php
        $isAtasanOnly = auth()->user()->isAtasan() && !auth()->user()->isDirektur();
    @endphp

    @if(auth()->user()->isAtasan() || auth()->user()->isFinance() || auth()->user()->isDirektur())
        <div class="mb-4">
            <h6 class="fw-bold text-secondary mb-3 small">
                Antrean Operasional
            </h6>

            <div class="row g-3">
                @if(auth()->user()->isAtasan() || auth()->user()->isDirektur())
                    <!-- Box 1: Approval CA -->
                    <div class="{{ $isAtasanOnly ? 'col-12 col-sm-6' : 'col-12 col-sm-6 col-lg-4' }}">
                        <a href="{{ route('cash-advances.index', ['status' => 'PENDING_APPROVAL']) }}" class="small-box d-block text-decoration-none shadow-xs" style="background-color: #FFFFFF; border: 1px solid #E2E8F0;">
                            <div class="inner p-3">
                                <p class="text-secondary small fw-bold mb-1">Approval CA</p>
                                <h3 class="fw-bold text-dark font-head mb-0">{{ $stats['pending_approval_count'] }}</h3>
                            </div>
                            <i class="small-box-icon bi bi-check2-square text-warning"></i>
                        </a>
                    </div>

                    <!-- Box 2: Top-Up Menunggu -->
                    <div class="{{ $isAtasanOnly ? 'col-12 col-sm-6' : 'col-12 col-sm-6 col-lg-4' }}">
                        <a href="{{ route('cash-advances.index') }}" class="small-box d-block text-decoration-none shadow-xs" style="background-color: #FFFFFF; border: 1px solid #E2E8F0;">
                            <div class="inner p-3">
                                <p class="text-secondary small fw-bold mb-1">Top-Up Menunggu</p>
                                <h3 class="fw-bold text-dark font-head mb-0">{{ $stats['pending_topup_count'] }}</h3>
                            </div>
                            <i class="small-box-icon bi bi-arrow-up-circle text-danger"></i>
                        </a>
                    </div>
                @endif

                @if(auth()->user()->isFinance())
                    <!-- Box 1 (Finance): Pencairan CA -->
                    <div class="col-12 col-sm-6 col-lg-4">
                        <a href="{{ route('cash-advances.index', ['status' => 'PENDING_APPROVAL']) }}" class="small-box d-block text-decoration-none shadow-xs" style="background-color: #FFFFFF; border: 1px solid #E2E8F0;">
                            <div class="inner p-3">
                                <p class="text-secondary small fw-bold mb-1">Pencairan CA</p>
                                <h3 class="fw-bold text-dark font-head mb-0">{{ $stats['pending_disbursement_count'] }}</h3>
                            </div>
                            <i class="small-box-icon bi bi-wallet2 text-success"></i>
                        </a>
                    </div>

                    <!-- Box 2 (Finance): Top-Up Menunggu -->
                    <div class="col-12 col-sm-6 col-lg-4">
                        <a href="{{ route('cash-advances.index') }}" class="small-box d-block text-decoration-none shadow-xs" style="background-color: #FFFFFF; border: 1px solid #E2E8F0;">
                            <div class="inner p-3">
                                <p class="text-secondary small fw-bold mb-1">Top-Up Menunggu</p>
                                <h3 class="fw-bold text-dark font-head mb-0">{{ $stats['pending_topup_count'] }}</h3>
                            </div>
                            <i class="small-box-icon bi bi-arrow-up-circle text-danger"></i>
                        </a>
                    </div>
                @endif

                @if(auth()->user()->isFinance() || auth()->user()->isDirektur())
                    <!-- Box 3: Verifikasi Struk -->
                    <div class="col-12 col-sm-6 col-lg-4">
                        <a href="{{ route('cash-advances.index', ['status' => 'ACTIVE']) }}" class="small-box d-block text-decoration-none shadow-xs" style="background-color: #FFFFFF; border: 1px solid #E2E8F0;">
                            <div class="inner p-3">
                                <p class="text-secondary small fw-bold mb-1">Verifikasi Struk</p>
                                <h3 class="fw-bold text-dark font-head mb-0">{{ $stats['pending_verification_count'] ?? 0 }}</h3>
                            </div>
                            <i class="small-box-icon bi bi-receipt text-primary"></i>
                        </a>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <!-- ADMIN PANEL FOR SUPER ADMIN -->
    @if(auth()->user()->isSuperAdmin())
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 15px;">
            <div class="card-body p-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between w-100 gap-3">
                <div>
                    <h5 class="fw-bold text-dark font-head mb-0">Konfigurasi & Pengguna Sistem</h5>
                </div>
                <div class="d-flex flex-wrap flex-sm-nowrap align-items-center gap-2 ms-sm-auto flex-shrink-0">
                    <a href="{{ route('admin.users.index') }}" class="btn-brand btn-sm px-3.5 py-2 fw-semibold flex-fill flex-sm-grow-0 d-inline-flex align-items-center justify-content-center text-center text-nowrap">Kelola User</a>
                    <a href="{{ route('admin.settings.index') }}" class="btn-secondary btn-sm px-3.5 py-2 fw-semibold flex-fill flex-sm-grow-0 d-inline-flex align-items-center justify-content-center text-center text-nowrap">Pengaturan Global</a>
                </div>
            </div>
        </div>
    @endif

    <!-- RECENT TRANSACTIONS TABLE (ADMINLTE CARD) -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius: 15px; overflow: hidden;">
        <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between w-100 flex-wrap gap-2">
            <div>
                <h5 class="h6 fw-bold text-dark font-head mb-0">CA Terbaru</h5>
            </div>
            <div class="ms-auto">
                <a href="{{ route('cash-advances.index') }}" class="btn-secondary btn-sm px-3 py-1.5 d-inline-flex align-items-center gap-1 fw-semibold">
                    <span>Lihat Semua</span>
                </a>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0 table-technodrives" style="font-size: 13px;">
                    <thead>
                        <tr>
                            <th class="ps-4">No. CA</th>
                            @if(!auth()->user()->isKaryawan())
                                <th>Pemohon</th>
                            @endif
                            <th>Proyek & Keperluan</th>
                            <th class="text-end">Sisa Saldo</th>
                            <th class="text-center">Status</th>
                            <th class="text-center pe-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentCAs as $ca)
                            <tr>
                                <td class="ps-4 fw-bold font-mono text-dark">
                                    {{ $ca->ca_number }}
                                </td>
                                @if(!auth()->user()->isKaryawan())
                                    <td>
                                        <strong class="d-block text-dark font-head">{{ $ca->user->name }}</strong>
                                        <small class="text-muted">{{ $ca->user->department ?: 'Staff' }}</small>
                                    </td>
                                @endif
                                <td>
                                    <span class="d-block fw-semibold text-dark text-truncate" style="max-width: 280px;">{{ $ca->project_name }}</span>
                                    <small class="text-muted text-truncate d-block" style="max-width: 280px;">{{ $ca->purpose }}</small>
                                </td>
                                <td class="text-end fw-bold font-mono {{ $ca->status === 'CLOSED' || $ca->current_balance == 0 ? 'text-success' : 'text-danger' }}">
                                    @if($ca->status === 'CLOSED')
                                        <span class="text-success"><i class="bi bi-check me-1"></i>Rp 0 (Lunas)</span>
                                    @else
                                        Rp {{ number_format($ca->current_balance, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td class="text-center">
                                    <span class="badge-retail text-xs
                                        {{ $ca->status === 'PENDING_APPROVAL' ? ($ca->approved_by ? 'bg-sky-50 text-sky-800 border-sky-300' : 'badge-pending-approval') : '' }}
                                        {{ $ca->status === 'REJECTED' ? 'badge-rejected' : '' }}
                                        {{ $ca->status === 'ACTIVE' ? 'badge-active' : '' }}
                                        {{ $ca->status === 'NEED_SETTLEMENT' ? 'badge-need-settlement' : '' }}
                                        {{ $ca->status === 'PENDING_VERIFICATION' ? 'badge-pending-verification' : '' }}
                                        {{ $ca->status === 'CLOSED' ? 'badge-closed' : '' }}
                                    ">
                                        @if($ca->status === 'PENDING_APPROVAL')
                                            {{ $ca->approved_by ? 'Disetujui • Pencairan' : 'Menunggu Approval' }}
                                        @elseif($ca->status === 'REJECTED')
                                            Ditolak
                                        @elseif($ca->status === 'ACTIVE')
                                            Aktif
                                        @elseif($ca->status === 'NEED_SETTLEMENT')
                                            Wajib Settlement
                                        @elseif($ca->status === 'PENDING_VERIFICATION')
                                            Verifikasi Akhir
                                        @elseif($ca->status === 'CLOSED')
                                            Selesai
                                        @endif
                                    </span>
                                </td>
                                <td class="text-center pe-4">
                                    <a href="{{ route('cash-advances.show', $ca) }}" class="btn-secondary btn-sm px-3 py-1 fw-semibold d-inline-flex align-items-center gap-1">
                                        <span>Detail</span>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ auth()->user()->isKaryawan() ? 5 : 6 }}" class="text-center text-muted py-5 small">
                                    Belum ada pengajuan Cash Advance.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>
@endsection
