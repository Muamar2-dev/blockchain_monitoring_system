<?php

namespace App\Http\Controllers;

use App\Models\Network;
use App\Services\Blockchain\ChainFamilyValidator;
use App\Services\BlockscoutService;
use Illuminate\Http\Request;

class ExplorerController extends Controller
{
    public function __construct(
        private readonly BlockscoutService $blockscout
    ) {}

    public function index(Request $request)
    {
        $networks = Network::where('status', true)->orderBy('nama_network')->get();
        $selectedNetwork = $this->resolveSelectedNetwork($networks, $request->input('network_id'));

        return view('explorer.index', compact('networks', 'selectedNetwork'));
    }

    public function search(Request $request)
    {
        $request->validate([
            'query' => 'required|string|max:255',
            'network_id' => 'nullable|exists:networks,id',
            'cursor' => 'nullable|string|max:1000',
            'page' => 'nullable|integer|min:1',
        ]);

        $networks = Network::where('status', true)->orderBy('nama_network')->get();
        $selectedNetwork = $this->resolveSelectedNetwork($networks, $request->input('network_id'));

        $query = trim($request->input('query'));
        $chainFamily = $selectedNetwork->chain_family ?? 'evm';

        $isAddress = ChainFamilyValidator::isValidAddress($query, $chainFamily);
        $isTransaction = ChainFamilyValidator::isValidTransactionId($query, $chainFamily);
        $isBlockNumber = !$isAddress && !$isTransaction && ctype_digit($query);

        if (!$isAddress && !$isTransaction && !$isBlockNumber) {
            return back()->withErrors([
                'query' => ChainFamilyValidator::explorerQueryErrorMessage($chainFamily),
            ])->withInput();
        }

        $symbol = $selectedNetwork->simbol;

        try {
            if ($isBlockNumber) {
                $block = $this->blockscout->getBlockByNumber($query, $selectedNetwork);

                return view('explorer.index', [
                    'networks' => $networks,
                    'selectedNetwork' => $selectedNetwork,
                    'resultType' => 'block',
                    'block' => $block,
                    'source' => $block['source'] ?? 'Blockchain RPC',
                    'query' => $query,
                ]);
            }

            if ($isAddress) {
                $data = $this->blockscout->getAddressInfo($query, $selectedNetwork);
                $address = $data['address'];
                $scale = ((int) ($selectedNetwork->decimals ?? 18)) <= 8
                    ? (int) ($selectedNetwork->decimals ?? 6)
                    : 6;

                $address['formatted_balance'] = array_key_exists('coin_balance', $address)
                    ? $this->blockscout->formatNativeAmount((string) ($address['coin_balance'] ?? '0'), $selectedNetwork, $scale) . ' ' . $symbol
                    : 'Tidak tersedia';

                $transactions = [];
                $nextCursor = null;
                $txSource = null;
                $txNotice = null;

                if ($this->blockscout->canFetchHistoryForNetwork($selectedNetwork)) {
                    try {
                        $cursor = $request->input('cursor');
                        $page = (int) $request->input('page', 1);
                        $txPage = $this->blockscout->getAddressTransactionsPaginated($query, $selectedNetwork, 10, $cursor, $page);
                        $transactions = $txPage['items'] ?? [];
                        $nextCursor = $txPage['next_cursor'] ?? null;
                        $txSource = $txPage['source'] ?? null;
                    } catch (\Throwable $e) {
                        $txNotice = $e->getMessage();
                    }
                } else {
                    $txNotice = (int) ($selectedNetwork->chain_id ?? 0) === 56 || strtoupper((string) $symbol) === 'BNB'
                        ? 'Riwayat transaksi address belum tersedia karena ANKR_API_KEY (atau NODEREAL_API_KEY) belum dikonfigurasi pada file .env. RPC hanya menyediakan balance dan nonce (jumlah transaksi keluar).'
                        : "Riwayat transaksi address untuk {$selectedNetwork->nama_network} membutuhkan ANKR_API_KEY pada file .env. RPC hanya menyediakan balance dan nonce.";
                }

                return view('explorer.index', [
                    'networks' => $networks,
                    'selectedNetwork' => $selectedNetwork,
                    'resultType' => 'address',
                    'address' => $address,
                    'counters' => $data['counters'],
                    'source' => $data['source'] ?? 'Blockchain API',
                    'transactions' => $transactions,
                    'nextCursor' => $nextCursor,
                    'txSource' => $txSource,
                    'txNotice' => $txNotice,
                    'query' => $query,
                ]);
            }

            $transaction = $this->blockscout->getTransaction($query, $selectedNetwork);

            // Hanya ringkasan yang dikirim ke halaman publik
            $summary = [
                'hash' => $transaction['hash'] ?? $query,
                'status' => $transaction['status'] ?? 'Unknown',
                'block' => $transaction['block_number'] ?? $transaction['block'] ?? null,
                'timestamp' => $transaction['timestamp'] ?? null,
            ];

            return view('explorer.index', [
                'networks' => $networks,
                'selectedNetwork' => $selectedNetwork,
                'resultType' => 'transaction',
                'summary' => $summary,
                'source' => $transaction['source'] ?? 'Blockchain API',
                'query' => $query,
            ]);
        } catch (\RuntimeException $e) {
            return back()->withErrors([
                'query' => $e->getMessage(),
            ])->withInput();
        } catch (\Throwable $e) {
            return back()->withErrors([
                'query' => 'Tidak dapat menghubungi Blockchain API/RPC. Coba lagi.',
            ])->withInput();
        }
    }

    private function resolveSelectedNetwork($networks, mixed $networkId): object
    {
        if ($networkId) {
            $found = $networks->firstWhere('id', (int) $networkId);
            if ($found) {
                return $found;
            }
        }

        $bnb = $networks->first(fn ($n) => strtoupper((string) $n->simbol) === 'BNB');
        if ($bnb) {
            return $bnb;
        }

        if ($networks->isNotEmpty()) {
            return $networks->first();
        }

        return (object) [
            'id' => null,
            'nama_network' => 'BNB Smart Chain Mainnet (Chain ID 56)',
            'simbol' => 'BNB',
            'chain_family' => 'evm',
            'chain_id' => 56,
            'decimals' => 18,
            'rpc_url' => config('services.bsc.rpc_url', BlockscoutService::DEFAULT_BSC_RPC_URL),
        ];
    }
}
