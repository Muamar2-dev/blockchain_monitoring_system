<?php

namespace App\Services;

use App\Models\Network;
use App\Services\Blockchain\BlockchainProviderManager;
use App\Services\Blockchain\Concerns\EvmFormatting;
use App\Services\Blockchain\Providers\AnkrProvider;
use App\Services\Blockchain\Providers\BlockscoutProvider;
use App\Services\Blockchain\Providers\EvmRpcProvider;
use App\Services\Blockchain\Providers\NodeRealProvider;
use Illuminate\Support\Facades\Cache;

class BlockscoutService
{
    use EvmFormatting;

    public const DEFAULT_BSC_RPC_URL = 'https://bsc-dataseed.bnbchain.org';
    public const DEFAULT_NODEREAL_API_URL = 'https://bsc-mainnet.nodereal.io/v1';

    private readonly BlockchainProviderManager $manager;

    public function __construct(?BlockchainProviderManager $manager = null)
    {
        $this->manager = $manager ?? new BlockchainProviderManager(
            new AnkrProvider(),
            new NodeRealProvider(),
            new BlockscoutProvider(),
            new EvmRpcProvider(),
        );
    }

    public function isBlockscoutUrl(?string $url = null): bool
    {
        return str_contains(strtolower(trim((string) $url)), 'blockscout');
    }

    public function hasBscIndexerConfigured(): bool
    {
        return trim((string) config('services.bsc.explorer_api_key', '')) !== ''
            || trim((string) config('services.ankr.api_key', '')) !== '';
    }

    public function canFetchHistoryForNetwork(object $network): bool
    {
        $model = $this->toNetworkModel($network);

        return $this->manager->canFetchHistory($model);
    }

    public function resolveIndexerProviderName(object $network): string
    {
        $model = $this->toNetworkModel($network);

        return $this->manager->resolveIndexerProvider($model)->getName();
    }

    public function validateAddress(string $address, object $network): bool
    {
        $model = $this->toNetworkModel($network);

        return $this->manager->resolveRpcProvider($model)->validateAddress($address, $model);
    }

    public function validateTransactionId(string $txId, object $network): bool
    {
        $model = $this->toNetworkModel($network);

        return $this->manager->resolveRpcProvider($model)->validateTransactionId($txId, $model);
    }

    public function formatNativeAmount(string $rawAmount, object $network, int $scale = 6): string
    {
        $model = $this->toNetworkModel($network);

        return $this->manager->resolveRpcProvider($model)->formatValue($rawAmount, $model, $scale);
    }

    public function resolveBaseUrl(?string $rpcUrl = null): string
    {
        $url = trim((string) $rpcUrl);

        if ($url === '') {
            $configured = trim((string) config('services.bsc.rpc_url', self::DEFAULT_BSC_RPC_URL));
            return rtrim($configured !== '' ? $configured : self::DEFAULT_BSC_RPC_URL, '/');
        }

        return rtrim($url, '/');
    }

    public function getAddressInfo(string $address, object|string|null $networkOrUrl = null): array
    {
        $network = $this->normalizeNetwork($networkOrUrl);

        return $this->manager->resolveRpcProvider($network)->getAddressInfo($network, $address);
    }

    public function getTransaction(string $hash, object|string|null $networkOrUrl = null): array
    {
        $network = $this->normalizeNetwork($networkOrUrl);

        return $this->manager->resolveRpcProvider($network)->getTransaction($network, $hash);
    }

    public function getBlockByNumber(string $blockNumber, object $network): array
    {
        $model = $this->toNetworkModel($network);
        $provider = $this->manager->resolveRpcProvider($model);

        if (method_exists($provider, 'getBlockByNumber')) {
            return $provider->getBlockByNumber($model, $blockNumber);
        }

        throw new \RuntimeException("Pencarian berdasarkan nomor block belum didukung untuk {$model->nama_network}.");
    }

    /**
     * Fetch cached live snapshot (latest block, timestamp, tx_count, gas price) for a network.
     * Gracefully returns 'unavailable' on failure without breaking other networks.
     */
    public function getNetworkSnapshot(Network $network, int $ttlSeconds = 30): array
    {
        if (!$network->status) {
            return [
                'status' => 'offline',
                'block_number' => null,
                'timestamp' => null,
                'tx_count' => null,
                'gas_price_gwei' => null,
                'provider_name' => $this->resolveIndexerProviderName($network),
            ];
        }

        $cacheKey = "network_snapshot_{$network->id}_" . md5((string) $network->rpc_url);

        return Cache::remember($cacheKey, $ttlSeconds, function () use ($network): array {
            $providerName = $this->resolveIndexerProviderName($network);

            try {
                $rpcProvider = $this->manager->resolveRpcProvider($network);
                if (method_exists($rpcProvider, 'getLatestBlockAndGas')) {
                    $snapshot = $rpcProvider->getLatestBlockAndGas($network);
                    $snapshot['provider_name'] = $providerName;
                    return $snapshot;
                }
            } catch (\Throwable) {
                // Fall through to unavailable
            }

            return [
                'status' => 'unavailable',
                'block_number' => null,
                'timestamp' => null,
                'tx_count' => null,
                'gas_price_gwei' => null,
                'provider_name' => $providerName,
            ];
        });
    }

    /**
     * Fetch cached live transactions from the latest block of a network.
     */
    public function getLatestNetworkTransactions(Network $network, int $limit = 5, int $ttlSeconds = 25): array
    {
        $providerName = $this->resolveIndexerProviderName($network);

        if (!$network->status) {
            return [
                'status' => 'offline',
                'transactions' => [],
                'provider_name' => $providerName,
                'error' => null,
            ];
        }

        $cacheKey = "network_latest_txs_{$network->id}_{$limit}_" . md5((string) $network->rpc_url);

        return Cache::remember($cacheKey, $ttlSeconds, function () use ($network, $limit, $providerName): array {
            try {
                $rpcProvider = $this->manager->resolveRpcProvider($network);
                if (method_exists($rpcProvider, 'getLatestTransactions')) {
                    $txs = $rpcProvider->getLatestTransactions($network, $limit);

                    return [
                        'status' => 'live',
                        'transactions' => $txs,
                        'provider_name' => $providerName,
                        'error' => null,
                    ];
                }
            } catch (\Throwable $e) {
                return [
                    'status' => 'unavailable',
                    'transactions' => [],
                    'provider_name' => $providerName,
                    'error' => $e->getMessage(),
                ];
            }

            return [
                'status' => 'unavailable',
                'transactions' => [],
                'provider_name' => $providerName,
                'error' => 'Provider belum mendukung pembacaan transaksi block terbaru.',
            ];
        });
    }

    public function getAddressTransactions(string $address, object|string|null $networkOrUrl = null, int $limit = 15): array
    {
        $network = $this->normalizeNetwork($networkOrUrl);
        $provider = $this->manager->resolveIndexerProvider($network);

        $collected = [];
        $pageKey = null;
        $maxPages = 5;

        for ($page = 1; $page <= $maxPages && count($collected) < $limit; $page++) {
            $batchLimit = min(25, $limit - count($collected));
            $pageData = $provider->getAddressTransactionsPaginated($network, $address, $batchLimit, $pageKey, $page);
            $items = $pageData['items'] ?? [];

            if (empty($items)) {
                break;
            }

            foreach ($items as $item) {
                $collected[] = $item;
                if (count($collected) >= $limit) {
                    break;
                }
            }

            $pageKey = $pageData['next_cursor'] ?? null;
            if (!$pageKey) {
                break;
            }
        }

        return array_slice($collected, 0, $limit);
    }

    public function getAddressTransactionsPaginated(
        string $address,
        object|string|null $networkOrUrl = null,
        int $limit = 15,
        ?string $pageKey = null,
        int $page = 1
    ): array {
        $network = $this->normalizeNetwork($networkOrUrl);

        return $this->manager->resolveIndexerProvider($network)
            ->getAddressTransactionsPaginated($network, $address, $limit, $pageKey, $page);
    }

    private function normalizeNetwork(object|string|null $networkOrUrl): Network
    {
        if ($networkOrUrl instanceof Network) {
            return $networkOrUrl;
        }

        if (is_object($networkOrUrl)) {
            return $this->toNetworkModel($networkOrUrl);
        }

        $url = $this->resolveBaseUrl($networkOrUrl);
        $isBlockscout = $this->isBlockscoutUrl($url);

        return new Network([
            'nama_network' => $isBlockscout ? 'Ethereum Mainnet' : 'BNB Smart Chain',
            'simbol' => $isBlockscout ? 'ETH' : 'BNB',
            'chain_family' => 'evm',
            'chain_id' => $isBlockscout ? 1 : 56,
            'decimals' => 18,
            'rpc_url' => $url,
            'indexer_url' => $isBlockscout ? $url : null,
            'provider' => $isBlockscout ? 'blockscout' : null,
            'status' => true,
        ]);
    }

    private function toNetworkModel(object $obj): Network
    {
        if ($obj instanceof Network) {
            return $obj;
        }

        return new Network([
            'nama_network' => $obj->nama_network ?? 'BNB Smart Chain',
            'simbol' => $obj->simbol ?? 'BNB',
            'chain_family' => $obj->chain_family ?? 'evm',
            'chain_id' => $obj->chain_id ?? 56,
            'decimals' => $obj->decimals ?? 18,
            'rpc_url' => $obj->rpc_url ?? self::DEFAULT_BSC_RPC_URL,
            'explorer_url' => $obj->explorer_url ?? null,
            'indexer_url' => $obj->indexer_url ?? null,
            'provider' => $obj->provider ?? null,
            'status' => true,
        ]);
    }
}
