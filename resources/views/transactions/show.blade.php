@extends('layouts.app')

@section('title', 'Detail Transaksi - ChainPulse')
@section('page_title', 'Transaction Detail')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">
            Detail Transaksi Monitoring
            @if(str_contains((string) $transaction->wallet?->name, '[DEMO]'))
                <span class="badge bg-warning text-dark fs-6 align-middle ms-2">DEMO</span>
            @endif
        </h1>
        <p class="text-muted small mb-0">Informasi lengkap transaksi dan histori perubahan status.</p>
    </div>
    <a href="{{ route('monitoring') }}" class="btn btn-outline-secondary btn-sm">Kembali ke Monitoring</a>
</div>

@if(str_contains((string) $transaction->wallet?->name, '[DEMO]'))
    <div class="alert alert-warning mb-4">
        <strong>Catatan DEMO:</strong> Transaksi dan histori ini merupakan data simulasi untuk keperluan demonstrasi sistem, bukan data transaksi blockchain aktual.
    </div>
@endif

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header fw-semibold">Informasi Transaksi</div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-12">
                <div class="text-muted small">Transaction Hash</div>
                <div class="font-monospace text-break fw-semibold d-flex flex-wrap align-items-center gap-2">
                    <span>{{ $transaction->transaction_hash }}</span>
                    <button type="button" class="bcm-copy-btn" data-copy="{{ $transaction->transaction_hash }}" aria-label="Salin transaction hash" title="Salin hash">
                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M4 1.5H3a2 2 0 0 0-2 2V14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3.5a2 2 0 0 0-2-2h-1v1h1a1 1 0 0 1 1 1V14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1h1z"/><path d="M9.5 1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1-.5-.5v-1a.5.5 0 0 1 .5-.5zm-3-1A1.5 1.5 0 0 0 5 1.5v1A1.5 1.5 0 0 0 6.5 4h3A1.5 1.5 0 0 0 11 2.5v-1A1.5 1.5 0 0 0 9.5 0z"/></svg>
                    </button>
                </div>
            </div>
            <div class="col-md-6">
                <div class="text-muted small">Wallet</div>
                <div>{{ $transaction->wallet?->name ?? '-' }} ({{ $transaction->wallet?->network?->nama_network ?? 'BNB Smart Chain' }})</div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Status</div>
                <div>
                    <span class="badge {{ $transaction->status === 'ok' ? 'bcm-badge-success' : ($transaction->status === 'pending' ? 'bcm-badge-pending' : 'bcm-badge-failed') }}">
                        {{ strtoupper($transaction->status) }}
                    </span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Block Number</div>
                <div>{{ $transaction->block_number ?? '-' }}</div>
            </div>
            <div class="col-md-6">
                <div class="text-muted small">From Address</div>
                <div class="font-monospace text-break d-flex flex-wrap align-items-center gap-2">
                    <span>{{ $transaction->from_address }}</span>
                    <button type="button" class="bcm-copy-btn" data-copy="{{ $transaction->from_address }}" aria-label="Salin alamat pengirim" title="Salin address">
                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M4 1.5H3a2 2 0 0 0-2 2V14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3.5a2 2 0 0 0-2-2h-1v1h1a1 1 0 0 1 1 1V14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1h1z"/><path d="M9.5 1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1-.5-.5v-1a.5.5 0 0 1 .5-.5zm-3-1A1.5 1.5 0 0 0 5 1.5v1A1.5 1.5 0 0 0 6.5 4h3A1.5 1.5 0 0 0 11 2.5v-1A1.5 1.5 0 0 0 9.5 0z"/></svg>
                    </button>
                </div>
            </div>
            <div class="col-md-6">
                <div class="text-muted small">To Address</div>
                <div class="font-monospace text-break d-flex flex-wrap align-items-center gap-2">
                    <span>{{ $transaction->to_address }}</span>
                    <button type="button" class="bcm-copy-btn" data-copy="{{ $transaction->to_address }}" aria-label="Salin alamat penerima" title="Salin address">
                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M4 1.5H3a2 2 0 0 0-2 2V14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3.5a2 2 0 0 0-2-2h-1v1h1a1 1 0 0 1 1 1V14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1h1z"/><path d="M9.5 1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1-.5-.5v-1a.5.5 0 0 1 .5-.5zm-3-1A1.5 1.5 0 0 0 5 1.5v1A1.5 1.5 0 0 0 6.5 4h3A1.5 1.5 0 0 0 11 2.5v-1A1.5 1.5 0 0 0 9.5 0z"/></svg>
                    </button>
                </div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">Value</div>
                <div>
                    {{ rtrim(rtrim((string) $transaction->value, '0'), '.') ?: '0' }}
                    {{ $transaction->wallet?->network?->simbol ?? 'BNB' }}
                </div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">Gas Fee</div>
                <div>
                    {{ $transaction->gas_fee !== null ? (rtrim(rtrim((string) $transaction->gas_fee, '0'), '.') ?: '0') . ' ' . ($transaction->wallet?->network?->simbol ?? 'BNB') : '-' }}
                </div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">Timestamp</div>
                <div>{{ $transaction->transaction_timestamp ?? '-' }}</div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-header fw-semibold">Histori Perubahan Status</div>
    <div class="card-body p-0">
        @if($transaction->histories->isEmpty())
            <div class="p-4 text-center text-muted">Belum ada histori status tercatat.</div>
        @else
            <div class="table-responsive">
                <table class="table table-striped mb-0">
                    <thead class="bcm-table-head">
                        <tr>
                            <th>Waktu</th>
                            <th>Status</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($transaction->histories as $history)
                            <tr>
                                <td class="small text-muted">{{ $history->created_at }}</td>
                                <td>
                                    <span class="badge {{ $history->status === 'ok' ? 'bcm-badge-success' : 'bcm-badge-offline' }}">
                                        {{ strtoupper($history->status) }}
                                    </span>
                                </td>
                                <td>{{ $history->description ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
