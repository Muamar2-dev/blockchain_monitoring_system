@extends('layouts.app')

@section('title', 'Blockchain Explorer - ChainPulse')
@section('page_title', 'Blockchain Explorer')

@section('content')
<div class="bcm-search-panel mb-4">
    <div class="mb-3">
        <h1 class="h5 fw-bold mb-1">Blockchain Explorer</h1>
        <p class="text-muted small mb-0">
            Cari alamat wallet, transaction hash, atau block number pada <strong>BNB Smart Chain (Chain ID 56)</strong> maupun jaringan multi-chain lainnya.
        </p>
    </div>

    <form action="{{ route('explorer.search') }}" method="GET" class="row g-2" data-loading-form>
            @if(isset($networks) && $networks->isNotEmpty())
                <div class="col-md-3">
                    <select name="network_id" class="form-select" aria-label="Pilih Jaringan">
                        @foreach($networks as $network)
                            <option value="{{ $network->id }}" {{ ($selectedNetwork->id ?? null) == $network->id ? 'selected' : '' }}>
                                {{ $network->nama_network }} ({{ $network->simbol }})
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="{{ (isset($networks) && $networks->isNotEmpty()) ? 'col-md-9' : 'col-12' }}">
                <div class="input-group">
                    <input
                        type="text"
                        name="query"
                        class="form-control @error('query') is-invalid @enderror"
                        placeholder="Masukkan address, transaction hash, atau block number..."
                        aria-label="Address, Transaction Hash, atau Block Number"
                        value="{{ old('query', $query ?? '') }}"
                        required
                    >
                    <button class="btn btn-primary px-4" type="submit" data-loading-text="Mencari...">
                        Search
                    </button>
                </div>
            </div>
        </form>

        @error('query')
            <div class="alert alert-danger mt-3 mb-0 small py-2">{{ $message }}</div>
        @enderror
</div>

@isset($resultType)
    @if($resultType === 'address')
        <div class="card shadow-sm border-0">
            <div class="card-header fw-semibold d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Address Summary</span>
                <span class="badge bg-info text-dark">{{ $source ?? 'Blockchain API' }}</span>
            </div>
            <div class="card-body">
                <p><strong>Network:</strong> {{ $selectedNetwork->nama_network ?? 'BNB Smart Chain Mainnet' }} ({{ $selectedNetwork->simbol ?? 'BNB' }})</p>
                <p>
                    <strong>Address:</strong>
                    <span class="font-monospace text-break">{{ $address['hash'] ?? $query }}</span>
                    <button type="button" class="bcm-copy-btn ms-1" data-copy="{{ $address['hash'] ?? $query }}" aria-label="Salin alamat wallet" title="Salin address">
                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M4 1.5H3a2 2 0 0 0-2 2V14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3.5a2 2 0 0 0-2-2h-1v1h1a1 1 0 0 1 1 1V14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1h1z"/><path d="M9.5 1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1-.5-.5v-1a.5.5 0 0 1 .5-.5zm-3-1A1.5 1.5 0 0 0 5 1.5v1A1.5 1.5 0 0 0 6.5 4h3A1.5 1.5 0 0 0 11 2.5v-1A1.5 1.5 0 0 0 9.5 0z"/></svg>
                    </button>
                </p>
                <p>
                    <strong>Balance:</strong>
                    {{ $address['formatted_balance'] ?? 'Tidak tersedia' }}
                    @if(isset($address['coin_balance']))
                        @php
                            $unitLabel = match ($selectedNetwork->chain_family ?? 'evm') {
                                'stellar' => 'Stroops',
                                'bitcoin' => 'Satoshis',
                                'tron' => 'Sun',
                                default => 'Wei',
                            };
                        @endphp
                        <span class="text-muted small">({{ $address['coin_balance'] }} {{ $unitLabel }})</span>
                    @endif
                </p>
                @if(isset($address['tron_bandwidth']) || isset($address['tron_energy']))
                    <p>
                        <strong>Resource TRON:</strong>
                        Bandwidth Tersedia: {{ $address['tron_bandwidth'] ?? '-' }} | Energy Tersedia: {{ $address['tron_energy'] ?? '-' }}
                    </p>
                @endif
                @if(isset($address['unconfirmed_balance_btc']))
                    <p>
                        <strong>Unconfirmed Balance:</strong>
                        {{ $address['unconfirmed_balance_btc'] }} BTC
                        <span class="text-muted small">
                            (Total Received: {{ $address['total_received_btc'] ?? '0' }} BTC | Total Sent: {{ $address['total_sent_btc'] ?? '0' }} BTC)
                        </span>
                    </p>
                @endif
                <p>
                    <strong>{{ $counters['counter_label'] ?? 'Nonce (Jumlah Transaksi Keluar)' }}:</strong>
                    {{ $counters['transactions_count'] ?? 'Tidak tersedia' }}
                </p>
                <p class="text-success mb-0">
                    Ringkasan address berhasil diperoleh dari {{ $source ?? 'Blockchain API' }}.
                </p>
                @if(!empty($txNotice))
                    <div class="alert alert-info mt-3 mb-0">
                        {{ $txNotice }}
                    </div>
                @endif
            </div>
        </div>

        @if(!empty($transactions))
            <div class="card shadow-sm border-0 mt-4">
                <div class="card-header fw-semibold d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>Riwayat Transaksi Terbaru (Masuk &amp; Keluar)</span>
                    <span class="badge bg-info text-dark">{{ $txSource ?? 'Indexer API' }}</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bcm-table-head">
                                <tr>
                                    <th>Hash</th>
                                    <th>From / To</th>
                                    <th>Value</th>
                                    <th>Block</th>
                                    <th>Status</th>
                                    <th>Timestamp</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($transactions as $tx)
                                    <tr>
                                        <td class="font-monospace small text-nowrap">
                                            <span data-bs-toggle="tooltip" title="{{ $tx['hash'] ?? '-' }}">{{ \Illuminate\Support\Str::limit($tx['hash'] ?? '-', 18, '...') }}</span>
                                            @if(!empty($tx['hash']))
                                                <button type="button" class="bcm-copy-btn" data-copy="{{ $tx['hash'] }}" aria-label="Salin hash transaksi" title="Salin hash">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M4 1.5H3a2 2 0 0 0-2 2V14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3.5a2 2 0 0 0-2-2h-1v1h1a1 1 0 0 1 1 1V14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1h1z"/><path d="M9.5 1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1-.5-.5v-1a.5.5 0 0 1 .5-.5zm-3-1A1.5 1.5 0 0 0 5 1.5v1A1.5 1.5 0 0 0 6.5 4h3A1.5 1.5 0 0 0 11 2.5v-1A1.5 1.5 0 0 0 9.5 0z"/></svg>
                                                </button>
                                            @endif
                                        </td>
                                        <td class="font-monospace small text-nowrap">
                                            @php
                                                $fromVal = $tx['from']['hash'] ?? ($tx['from'] ?? '-');
                                                $toVal = $tx['to']['hash'] ?? ($tx['to'] ?? 'Contract Creation');
                                            @endphp
                                            <div data-bs-toggle="tooltip" title="{{ $fromVal }}">From: {{ \Illuminate\Support\Str::limit($fromVal, 18, '...') }}</div>
                                            <div class="text-muted" data-bs-toggle="tooltip" title="{{ $toVal }}">To: {{ \Illuminate\Support\Str::limit($toVal, 18, '...') }}</div>
                                            @if(!empty($tx['utxo_summary']))
                                                <div class="text-info font-sans-serif" style="font-size: 0.75rem;">{{ $tx['utxo_summary'] }}</div>
                                            @endif
                                        </td>
                                        <td class="small">
                                            {{ $tx['formatted_value'] ?? \App\Services\BlockscoutService::weiToEth((string) ($tx['value'] ?? '0'), 6) }}
                                            {{ $tx['asset'] ?? ($selectedNetwork->simbol ?? 'BNB') }}
                                            @if(!empty($tx['is_non_native']))
                                                <span class="badge bcm-badge-symbol ms-1">Token</span>
                                            @endif
                                        </td>
                                        <td>{{ $tx['block_number'] ?? $tx['block'] ?? '-' }}</td>
                                        <td>
                                            @php $txStatus = strtolower((string) ($tx['status'] ?? 'unknown')); @endphp
                                            <span class="badge {{ $txStatus === 'ok' ? 'bcm-badge-success' : ($txStatus === 'pending' ? 'bcm-badge-pending' : 'bcm-badge-failed') }}">
                                                {{ strtoupper($txStatus) }}
                                            </span>
                                        </td>
                                        <td class="small text-muted">{{ $tx['timestamp'] ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                @if(!empty($nextCursor))
                    <div class="card-footer d-flex justify-content-end">
                        <a href="{{ route('explorer.search', ['network_id' => $selectedNetwork->id ?? null, 'query' => $query, 'cursor' => $nextCursor]) }}" class="btn btn-sm btn-outline-primary">
                            Halaman Berikutnya &rarr;
                        </a>
                    </div>
                @endif
            </div>
        @endif
    @elseif($resultType === 'transaction')
        <div class="card shadow-sm border-0">
            <div class="card-header fw-semibold d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Transaction Summary</span>
                <span class="badge bg-info text-dark">{{ $source ?? 'Blockchain API' }}</span>
            </div>
            <div class="card-body">
                <p><strong>Network:</strong> {{ $selectedNetwork->nama_network ?? 'BNB Smart Chain Mainnet' }} ({{ $selectedNetwork->simbol ?? 'BNB' }})</p>
                <p class="text-break">
                    <strong>Hash:</strong>
                    <span class="font-monospace">{{ $summary['hash'] }}</span>
                    <button type="button" class="bcm-copy-btn ms-1" data-copy="{{ $summary['hash'] }}" aria-label="Salin hash transaksi" title="Salin hash">
                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M4 1.5H3a2 2 0 0 0-2 2V14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3.5a2 2 0 0 0-2-2h-1v1h1a1 1 0 0 1 1 1V14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1h1z"/><path d="M9.5 1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1-.5-.5v-1a.5.5 0 0 1 .5-.5zm-3-1A1.5 1.5 0 0 0 5 1.5v1A1.5 1.5 0 0 0 6.5 4h3A1.5 1.5 0 0 0 11 2.5v-1A1.5 1.5 0 0 0 9.5 0z"/></svg>
                    </button>
                </p>
                <p>
                    <strong>Status:</strong>
                    <span class="badge {{ strtolower($summary['status']) === 'ok' ? 'bcm-badge-success' : (strtolower($summary['status']) === 'pending' ? 'bcm-badge-pending' : 'bcm-badge-failed') }}">
                        {{ strtoupper($summary['status']) }}
                    </span>
                </p>
                <p>
                    <strong>Block:</strong>
                    {{ $summary['block'] ?? 'Tidak tersedia' }}
                </p>
                <p>
                    <strong>Timestamp:</strong>
                    {{ $summary['timestamp'] ?? 'Tidak tersedia' }}
                </p>

                @guest
                    <div class="alert alert-warning mb-0">
                        Login diperlukan untuk melihat detail monitoring transaksi internal.
                        <a href="{{ route('login') }}">Login sekarang</a>
                    </div>
                @else
                    <div class="alert alert-success mb-0">
                        Anda sudah login. Untuk melihat detail transaksi &amp; histori monitoring, kelola wallet di halaman
                        <a href="{{ route('monitoring') }}">Monitoring</a>.
                    </div>
                @endguest
            </div>
        </div>
    @elseif($resultType === 'block')
        <div class="card shadow-sm border-0">
            <div class="card-header fw-semibold d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Block Summary</span>
                <span class="badge bg-info text-dark">{{ $source ?? 'Blockchain RPC' }}</span>
            </div>
            <div class="card-body">
                <p><strong>Network:</strong> {{ $selectedNetwork->nama_network ?? '-' }} ({{ $selectedNetwork->simbol ?? '' }})</p>
                <p><strong>Block Number:</strong> {{ $block['block_number'] ?? $query }}</p>
                <p class="text-break">
                    <strong>Block Hash:</strong>
                    <span class="font-monospace">{{ $block['hash'] ?? 'Tidak tersedia' }}</span>
                    @if(!empty($block['hash']))
                        <button type="button" class="bcm-copy-btn ms-1" data-copy="{{ $block['hash'] }}" aria-label="Salin block hash" title="Salin block hash">
                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M4 1.5H3a2 2 0 0 0-2 2V14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3.5a2 2 0 0 0-2-2h-1v1h1a1 1 0 0 1 1 1V14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1h1z"/><path d="M9.5 1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1-.5-.5v-1a.5.5 0 0 1 .5-.5zm-3-1A1.5 1.5 0 0 0 5 1.5v1A1.5 1.5 0 0 0 6.5 4h3A1.5 1.5 0 0 0 11 2.5v-1A1.5 1.5 0 0 0 9.5 0z"/></svg>
                        </button>
                    @endif
                </p>
                <p><strong>Timestamp:</strong> {{ $block['timestamp'] ?? 'Tidak tersedia' }}</p>
                <p><strong>Transaction Count:</strong> {{ $block['tx_count'] ?? 0 }}</p>
                @if(isset($block['gas_used']))
                    <p class="mb-0"><strong>Gas Used:</strong> {{ $block['gas_used'] }}</p>
                @endif
            </div>
        </div>
    @endif
@endisset
@endsection
