@extends('layouts.app')

@section('title', 'Multi-Chain Blockchain Explorer & Intelligence Dashboard')
@section('page_title', 'Multi-Chain Intelligence Dashboard')

@section('content')
@php
    $liveNetworkCount = $networkOverviews->where('status', 'live')->count();
    $unavailableNetworkCount = $networkOverviews->where('status', 'unavailable')->count();
    $offlineNetworkCount = $networkOverviews->where('status', 'offline')->count();
    $totalOverviewCount = max(1, $networkOverviews->count());

    $liveChartItems = $networkOverviews->filter(fn ($item) => $item['status'] === 'live' && $item['block_number'] !== null)->values();
    $maxBlockTxCount = max(1, (int) $liveChartItems->max('tx_count'));

    $pageTxs = collect($liveTransactions->items());
    $nativeFeedCount = $pageTxs->where('tx_type', 'Native Transfer')->count();
    $contractFeedCount = $pageTxs->where('tx_type', 'Contract Interaction')->count();
    $feedTotalCount = max(1, $nativeFeedCount + $contractFeedCount);
@endphp

{{-- 1. Command Search Panel --}}
<div class="bcm-search-panel mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <h1 class="h5 fw-bold mb-0">Multi-Chain Blockchain Explorer</h1>
                <span class="badge bcm-badge-live"><span class="bcm-live-dot" aria-hidden="true"></span>Live Telemetry</span>
            </div>
            <p class="text-muted small mb-0">
                Dashboard Monitoring &amp; eksplorasi lintas jaringan EVM dan Non-EVM secara terpadu.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('explorer') }}" class="btn btn-outline-secondary btn-sm">Explorer Lengkap</a>
            @auth
                <a href="{{ route('wallets.create') }}" class="btn btn-primary btn-sm">+ Tambah Wallet</a>
            @endauth
        </div>
    </div>

    <form action="{{ route('explorer.search') }}" method="GET" class="row g-2" data-loading-form>
        <div class="col-md-3">
            <select name="network_id" class="form-select" aria-label="Pilih Jaringan">
                @foreach($networks->where('status', true) as $net)
                    <option value="{{ $net->id }}" {{ strtoupper((string) $net->simbol) === 'BNB' ? 'selected' : '' }}>
                        {{ $net->nama_network }} ({{ $net->simbol }})
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-md-9">
            <div class="input-group">
                <input
                    type="text"
                    name="query"
                    class="form-control"
                    placeholder="Cari Address (0x.../G.../1.../T...), Transaction Hash, atau Block Number..."
                    aria-label="Address, Transaction Hash, atau Block Number"
                    required
                >
                <button class="btn btn-primary px-4 fw-semibold" type="submit" data-loading-text="Mencari...">Search</button>
            </div>
        </div>
    </form>
</div>

{{-- 2. Role-Based KPI Cards --}}
@guest
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="bcm-kpi-card d-flex justify-content-between align-items-start">
                <div>
                    <div class="bcm-kpi-label">Supported Networks</div>
                    <div class="bcm-kpi-value bcm-tabular">{{ $totalSupportedNetworks }}</div>
                    <div class="small text-muted">Terdaftar di konfigurasi</div>
                </div>
                <span class="bcm-kpi-icon blue" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="currentColor" viewBox="0 0 16 16"><path d="M8 0a8 8 0 1 0 0 16A8 8 0 0 0 8 0"/></svg>
                </span>
            </div>
        </div>
        <div class="col-md-6">
            <div class="bcm-kpi-card d-flex justify-content-between align-items-start">
                <div>
                    <div class="bcm-kpi-label">Active Networks</div>
                    <div class="bcm-kpi-value bcm-tabular text-success">{{ $activeNetworks }}</div>
                    <div class="small text-muted">{{ $liveNetworkCount }} provider merespons Live</div>
                </div>
                <span class="bcm-kpi-icon cyan" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="currentColor" viewBox="0 0 16 16"><path d="M6 2a.5.5 0 0 1 .47.33L10 12.036l1.53-4.208A.5.5 0 0 1 12 7.5h3.5a.5.5 0 0 1 0 1h-3.15l-1.88 5.17a.5.5 0 0 1-.94 0L6 3.964 4.47 8.171A.5.5 0 0 1 4 8.5H.5a.5.5 0 0 1 0-1h3.15l1.88-5.17A.5.5 0 0 1 6 2"/></svg>
                </span>
            </div>
        </div>
    </div>
@else
    @php $isAdmin = auth()->user()->role === 'admin'; @endphp
    <div class="row g-3 mb-4 {{ $isAdmin ? 'row-cols-1 row-cols-sm-2 row-cols-xl-5' : '' }}">
        <div class="{{ $isAdmin ? 'col' : 'col-md-3 col-sm-6' }}">
            <div class="bcm-kpi-card d-flex justify-content-between align-items-start">
                <div>
                    <div class="bcm-kpi-label">Supported Networks</div>
                    <div class="bcm-kpi-value bcm-tabular">{{ $totalSupportedNetworks }}</div>
                    <div class="small text-muted">Terdaftar di konfigurasi</div>
                </div>
                <span class="bcm-kpi-icon blue" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M8 0a8 8 0 1 0 0 16A8 8 0 0 0 8 0"/></svg>
                </span>
            </div>
        </div>
        <div class="{{ $isAdmin ? 'col' : 'col-md-3 col-sm-6' }}">
            <div class="bcm-kpi-card d-flex justify-content-between align-items-start">
                <div>
                    <div class="bcm-kpi-label">Active Networks</div>
                    <div class="bcm-kpi-value bcm-tabular text-success">{{ $activeNetworks }}</div>
                    <div class="small text-muted">{{ $liveNetworkCount }} Live saat ini</div>
                </div>
                <span class="bcm-kpi-icon cyan" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M6 2a.5.5 0 0 1 .47.33L10 12.036l1.53-4.208A.5.5 0 0 1 12 7.5h3.5a.5.5 0 0 1 0 1h-3.15l-1.88 5.17a.5.5 0 0 1-.94 0L6 3.964 4.47 8.171A.5.5 0 0 1 4 8.5H.5a.5.5 0 0 1 0-1h3.15l1.88-5.17A.5.5 0 0 1 6 2"/></svg>
                </span>
            </div>
        </div>
        <div class="{{ $isAdmin ? 'col' : 'col-md-3 col-sm-6' }}">
            <div class="bcm-kpi-card d-flex justify-content-between align-items-start">
                <div>
                    <div class="bcm-kpi-label">{{ $isAdmin ? 'Total Transactions' : 'My Transactions' }}</div>
                    <div class="bcm-kpi-value bcm-tabular">{{ $totalTransactions }}</div>
                    <div class="small d-flex flex-wrap gap-1 mt-1">
                        <span class="badge bcm-badge-success">{{ $successTransactions }} OK</span>
                        <span class="badge bcm-badge-pending">{{ $failedTransactions }} Lainnya</span>
                    </div>
                </div>
                <span class="bcm-kpi-icon orange" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M1 11a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v3a1 1 0 0 1-1 1H2a1 1 0 0 1-1-1zm5-4a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v7a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1zm5-5a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1h-2a1 1 0 0 1-1-1z"/></svg>
                </span>
            </div>
        </div>
        <div class="{{ $isAdmin ? 'col' : 'col-md-3 col-sm-6' }}">
            <div class="bcm-kpi-card d-flex justify-content-between align-items-start">
                <div>
                    <div class="bcm-kpi-label">{{ $isAdmin ? 'Total Wallets' : 'My Wallets' }}</div>
                    <div class="bcm-kpi-value bcm-tabular">{{ $totalWallets }}</div>
                    <div class="small text-success">{{ $activeWallets }} aktif dipantau</div>
                </div>
                <span class="bcm-kpi-icon blue" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M0 3a2 2 0 0 1 2-2h13.5a.5.5 0 0 1 0 1H15v2a1 1 0 0 1 1 1v8.5a1.5 1.5 0 0 1-1.5 1.5h-12A2.5 2.5 0 0 1 0 12.5z"/></svg>
                </span>
            </div>
        </div>
        @if($isAdmin)
            <div class="col">
                <div class="bcm-kpi-card d-flex justify-content-between align-items-start">
                    <div>
                        <div class="bcm-kpi-label">Total Users</div>
                        <div class="bcm-kpi-value bcm-tabular">{{ $totalUsers }}</div>
                        <div class="small text-muted">Pengguna terdaftar</div>
                    </div>
                    <span class="bcm-kpi-icon cyan" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M7 14s-1 0-1-1 1-4 5-4 5 3 5 4-1 1-1 1zm4-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6m-5.784 6A2.24 2.24 0 0 1 5 13c0-1.355.68-2.75 1.936-3.72A6.3 6.3 0 0 0 5 9c-4 0-5 3-5 4s1 1 1 1zM4.5 8a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5"/></svg>
                    </span>
                </div>
            </div>
        @endif
    </div>
@endguest

{{-- 3. Intelligence Activity & Health Charts (100% Real Snapshot Data) --}}
<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="h6 fw-bold mb-0">Blockchain Block Activity</h2>
                    <div class="small text-muted">Jumlah transaksi pada block terbaru per jaringan Live</div>
                </div>
                <span class="badge bcm-badge-symbol bcm-tabular">{{ $liveChartItems->count() }} Live Chains</span>
            </div>
            <div class="card-body">
                @if($liveChartItems->isEmpty())
                    <div class="bcm-empty-state text-muted small py-4">
                        Belum ada metrik block live yang tersedia saat ini.
                    </div>
                @else
                    @foreach($liveChartItems->take(6) as $chartItem)
                        @php
                            $txCount = (int) ($chartItem['tx_count'] ?? 0);
                            $pct = round(($txCount / $maxBlockTxCount) * 100);
                        @endphp
                        <div
                            class="bcm-bar-row"
                            data-bs-toggle="tooltip"
                            title="{{ $chartItem['network']->nama_network }} | Block #{{ number_format((int) $chartItem['block_number']) }} | {{ $txCount }} txns | Gas: {{ $chartItem['gas_price_gwei'] ?? '-' }}"
                        >
                            <div class="small fw-semibold text-truncate">{{ $chartItem['network']->simbol }}</div>
                            <div class="bcm-bar-track">
                                <div class="bcm-bar-fill" style="width: {{ max(4, $pct) }}%;"></div>
                            </div>
                            <div class="small text-end font-monospace text-muted bcm-tabular">{{ $txCount }} tx</div>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="h6 fw-bold mb-0">Provider Health &amp; Feed Mix</h2>
                    <div class="small text-muted">Distribusi status RPC dan klasifikasi transaksi live</div>
                </div>
                <span class="small text-muted bcm-tabular">{{ now()->format('H:i:s') }}</span>
            </div>
            <div class="card-body d-flex flex-column justify-content-between gap-3">
                <div>
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="fw-semibold">Network Provider Health</span>
                        <span class="text-muted bcm-tabular">{{ $liveNetworkCount }}/{{ $networkOverviews->count() }} Live</span>
                    </div>
                    <div class="bcm-stacked-track mb-2">
                        <div class="bcm-seg-live" style="width: {{ round(($liveNetworkCount / $totalOverviewCount) * 100) }}%;" data-bs-toggle="tooltip" title="Live: {{ $liveNetworkCount }} jaringan"></div>
                        <div class="bcm-seg-unavailable" style="width: {{ round(($unavailableNetworkCount / $totalOverviewCount) * 100) }}%;" data-bs-toggle="tooltip" title="Unavailable: {{ $unavailableNetworkCount }} jaringan"></div>
                        <div class="bcm-seg-offline" style="width: {{ round(($offlineNetworkCount / $totalOverviewCount) * 100) }}%;" data-bs-toggle="tooltip" title="Offline: {{ $offlineNetworkCount }} jaringan"></div>
                    </div>
                    <div class="d-flex flex-wrap gap-3 small text-muted">
                        <span><span class="badge bcm-badge-live me-1">&nbsp;</span>Live ({{ $liveNetworkCount }})</span>
                        <span><span class="badge bcm-badge-pending me-1">&nbsp;</span>Unavailable ({{ $unavailableNetworkCount }})</span>
                        <span><span class="badge bcm-badge-offline me-1">&nbsp;</span>Offline ({{ $offlineNetworkCount }})</span>
                    </div>
                </div>

                <div class="pt-2 border-top" style="border-color: var(--bcm-border-color) !important;">
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="fw-semibold">Live Feed Classification (Halaman Ini)</span>
                        <span class="text-muted bcm-tabular">{{ $pageTxs->count() }} tx</span>
                    </div>
                    <div class="bcm-stacked-track mb-2">
                        <div class="bcm-seg-native" style="width: {{ $pageTxs->isEmpty() ? 0 : round(($nativeFeedCount / $feedTotalCount) * 100) }}%;" data-bs-toggle="tooltip" title="Native Transfer: {{ $nativeFeedCount }}"></div>
                        <div class="bcm-seg-contract" style="width: {{ $pageTxs->isEmpty() ? 0 : round(($contractFeedCount / $feedTotalCount) * 100) }}%;" data-bs-toggle="tooltip" title="Contract Interaction: {{ $contractFeedCount }}"></div>
                    </div>
                    <div class="d-flex flex-wrap gap-3 small text-muted">
                        <span><span class="badge bcm-badge-native me-1">Native</span>{{ $nativeFeedCount }}</span>
                        <span><span class="badge bcm-badge-contract me-1">Contract</span>{{ $contractFeedCount }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- 4. Network Overview --}}
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h6 fw-bold mb-0">Network Overview (Live Status)</h2>
        <span class="text-muted small bcm-tabular">Diperbarui {{ now()->format('H:i:s') }} &middot; Cache 30d</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bcm-table-head">
                    <tr>
                        <th>Network</th>
                        <th><span class="bcm-term-help" data-bs-toggle="tooltip" title="Identitas unik jaringan blockchain EVM">Chain ID</span></th>
                        <th>Provider</th>
                        <th>Latest Block</th>
                        <th><span class="bcm-term-help" data-bs-toggle="tooltip" title="Biaya rata-rata eksekusi transaksi pada jaringan (dalam Gwei)">Gas Price</span></th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($networkOverviews as $item)
                        @php $net = $item['network']; @endphp
                        <tr>
                            <td>
                                <span class="fw-semibold">{{ $net->nama_network }}</span>
                                <span class="badge bcm-badge-symbol ms-1">{{ $net->simbol }}</span>
                            </td>
                            <td class="bcm-tabular">{{ $net->chain_id ?? '-' }}</td>
                            <td class="small text-muted">{{ $item['provider_name'] }}</td>
                            <td class="font-monospace">
                                @if($item['block_number'] !== null)
                                    <a href="{{ route('explorer.search', ['network_id' => $net->id, 'query' => $item['block_number']]) }}" class="text-decoration-none">
                                        #{{ number_format($item['block_number']) }}
                                    </a>
                                @else
                                    <span class="text-muted">Unavailable</span>
                                @endif
                            </td>
                            <td class="small bcm-tabular">{{ $item['gas_price_gwei'] ?? '-' }}</td>
                            <td>
                                @if($item['status'] === 'live')
                                    <span class="badge bcm-badge-live"><span class="bcm-live-dot" aria-hidden="true"></span>Live</span>
                                @elseif($item['status'] === 'offline')
                                    <span class="badge bcm-badge-offline">Offline</span>
                                @else
                                    <span class="badge bcm-badge-pending" data-bs-toggle="tooltip" title="Provider RPC/API sedang tidak merespons atau timeout">Unavailable</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- 5. Latest Blocks & Latest Transactions --}}
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h2 class="h6 fw-bold mb-0">Latest Blocks</h2>
                <form action="{{ route('dashboard') }}" method="GET" class="d-flex gap-1">
                    @if($txNetworkFilter)
                        <input type="hidden" name="tx_network_id" value="{{ $txNetworkFilter }}">
                    @endif
                    <select name="block_network_id" class="form-select form-select-sm" aria-label="Filter Jaringan Latest Blocks" data-auto-submit data-loading-target="latestBlocksBody">
                        <option value="">Semua Jaringan</option>
                        @foreach($networks->where('status', true) as $net)
                            <option value="{{ $net->id }}" {{ (string) $blockNetworkFilter === (string) $net->id ? 'selected' : '' }}>
                                {{ $net->nama_network }}
                            </option>
                        @endforeach
                    </select>
                </form>
            </div>
            <div class="card-body p-0" id="latestBlocksBody">
                @if($latestBlocks->isEmpty())
                    <div class="bcm-empty-state text-muted small">
                        <div class="fw-semibold mb-1">Belum ada data block live</div>
                        <div>Pilih jaringan lain atau gunakan <a href="{{ route('explorer') }}">Explorer</a> untuk mencari block secara langsung.</div>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bcm-table-head">
                                <tr>
                                    <th>Network</th>
                                    <th>Block</th>
                                    <th>Txns</th>
                                    <th>Timestamp</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($latestBlocks as $blk)
                                    <tr>
                                        <td>
                                            <div class="fw-semibold small">{{ $blk['network']->nama_network }}</div>
                                            <div class="text-muted" style="font-size: 0.72rem;">{{ $blk['network']->simbol }}</div>
                                        </td>
                                        <td class="font-monospace small">
                                            <a href="{{ route('explorer.search', ['network_id' => $blk['network']->id, 'query' => $blk['block_number']]) }}" class="text-decoration-none">
                                                #{{ number_format($blk['block_number']) }}
                                            </a>
                                        </td>
                                        <td class="small bcm-tabular">{{ $blk['tx_count'] ?? 0 }}</td>
                                        <td class="small text-muted bcm-tabular">{{ $blk['timestamp'] ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h2 class="h6 fw-bold mb-0">Latest Transactions</h2>
                    <span class="badge bcm-badge-live"><span class="bcm-live-dot" aria-hidden="true"></span>Live</span>
                    <span class="text-muted small d-none d-sm-inline bcm-tabular">{{ now()->format('H:i:s') }}</span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <form action="{{ route('dashboard') }}" method="GET" class="d-flex gap-1">
                        @if($blockNetworkFilter)
                            <input type="hidden" name="block_network_id" value="{{ $blockNetworkFilter }}">
                        @endif
                        <select name="tx_network_id" class="form-select form-select-sm" aria-label="Filter Jaringan Latest Transactions" data-auto-submit data-loading-target="latestTxBody">
                            <option value="">Semua Jaringan</option>
                            @foreach($networks->where('status', true)->filter(fn ($n) => ($n->chain_family ?? 'evm') === 'evm') as $net)
                                <option value="{{ $net->id }}" {{ (string) $txNetworkFilter === (string) $net->id ? 'selected' : '' }}>
                                    {{ $net->nama_network }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                    @auth
                        <a href="{{ route('monitoring') }}" class="btn btn-sm btn-outline-secondary">Monitoring</a>
                    @endauth
                </div>
            </div>
            <div class="card-body p-0" id="latestTxBody">
                @if(!empty($txNetworkErrors))
                    <div class="alert alert-warning rounded-0 mb-0 border-start-0 border-end-0 border-top-0 small">
                        <strong>Sebagian jaringan tidak tersedia:</strong>
                        {{ implode(', ', array_keys($txNetworkErrors)) }} (Unavailable).
                    </div>
                @endif

                @if($liveTransactions->isEmpty())
                    <div class="bcm-empty-state text-muted">
                        <div class="fw-semibold mb-1">Belum ada transaksi live untuk filter ini</div>
                        <div class="small">Coba pilih filter <strong>Semua Jaringan</strong> atau cari langsung di <a href="{{ route('explorer') }}">Blockchain Explorer</a>.</div>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bcm-table-head">
                                <tr>
                                    <th>Network</th>
                                    <th>Transaction Hash</th>
                                    <th>From / To</th>
                                    <th>Value</th>
                                    <th>Block</th>
                                    <th>Status</th>
                                    <th>Timestamp</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($liveTransactions as $tx)
                                    <tr>
                                        <td class="small">
                                            <div class="fw-semibold">{{ $tx['network_name'] }}</div>
                                            <span class="badge bcm-badge-symbol">{{ $tx['symbol'] }}</span>
                                        </td>
                                        <td class="font-monospace small text-nowrap">
                                            <a href="{{ route('explorer.search', ['network_id' => $tx['network_id'], 'query' => $tx['hash']]) }}" class="text-decoration-none" data-bs-toggle="tooltip" title="{{ $tx['hash'] }}">
                                                {{ \Illuminate\Support\Str::limit($tx['hash'], 14, '...') }}
                                            </a>
                                            <button type="button" class="bcm-copy-btn" data-copy="{{ $tx['hash'] }}" aria-label="Salin transaction hash" title="Salin hash">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M4 1.5H3a2 2 0 0 0-2 2V14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3.5a2 2 0 0 0-2-2h-1v1h1a1 1 0 0 1 1 1V14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1h1z"/><path d="M9.5 1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1-.5-.5v-1a.5.5 0 0 1 .5-.5zm-3-1A1.5 1.5 0 0 0 5 1.5v1A1.5 1.5 0 0 0 6.5 4h3A1.5 1.5 0 0 0 11 2.5v-1A1.5 1.5 0 0 0 9.5 0z"/></svg>
                                            </button>
                                        </td>
                                        <td class="font-monospace small text-nowrap">
                                            <div data-bs-toggle="tooltip" title="{{ $tx['from'] }}">From: {{ \Illuminate\Support\Str::limit($tx['from'], 12, '...') }}</div>
                                            <div class="text-muted" data-bs-toggle="tooltip" title="{{ $tx['to'] }}">To: {{ \Illuminate\Support\Str::limit($tx['to'], 12, '...') }}</div>
                                        </td>
                                        <td class="small bcm-tabular">
                                            <div>{{ $tx['value'] }} {{ $tx['symbol'] }}</div>
                                            @if(!empty($tx['tx_type']))
                                                <span
                                                    class="badge {{ $tx['tx_type'] === 'Native Transfer' ? 'bcm-badge-native' : 'bcm-badge-contract' }}"
                                                    style="font-size: 0.7rem;"
                                                    data-bs-toggle="tooltip"
                                                    title="{{ $tx['tx_type'] === 'Native Transfer' ? 'Transfer koin native langsung antar alamat' : 'Interaksi atau pemanggilan smart contract' }}"
                                                >
                                                    {{ $tx['tx_type'] === 'Native Transfer' ? 'Native' : 'Contract' }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="font-monospace small">
                                            @if(!empty($tx['block_number']))
                                                <a href="{{ route('explorer.search', ['network_id' => $tx['network_id'], 'query' => $tx['block_number']]) }}" class="text-decoration-none">
                                                    #{{ number_format((int) $tx['block_number']) }}
                                                </a>
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge {{ $tx['status'] === 'ok' ? 'bcm-badge-success' : ($tx['status'] === 'pending' ? 'bcm-badge-pending' : 'bcm-badge-failed') }}">
                                                {{ strtoupper($tx['status']) }}
                                            </span>
                                        </td>
                                        <td class="small text-muted bcm-tabular">{{ $tx['timestamp'] ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="p-3 border-top" style="border-color: var(--bcm-border-color) !important;">
                        {{ $liveTransactions->links('pagination::bootstrap-5') }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
