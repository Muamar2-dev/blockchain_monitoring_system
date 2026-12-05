<?php

namespace App\Http\Controllers;

use App\Models\Network;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\BlockscoutService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function __construct(
        private readonly BlockscoutService $blockscout
    ) {}

    public function index(Request $request)
    {
        $user = Auth::user();

        $txQuery = Transaction::query();

        $totalWallets = null;
        $activeWallets = null;
        $totalTransactions = null;
        $successTransactions = null;
        $failedTransactions = null;
        $totalUsers = null;

        if ($user && $user->role === 'admin') {
            $totalWallets = Wallet::count();
            $activeWallets = Wallet::where('status', true)->count();
            $totalTransactions = (clone $txQuery)->count();
            $successTransactions = (clone $txQuery)->where('status', 'ok')->count();
            $failedTransactions = (clone $txQuery)->where('status', '!=', 'ok')->count();
            $totalUsers = User::count();
        } elseif ($user) {
            $walletQuery = Wallet::where('user_id', $user->id);
            $txQuery->whereHas('wallet', fn ($q) => $q->where('user_id', $user->id));

            $totalWallets = (clone $walletQuery)->count();
            $activeWallets = (clone $walletQuery)->where('status', true)->count();
            $totalTransactions = (clone $txQuery)->count();
            $successTransactions = (clone $txQuery)->where('status', 'ok')->count();
            $failedTransactions = (clone $txQuery)->where('status', '!=', 'ok')->count();
        }

        $networks = Network::orderByRaw('CASE WHEN chain_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('chain_id')
            ->orderBy('nama_network')
            ->get();

        $totalSupportedNetworks = $networks->count();
        $activeNetworks = $networks->where('status', true)->count();

        $networkOverviews = $networks->map(function (Network $network) {
            $snapshot = $this->blockscout->getNetworkSnapshot($network);

            return [
                'network' => $network,
                'status' => $snapshot['status'],
                'block_number' => $snapshot['block_number'],
                'timestamp' => $snapshot['timestamp'],
                'tx_count' => $snapshot['tx_count'],
                'gas_price_gwei' => $snapshot['gas_price_gwei'],
                'provider_name' => $snapshot['provider_name'],
            ];
        });

        $blockNetworkFilter = $request->input('block_network_id');
        $latestBlocks = $networkOverviews
            ->filter(fn (array $item) => $item['status'] === 'live' && $item['block_number'] !== null)
            ->when($blockNetworkFilter, fn ($c) => $c->filter(fn ($item) => (string) $item['network']->id === (string) $blockNetworkFilter))
            ->values();

        // Live Multi-Chain Transactions from latest blocks (with caching & per-network fault isolation)
        $txNetworkFilter = $request->input('tx_network_id');
        $txTargetNetworks = $networks
            ->where('status', true)
            ->filter(fn (Network $n) => ($n->chain_family ?? 'evm') === 'evm')
            ->when($txNetworkFilter, fn ($c) => $c->filter(fn (Network $n) => (string) $n->id === (string) $txNetworkFilter));

        $allLiveTxs = collect();
        $txNetworkErrors = [];

        foreach ($txTargetNetworks as $net) {
            $result = $this->blockscout->getLatestNetworkTransactions($net, 5, 25);
            if ($result['status'] === 'live') {
                foreach ($result['transactions'] as $tx) {
                    $allLiveTxs->push($tx);
                }
            } elseif ($result['status'] === 'unavailable') {
                $txNetworkErrors[$net->nama_network] = $result['error'] ?? 'Unavailable';
            }
        }

        $sortedTxs = $allLiveTxs
            ->sort(function (array $a, array $b) {
                $cmp = ($b['timestamp_unix'] ?? 0) <=> ($a['timestamp_unix'] ?? 0);
                if ($cmp !== 0) {
                    return $cmp;
                }
                $blkCmp = ((int) ($b['block_number'] ?? 0)) <=> ((int) ($a['block_number'] ?? 0));
                if ($blkCmp !== 0) {
                    return $blkCmp;
                }
                return strcmp((string) ($b['hash'] ?? ''), (string) ($a['hash'] ?? ''));
            })
            ->values();

        $perPage = 10;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $liveTransactions = new LengthAwarePaginator(
            $sortedTxs->forPage($currentPage, $perPage)->values(),
            $sortedTxs->count(),
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('dashboard', compact(
            'totalWallets',
            'activeWallets',
            'totalTransactions',
            'successTransactions',
            'failedTransactions',
            'totalUsers',
            'totalSupportedNetworks',
            'activeNetworks',
            'networks',
            'networkOverviews',
            'latestBlocks',
            'liveTransactions',
            'txNetworkErrors',
            'blockNetworkFilter',
            'txNetworkFilter'
        ));
    }
}
