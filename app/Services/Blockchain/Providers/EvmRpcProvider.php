<?php

namespace App\Services\Blockchain\Providers;

use App\Models\Network;
use App\Services\Blockchain\BlockchainProviderInterface;
use App\Services\Blockchain\Concerns\EvmFormatting;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;

class EvmRpcProvider implements BlockchainProviderInterface
{
    use EvmFormatting;

    public function getName(): string
    {
        return 'EVM JSON-RPC';
    }

    public function supports(Network $network): bool
    {
        return trim((string) $network->rpc_url) !== ''
            && !str_contains(strtolower((string) $network->rpc_url), 'blockscout');
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function getAddressInfo(Network $network, string $address): array
    {
        $rpcUrl = rtrim(trim((string) $network->rpc_url), '/');
        $balanceHex = $this->jsonRpcCall($rpcUrl, 'eth_getBalance', [$address, 'latest']);
        $nonceHex = $this->jsonRpcCall($rpcUrl, 'eth_getTransactionCount', [$address, 'latest']);

        return [
            'address' => [
                'hash' => $address,
                'coin_balance' => is_string($balanceHex) ? self::hexToDecString($balanceHex) : '0',
            ],
            'counters' => [
                'transactions_count' => is_string($nonceHex) ? self::hexToDecString($nonceHex) : '0',
            ],
            'source' => "{$network->nama_network} RPC",
        ];
    }

    public function getTransaction(Network $network, string $hash): array
    {
        $rpcUrl = rtrim(trim((string) $network->rpc_url), '/');
        $tx = $this->jsonRpcCall($rpcUrl, 'eth_getTransactionByHash', [$hash]);

        if (!is_array($tx) || empty($tx['hash'])) {
            throw new \RuntimeException("Transaction tidak ditemukan di jaringan {$network->nama_network}.");
        }

        $receipt = $this->jsonRpcCall($rpcUrl, 'eth_getTransactionReceipt', [$hash]);

        $status = 'pending';
        if (is_array($receipt) && isset($receipt['status'])) {
            $status = strtolower((string) $receipt['status']) === '0x1' ? 'ok' : 'error';
        }

        $blockNumber = isset($tx['blockNumber']) && is_string($tx['blockNumber'])
            ? self::hexToDecString($tx['blockNumber'])
            : null;

        $timestamp = null;
        if (!empty($tx['blockNumber']) && is_string($tx['blockNumber'])) {
            try {
                $block = $this->jsonRpcCall($rpcUrl, 'eth_getBlockByNumber', [$tx['blockNumber'], false]);
                if (is_array($block) && isset($block['timestamp']) && is_string($block['timestamp'])) {
                    $unix = (int) self::hexToDecString($block['timestamp']);
                    if ($unix > 0) {
                        $timestamp = Carbon::createFromTimestampUTC($unix)->toIso8601String();
                    }
                }
            } catch (\Throwable) {
                // Timestamp is optional if block lookup fails
            }
        }

        return [
            'hash' => $tx['hash'],
            'status' => $status,
            'block_number' => $blockNumber,
            'timestamp' => $timestamp,
            'from' => $tx['from'] ?? null,
            'to' => $tx['to'] ?? null,
            'value' => isset($tx['value']) ? self::hexToDecString((string) $tx['value']) : '0',
            'source' => "{$network->nama_network} RPC",
        ];
    }

    public function getAddressTransactionsPaginated(
        Network $network,
        string $address,
        int $limit = 15,
        ?string $pageKey = null,
        int $page = 1
    ): array {
        throw new \RuntimeException(
            "Node JSON-RPC standar untuk {$network->nama_network} tidak menyediakan daftar riwayat transaksi per alamat."
        );
    }

    public function getLatestBlockAndGas(Network $network): array
    {
        $rpcUrl = rtrim(trim((string) $network->rpc_url), '/');
        $block = $this->jsonRpcCall($rpcUrl, 'eth_getBlockByNumber', ['latest', false]);

        if (!is_array($block) || empty($block['number'])) {
            throw new \RuntimeException("Gagal membaca block terbaru dari {$network->nama_network}.");
        }

        $blockNumber = (int) self::hexToDecString((string) $block['number']);
        $timestamp = isset($block['timestamp']) && is_string($block['timestamp'])
            ? Carbon::createFromTimestampUTC((int) self::hexToDecString($block['timestamp']))->toIso8601String()
            : null;
        $txCount = is_array($block['transactions'] ?? null) ? count($block['transactions']) : 0;

        $gasPriceGwei = null;
        try {
            $gasHex = $this->jsonRpcCall($rpcUrl, 'eth_gasPrice', []);
            if (is_string($gasHex) && $gasHex !== '') {
                $gasWei = self::hexToDecString($gasHex);
                $gasPriceGwei = self::formatUnits($gasWei, 9, 2) . ' Gwei';
            }
        } catch (\Throwable) {
            // Gas price is optional
        }

        return [
            'status' => 'live',
            'block_number' => $blockNumber,
            'timestamp' => $timestamp,
            'tx_count' => $txCount,
            'gas_price_gwei' => $gasPriceGwei,
            'source' => "{$network->nama_network} RPC",
        ];
    }

    public function getBlockByNumber(Network $network, string $blockNumber): array
    {
        $rpcUrl = rtrim(trim((string) $network->rpc_url), '/');
        $hexBlock = '0x' . dechex((int) $blockNumber);
        $block = $this->jsonRpcCall($rpcUrl, 'eth_getBlockByNumber', [$hexBlock, false]);

        if (!is_array($block) || empty($block['number'])) {
            throw new \RuntimeException("Block #{$blockNumber} tidak ditemukan di {$network->nama_network}.");
        }

        return [
            'block_number' => (int) self::hexToDecString((string) $block['number']),
            'hash' => $block['hash'] ?? null,
            'timestamp' => isset($block['timestamp']) && is_string($block['timestamp'])
                ? Carbon::createFromTimestampUTC((int) self::hexToDecString($block['timestamp']))->toIso8601String()
                : null,
            'tx_count' => is_array($block['transactions'] ?? null) ? count($block['transactions']) : 0,
            'gas_used' => isset($block['gasUsed']) && is_string($block['gasUsed'])
                ? self::hexToDecString($block['gasUsed'])
                : null,
            'source' => "{$network->nama_network} RPC",
        ];
    }

    public function getLatestTransactions(Network $network, int $limit = 5): array
    {
        $rpcUrl = rtrim(trim((string) $network->rpc_url), '/');

        // Step 1: Fetch lightweight block header + tx hashes (hydrate=false) to avoid large block payload timeouts (e.g. BSC)
        $block = $this->jsonRpcCallWithRetry($rpcUrl, 'eth_getBlockByNumber', ['latest', false]);

        if (!is_array($block) || empty($block['number'])) {
            throw new \RuntimeException("Gagal mengambil block terbaru dari {$network->nama_network}.");
        }

        $blockNumber = (int) self::hexToDecString((string) $block['number']);
        $unix = isset($block['timestamp']) && is_string($block['timestamp'])
            ? (int) self::hexToDecString($block['timestamp'])
            : 0;
        $timestamp = $unix > 0 ? Carbon::createFromTimestampUTC($unix)->toIso8601String() : null;
        $decimals = (int) ($network->decimals ?? 18);

        $rawTxs = is_array($block['transactions'] ?? null) ? $block['transactions'] : [];
        if (empty($rawTxs)) {
            return [];
        }

        $selected = array_slice($rawTxs, 0, $limit);
        $txObjects = [];
        $hashesToFetch = [];

        foreach ($selected as $entry) {
            if (is_array($entry) && !empty($entry['hash'])) {
                $txObjects[] = $entry;
            } elseif (is_string($entry) && $entry !== '') {
                $hashesToFetch[] = $entry;
            }
        }

        // Step 2: Fetch full details only for the selected hashes in parallel
        if (!empty($hashesToFetch)) {
            $responses = Http::pool(function (Pool $pool) use ($rpcUrl, $hashesToFetch) {
                $reqs = [];
                foreach ($hashesToFetch as $idx => $hash) {
                    $reqs[] = $pool->as((string) $idx)
                        ->timeout(8)
                        ->retry(1, 200)
                        ->acceptJson()
                        ->post($rpcUrl, [
                            'jsonrpc' => '2.0',
                            'id' => $idx + 1,
                            'method' => 'eth_getTransactionByHash',
                            'params' => [$hash],
                        ]);
                }
                return $reqs;
            });

            foreach ($responses as $res) {
                if ($res instanceof \Illuminate\Http\Client\Response && $res->successful()) {
                    $txResult = $res->json('result');
                    if (is_array($txResult) && !empty($txResult['hash'])) {
                        $txObjects[] = $txResult;
                    }
                }
            }
        }

        $items = [];
        foreach ($txObjects as $tx) {
            $wei = isset($tx['value']) && is_string($tx['value'])
                ? self::hexToDecString($tx['value'])
                : '0';

            $input = (string) ($tx['input'] ?? '0x');
            $isContractInteraction = empty($tx['to']) || ($input !== '' && strtolower($input) !== '0x');

            $items[] = [
                'network_id' => $network->id,
                'network_name' => $network->nama_network,
                'symbol' => $network->simbol,
                'hash' => $tx['hash'],
                'from' => $tx['from'] ?? '-',
                'to' => !empty($tx['to']) ? $tx['to'] : 'Contract Creation',
                'value' => self::formatUnits($wei, $decimals, 6),
                'tx_type' => $isContractInteraction ? 'Contract Interaction' : 'Native Transfer',
                'block_number' => $blockNumber,
                'status' => 'ok',
                'timestamp' => $timestamp,
                'timestamp_unix' => $unix,
                'source' => "{$network->nama_network} RPC",
            ];
        }

        return $items;
    }

    protected function jsonRpcCallWithRetry(string $rpcUrl, string $method, array $params = []): mixed
    {
        try {
            $response = Http::timeout(8)->retry(1, 250)->acceptJson()->post($rpcUrl, [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => $method,
                'params' => $params,
            ]);
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke RPC/API blockchain timeout atau tidak dapat dijangkau.');
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Batas rate limit RPC/API tercapai (HTTP 429).');
        }

        if (!$response->successful()) {
            throw new \RuntimeException("Provider RPC/API gagal merespons (HTTP {$response->status()}).");
        }

        $json = $response->json();
        if (isset($json['error']['message'])) {
            throw new \RuntimeException('RPC Error: ' . $json['error']['message']);
        }

        return $json['result'] ?? null;
    }
}
