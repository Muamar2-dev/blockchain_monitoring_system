@extends('layouts.app')

@section('title', 'Monitoring Transaksi - ChainPulse')
@section('page_title', 'Transaction Monitoring')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Monitoring Transaksi</h1>
        <p class="text-muted small mb-0">Pantau transaksi dari database lokal dan sinkronkan wallet melalui RPC / Indexer API.</p>
    </div>
    <form action="{{ route('monitoring.sync') }}" method="POST" data-loading-form>
        @csrf
        <button type="submit" class="btn btn-success btn-sm" data-loading-text="Menyinkronkan...">
            Sync Semua Wallet Aktif
        </button>
    </form>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <form action="{{ route('monitoring') }}" method="GET" class="row g-3 align-items-end">
            <div class="col-md-5">
                <label for="wallet_id" class="form-label">Filter Wallet</label>
                <select name="wallet_id" id="wallet_id" class="form-select">
                    <option value="">-- Semua Wallet --</option>
                    @foreach($wallets as $wallet)
                        <option value="{{ $wallet->id }}" {{ request('wallet_id') == $wallet->id ? 'selected' : '' }}>
                            {{ $wallet->name }} ({{ $wallet->network?->simbol ?? 'BNB' }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="status" class="form-label">Filter Status</label>
                <select name="status" id="status" class="form-select">
                    <option value="">-- Semua Status --</option>
                    <option value="ok" {{ request('status') === 'ok' ? 'selected' : '' }}>OK</option>
                    <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>PENDING</option>
                    <option value="error" {{ request('status') === 'error' ? 'selected' : '' }}>ERROR</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
                <a href="{{ route('monitoring') }}" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        @if($transactions->isEmpty())
            <div class="bcm-empty-state text-muted">
                <div class="fw-semibold mb-1">Belum ada data transaksi tersimpan</div>
                <div class="small">Klik <strong>Sync Semua Wallet Aktif</strong> untuk mengambil transaksi nyata dari blockchain, atau <a href="{{ route('monitoring') }}">reset filter</a>.</div>
            </div>
        @else
            @php
                $hasDemoMonitoring = $transactions->getCollection()->contains(fn ($tx) => str_contains((string) $tx->wallet?->name, '[DEMO]'));
            @endphp
            @if($hasDemoMonitoring)
                <div class="alert alert-warning rounded-0 mb-0 border-start-0 border-end-0 border-top-0">
                    <strong>Data Simulasi (DEMO):</strong> Transaksi bertanda <span class="badge bg-warning text-dark">DEMO</span> adalah data demonstrasi di database lokal, bukan data blockchain aktual.
                </div>
            @endif
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bcm-table-head">
                        <tr>
                            <th>Wallet</th>
                            <th>Hash</th>
                            <th>From / To</th>
                            <th>Value</th>
                            <th>Block</th>
                            <th>Status</th>
                            <th>Timestamp</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($transactions as $tx)
                            <tr>
                                <td>
                                    <div class="fw-semibold">
                                        {{ $tx->wallet?->name ?? '-' }}
                                        @if(str_contains((string) $tx->wallet?->name, '[DEMO]'))
                                            <span class="badge bg-warning text-dark ms-1">DEMO (Simulasi)</span>
                                        @else
                                            <span class="badge bg-info text-dark ms-1">Aktual (RPC/Indexer)</span>
                                        @endif
                                    </div>
                                    <div class="small text-muted">{{ $tx->wallet?->network?->simbol ?? 'BNB' }}</div>
                                </td>
                                <td class="font-monospace small text-nowrap">
                                    <span data-bs-toggle="tooltip" title="{{ $tx->transaction_hash }}">{{ \Illuminate\Support\Str::limit($tx->transaction_hash, 18, '...') }}</span>
                                    <button type="button" class="bcm-copy-btn" data-copy="{{ $tx->transaction_hash }}" aria-label="Salin hash transaksi" title="Salin hash">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M4 1.5H3a2 2 0 0 0-2 2V14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3.5a2 2 0 0 0-2-2h-1v1h1a1 1 0 0 1 1 1V14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1h1z"/><path d="M9.5 1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1-.5-.5v-1a.5.5 0 0 1 .5-.5zm-3-1A1.5 1.5 0 0 0 5 1.5v1A1.5 1.5 0 0 0 6.5 4h3A1.5 1.5 0 0 0 11 2.5v-1A1.5 1.5 0 0 0 9.5 0z"/></svg>
                                    </button>
                                </td>
                                <td class="font-monospace small text-nowrap">
                                    <div data-bs-toggle="tooltip" title="{{ $tx->from_address }}">From: {{ \Illuminate\Support\Str::limit($tx->from_address, 14, '...') }}</div>
                                    <div class="text-muted" data-bs-toggle="tooltip" title="{{ $tx->to_address }}">To: {{ \Illuminate\Support\Str::limit($tx->to_address, 14, '...') }}</div>
                                </td>
                                <td class="small bcm-tabular">
                                    {{ rtrim(rtrim(number_format((float) $tx->value, 8, '.', ''), '0'), '.') ?: '0' }}
                                    {{ $tx->wallet?->network?->simbol ?? 'BNB' }}
                                </td>
                                <td>{{ $tx->block_number ?? '-' }}</td>
                                <td>
                                    <span class="badge {{ $tx->status === 'ok' ? 'bcm-badge-success' : ($tx->status === 'pending' ? 'bcm-badge-pending' : 'bcm-badge-failed') }}">
                                        {{ strtoupper($tx->status) }}
                                    </span>
                                </td>
                                <td class="small text-muted">{{ $tx->transaction_timestamp ?? '-' }}</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('transactions.show', $tx->transaction_hash) }}" class="btn btn-sm btn-outline-primary">
                                        Detail &amp; Histori
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3">
                {{ $transactions->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
</div>
@endsection
