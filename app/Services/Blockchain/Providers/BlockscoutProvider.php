<?php

namespace App\Services\Blockchain\Providers;

use App\Models\Network;
use App\Services\Blockchain\BlockchainProviderInterface;
use App\Services\Blockchain\Concerns\EvmFormatting;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class BlockscoutProvider implements BlockchainProviderInterface
{
    use EvmFormatting;
    public function getName(): string
    {
        return 'Blockscout API';
    }

    public function supports(Network $network): bool
    {
        $rpc = strtolower(trim((string) $network->rpc_url));
        $indexer = strtolower(trim((string) $network->indexer_url));

        return str_contains($rpc, 'blockscout') || str_contains($indexer, 'blockscout');
    }

    public function isConfigured(): bool
    {
        return true;
    }

    protected function resolveEndpoint(Network $network): string
    {
        $indexer = trim((string) $network->indexer_url);
        if ($indexer !== '' && str_contains(strtolower($indexer), 'blockscout')) {
            return rtrim($indexer, '/');
        }

        return rtrim(trim((string) $network->rpc_url), '/');
    }

    public function getAddressInfo(Network $network, string $address): array
    {
        $endpoint = $this->resolveEndpoint($network);

        try {
            $response = Http::timeout(15)->acceptJson()->get("{$endpoint}/addresses/{$address}");
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke Blockscout API timeout.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException('Address tidak ditemukan atau Blockscout API tidak tersedia.');
        }

        $addressData = $response->json() ?? [];
        if (array_key_exists('coin_balance', $addressData) && $addressData['coin_balance'] === null) {
            $addressData['coin_balance'] = '0';
        }

        $counterResponse = Http::timeout(15)->acceptJson()->get("{$endpoint}/addresses/{$address}/counters");

        return [
            'address' => $addressData,
            'counters' => $counterResponse->successful() ? ($counterResponse->json() ?? []) : [],
            'source' => 'Blockscout API',
        ];
    }

    public function getTransaction(Network $network, string $hash): array
    {
        $endpoint = $this->resolveEndpoint($network);

        try {
            $response = Http::timeout(15)->acceptJson()->get("{$endpoint}/transactions/{$hash}");
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke Blockscout API timeout.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException('Transaction tidak ditemukan atau Blockscout API tidak tersedia.');
        }

        $data = $response->json() ?? [];
        $data['source'] = 'Blockscout API';

        return $data;
    }

    public function getAddressTransactionsPaginated(
        Network $network,
        string $address,
        int $limit = 15,
        ?string $pageKey = null,
        int $page = 1
    ): array {
        $endpoint = $this->resolveEndpoint($network);

        try {
            $response = Http::timeout(20)->acceptJson()->get("{$endpoint}/addresses/{$address}/transactions");
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke Blockscout API timeout.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException('Gagal mengambil transaksi dari Blockscout API.');
        }

        $items = $response->json('items');

        return [
            'items' => is_array($items) ? array_slice($items, 0, $limit) : [],
            'next_cursor' => null,
            'source' => 'Blockscout API',
        ];
    }

    public function getLatestBlockAndGas(Network $network): array
    {
        $endpoint = $this->resolveEndpoint($network);

        try {
            $response = Http::timeout(6)->acceptJson()->get("{$endpoint}/blocks", ['type' => 'block']);
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke Blockscout API timeout.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException('Gagal mengambil block terbaru dari Blockscout API.');
        }

        $latest = $response->json('items.0');
        if (!is_array($latest) || !isset($latest['height'])) {
            throw new \RuntimeException('Data block Blockscout tidak tersedia.');
        }

        $gasPriceGwei = null;
        try {
            $stats = Http::timeout(4)->acceptJson()->get("{$endpoint}/stats");
            if ($stats->successful()) {
                $avg = $stats->json('gas_prices.average');
                if ($avg !== null && is_numeric($avg)) {
                    $gasPriceGwei = number_format((float) $avg, 2, '.', '') . ' Gwei';
                }
            }
        } catch (\Throwable) {
            // Gas price is optional
        }

        return [
            'status' => 'live',
            'block_number' => (int) $latest['height'],
            'timestamp' => $latest['timestamp'] ?? null,
            'tx_count' => isset($latest['tx_count']) ? (int) $latest['tx_count'] : 0,
            'gas_price_gwei' => $gasPriceGwei,
            'source' => 'Blockscout API',
        ];
    }

    public function getBlockByNumber(Network $network, string $blockNumber): array
    {
        $endpoint = $this->resolveEndpoint($network);

        try {
            $response = Http::timeout(10)->acceptJson()->get("{$endpoint}/blocks/{$blockNumber}");
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke Blockscout API timeout.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException("Block #{$blockNumber} tidak ditemukan di Blockscout API.");
        }

        $block = $response->json() ?? [];

        return [
            'block_number' => $block['height'] ?? (int) $blockNumber,
            'hash' => $block['hash'] ?? null,
            'timestamp' => $block['timestamp'] ?? null,
            'tx_count' => isset($block['tx_count']) ? (int) $block['tx_count'] : 0,
            'gas_used' => $block['gas_used'] ?? null,
            'source' => 'Blockscout API',
        ];
    }

    public function getLatestTransactions(Network $network, int $limit = 5): array
    {
        $endpoint = $this->resolveEndpoint($network);

        try {
            $response = Http::timeout(8)->acceptJson()->get("{$endpoint}/transactions", ['filter' => 'validated']);
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke Blockscout API timeout.');
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Batas rate limit Blockscout API tercapai (HTTP 429).');
        }

        if (!$response->successful()) {
            throw new \RuntimeException('Gagal mengambil transaksi terbaru dari Blockscout API.');
        }

        $rawItems = $response->json('items');
        if (!is_array($rawItems)) {
            return [];
        }

        $decimals = (int) ($network->decimals ?? 18);
        $items = [];

        foreach (array_slice($rawItems, 0, $limit) as $tx) {
            if (!is_array($tx) || empty($tx['hash'])) {
                continue;
            }

            $ts = $tx['timestamp'] ?? null;
            $unix = is_string($ts) && $ts !== '' ? Carbon::parse($ts)->timestamp : 0;

            $rawInput = (string) ($tx['raw_input'] ?? '0x');
            $types = is_array($tx['transaction_types'] ?? null) ? $tx['transaction_types'] : [];
            $isContract = empty($tx['to'])
                || !empty($tx['method'])
                || in_array('contract_call', $types, true)
                || in_array('contract_creation', $types, true)
                || ($rawInput !== '' && strtolower($rawInput) !== '0x');

            $items[] = [
                'network_id' => $network->id,
                'network_name' => $network->nama_network,
                'symbol' => $network->simbol,
                'hash' => $tx['hash'],
                'from' => $tx['from']['hash'] ?? ($tx['from'] ?? '-'),
                'to' => $tx['to']['hash'] ?? 'Contract Creation',
                'value' => self::formatUnits((string) ($tx['value'] ?? '0'), $decimals, 6),
                'tx_type' => $isContract ? 'Contract Interaction' : 'Native Transfer',
                'block_number' => $tx['block_number'] ?? $tx['block'] ?? null,
                'status' => strtolower((string) ($tx['status'] ?? 'ok')),
                'timestamp' => $ts,
                'timestamp_unix' => $unix,
                'source' => 'Blockscout API',
            ];
        }

        return $items;
    }
}
