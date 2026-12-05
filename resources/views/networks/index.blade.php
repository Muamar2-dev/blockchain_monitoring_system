@extends('layouts.app')

@section('title', 'Kelola Network - ChainPulse')
@section('page_title', 'Network Management')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Manajemen Network</h1>
        <p class="text-muted small mb-0">Kelola jaringan blockchain dan endpoint RPC / Indexer API (khusus Admin).</p>
    </div>
    <a href="{{ route('networks.create') }}" class="btn btn-primary btn-sm">+ Tambah Network</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="bcm-kpi-card">
            <div class="bcm-kpi-label">Total Networks</div>
            <div class="bcm-kpi-value bcm-tabular">{{ $networks->count() }}</div>
            <div class="small text-muted">Konfigurasi terdaftar</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="bcm-kpi-card">
            <div class="bcm-kpi-label">Active Networks</div>
            <div class="bcm-kpi-value bcm-tabular text-success">{{ $networks->where('status', true)->count() }}</div>
            <div class="small text-muted">Diaktifkan untuk Explorer &amp; Sync</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="bcm-kpi-card">
            <div class="bcm-kpi-label">Connected Wallets</div>
            <div class="bcm-kpi-value bcm-tabular">{{ $networks->sum('wallets_count') }}</div>
            <div class="small text-muted">Total wallet terhubung</div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        @if($networks->isEmpty())
            <div class="bcm-empty-state text-muted">
                <div class="fw-semibold mb-1">Belum ada network terdaftar</div>
                <div class="small"><a href="{{ route('networks.create') }}">Tambah network baru</a> untuk mulai memantau jaringan blockchain.</div>
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bcm-table-head">
                        <tr>
                            <th>Nama Network</th>
                            <th>Chain ID</th>
                            <th>Simbol</th>
                            <th>Provider</th>
                            <th>API / RPC URL</th>
                            <th>Wallet Terdaftar</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($networks as $network)
                            <tr>
                                <td class="fw-semibold">{{ $network->nama_network }}</td>
                                <td>{{ $network->chain_id ?? '-' }}</td>
                                <td><span class="badge bg-info text-dark">{{ $network->simbol }}</span></td>
                                <td><span class="badge bg-secondary text-uppercase">{{ $network->provider ?? 'auto' }}</span></td>
                                <td class="small text-break">{{ $network->rpc_url }}</td>
                                <td>{{ $network->wallets_count }}</td>
                                <td>
                                    <span class="badge {{ $network->status ? 'bcm-badge-success' : 'bcm-badge-offline' }}">
                                        {{ $network->status ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                        <a href="{{ route('networks.edit', $network) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                        <form action="{{ route('networks.destroy', $network) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus network ini?')">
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
