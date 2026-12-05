@extends('layouts.app')

@section('title', 'Kelola Wallet - ChainPulse')
@section('page_title', 'Wallet Management')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Daftar Wallet</h1>
        <p class="text-muted small mb-0">Kelola wallet yang dipantau pada sistem.</p>
    </div>
    <a href="{{ route('wallets.create') }}" class="btn btn-primary btn-sm">+ Tambah Wallet</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="bcm-kpi-card">
            <div class="bcm-kpi-label">Total Wallets</div>
            <div class="bcm-kpi-value bcm-tabular">{{ $wallets->count() }}</div>
            <div class="small text-muted">Terdaftar dalam akun</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="bcm-kpi-card">
            <div class="bcm-kpi-label">Active Monitoring</div>
            <div class="bcm-kpi-value bcm-tabular text-success">{{ $wallets->where('status', true)->count() }}</div>
            <div class="small text-muted">Siap disinkronkan</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="bcm-kpi-card">
            <div class="bcm-kpi-label">Total Monitored Txns</div>
            <div class="bcm-kpi-value bcm-tabular">{{ $wallets->sum('transactions_count') }}</div>
            <div class="small text-muted">Tersimpan di database</div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        @if($wallets->isEmpty())
            <div class="p-4 text-center text-muted">
                Belum ada wallet terdaftar. <a href="{{ route('wallets.create') }}">Tambah wallet pertama</a>.
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bcm-table-head">
                        <tr>
                            <th>Nama Wallet</th>
                            <th>Network</th>
                            <th>Address</th>
                            @if(auth()->user()->role === 'admin')
                                <th>Pemilik</th>
                            @endif
                            <th>Transaksi</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($wallets as $wallet)
                            <tr>
                                <td class="fw-semibold">
                                    {{ $wallet->name }}
                                    @if(str_contains((string) $wallet->name, '[DEMO]'))
                                        <span class="badge bg-warning text-dark ms-1">DEMO</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $wallet->network?->nama_network ?? '-' }}
                                    <span class="text-muted small">({{ $wallet->network?->simbol ?? '' }})</span>
                                </td>
                                <td class="font-monospace small text-nowrap">
                                    <span data-bs-toggle="tooltip" title="{{ $wallet->address }}">{{ \Illuminate\Support\Str::limit($wallet->address, 22, '...') }}</span>
                                    <button type="button" class="bcm-copy-btn" data-copy="{{ $wallet->address }}" aria-label="Salin alamat wallet" title="Salin address">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M4 1.5H3a2 2 0 0 0-2 2V14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3.5a2 2 0 0 0-2-2h-1v1h1a1 1 0 0 1 1 1V14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1h1z"/><path d="M9.5 1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1-.5-.5v-1a.5.5 0 0 1 .5-.5zm-3-1A1.5 1.5 0 0 0 5 1.5v1A1.5 1.5 0 0 0 6.5 4h3A1.5 1.5 0 0 0 11 2.5v-1A1.5 1.5 0 0 0 9.5 0z"/></svg>
                                    </button>
                                </td>
                                @if(auth()->user()->role === 'admin')
                                    <td>{{ $wallet->user?->name ?? '-' }}</td>
                                @endif
                                <td>{{ $wallet->transactions_count }}</td>
                                <td>
                                    <span class="badge {{ $wallet->status ? 'bcm-badge-success' : 'bcm-badge-offline' }}">
                                        {{ $wallet->status ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                        @if(str_contains((string) $wallet->name, '[DEMO]'))
                                            <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Wallet DEMO tidak disinkronkan ke blockchain aktual">
                                                Sync (DEMO)
                                            </button>
                                        @else
                                            <form action="{{ route('monitoring.sync', $wallet) }}" method="POST" class="d-inline" data-loading-form>
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success" data-loading-text="Sync...">Sync</button>
                                            </form>
                                        @endif
                                        <a href="{{ route('wallets.edit', $wallet) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                        <form action="{{ route('wallets.destroy', $wallet) }}" method="POST" class="d-inline" onsubmit="return confirm('Yakin ingin menghapus wallet ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
