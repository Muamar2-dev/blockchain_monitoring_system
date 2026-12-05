<?php

namespace App\Services\Blockchain\Providers;

use App\Models\Network;
use App\Services\Blockchain\BlockchainProviderInterface;
use App\Services\Blockchain\Concerns\EvmFormatting;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class NodeRealProvider implements BlockchainProviderInterface
{
    use EvmFormatting;

    public function getName(): string
    {
        return 'NodeReal MegaNode API';
    }

    public function supports(Network $network): bool
    {
        return (int) $network->chain_id === 56
            || strtoupper((string) $network->simbol) === 'BNB';
    }

    public function isConfigured(): bool
    {
        return trim((string) config('services.bsc.explorer_api_key', '')) !== '';
    }

    public function getAddressInfo(Network $network, string $address): array
    {
        return (new EvmRpcProvider())->getAddressInfo($network, $address);
    }

    public function getTransaction(Network $network, string $hash): array
    {
        return (new EvmRpcProvider())->getTransaction($network, $hash);
    }

    public function getAddressTransactionsPaginated(
        Network $network,
        string $address,
        int $limit = 15,
        ?string $pageKey = null,
        int $page = 1
    ): array {
        $apiKey = trim((string) config('services.bsc.explorer_api_key', ''));
        if ($apiKey === '') {
            throw new \RuntimeException(
                'Sinkronisasi riwayat transaksi aktual BNB Smart Chain membutuhkan NODEREAL_API_KEY (NodeReal MegaNode Free Plan) pada file .env.'
            );
        }

        $baseUrl = rtrim(trim((string) config('services.bsc.explorer_api_url', 'https://bsc-mainnet.nodereal.io/v1')), '/');
        if ($baseUrl === '') {
            $baseUrl = 'https://bsc-mainnet.nodereal.io/v1';
        }

        $endpoint = str_ends_with($baseUrl, $apiKey) ? $baseUrl : "{$baseUrl}/{$apiKey}";
        $maxCountHex = '0x' . dechex(max(1, min(100, $limit)));

        $params = [
            'category' => ['external', '20', '721', '1155'],
            'address' => $address,
            'order' => 'desc',
            'maxCount' => $maxCountHex,
        ];

        if ($pageKey !== null && trim($pageKey) !== '') {
            $params['pageKey'] = trim($pageKey);
        }

        try {
            $response = Http::timeout(20)
                ->acceptJson()
                ->post($endpoint, [
                    'jsonrpc' => '2.0',
                    'id' => 1,
                    'method' => 'nr_getTransactionByAddress',
                    'params' => [$params],
                ]);
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke NodeReal MegaNode API timeout atau tidak dapat dijangkau. Silakan coba lagi.');
        }

        if ($response->status() === 401) {
            throw new \RuntimeException('API key NodeReal MegaNode tidak valid (HTTP 401 Unauthorized).');
        }

        if ($response->status() === 403) {
            throw new \RuntimeException('Akses NodeReal MegaNode ditolak (HTTP 403 Forbidden).');
        }

        if ($response->status() === 404) {
            throw new \RuntimeException('Endpoint NodeReal MegaNode tidak ditemukan (HTTP 404 Not Found).');
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Batas rate limit NodeReal MegaNode API tercapai (HTTP 429). Silakan tunggu beberapa saat.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException("NodeReal MegaNode API gagal merespons (HTTP {$response->status()}).");
        }

        $json = $response->json() ?? [];
        if (isset($json['error'])) {
            $errMsg = (string) ($json['error']['message'] ?? 'Unknown RPC error');
            $safeMsg = str_replace($apiKey, '[REDACTED]', $errMsg);
            if (str_contains(strtolower($safeMsg), 'cu') || str_contains(strtolower($safeMsg), 'limit')) {
                throw new \RuntimeException('Kuota atau rate limit NodeReal MegaNode API tercapai.');
            }
            throw new \RuntimeException("NodeReal MegaNode API Error: {$safeMsg}");
        }

        $result = $json['result'] ?? [];
        $transfers = $result['transfers'] ?? [];
        if (!is_array($transfers)) {
            return ['items' => [], 'next_cursor' => null, 'source' => $this->getName()];
        }

        $items = array_map(function (array $tx): array {
            $category = (string) ($tx['category'] ?? 'external');
            $asset = (string) ($tx['asset'] ?? ($category === 'external' ? 'BNB' : 'TOKEN'));

            $rawValueHex = (string) ($tx['value'] ?? '0x0');
            $rawValueDec = self::hexToDecString($rawValueHex);
            $decimals = isset($tx['decimal']) && is_numeric($tx['decimal']) ? (int) $tx['decimal'] : 18;
            $decimals = max(0, min(18, $decimals));

            $normalizedWei = in_array($category, ['721', '1155'], true)
                ? '0'
                : self::scaleTo18Decimals($rawValueDec, $decimals);

            $status = match ($tx['receiptsStatus'] ?? null) {
                1, '1' => 'ok',
                0, '0' => 'error',
                default => 'pending',
            };

            $blockNumber = isset($tx['blockNum']) && is_string($tx['blockNum'])
                ? (int) self::hexToDecString($tx['blockNum'])
                : null;

            $timestamp = isset($tx['blockTimeStamp']) && is_numeric($tx['blockTimeStamp'])
                ? Carbon::createFromTimestampUTC((int) $tx['blockTimeStamp'])->toIso8601String()
                : null;

            $feeWei = null;
            if (isset($tx['gasUsed'], $tx['gasPrice'])) {
                $gasUsed = is_string($tx['gasUsed']) && str_starts_with(strtolower($tx['gasUsed']), '0x')
                    ? self::hexToDecString($tx['gasUsed'])
                    : preg_replace('/\D/', '', (string) $tx['gasUsed']);
                $gasPrice = is_string($tx['gasPrice']) && str_starts_with(strtolower($tx['gasPrice']), '0x')
                    ? self::hexToDecString($tx['gasPrice'])
                    : preg_replace('/\D/', '', (string) $tx['gasPrice']);

                if ($gasUsed !== '' && $gasPrice !== '') {
                    $feeWei = self::multiplyDecimalStrings($gasUsed, $gasPrice);
                }
            }

            return [
                'hash' => $tx['hash'] ?? null,
                'status' => $status,
                'block_number' => $blockNumber,
                'timestamp' => $timestamp,
                'from' => ['hash' => $tx['from'] ?? '-'],
                'to' => ['hash' => !empty($tx['to']) ? $tx['to'] : 'Contract Creation'],
                'value' => $normalizedWei,
                'fee' => ['value' => $feeWei],
                'category' => $category,
                'asset' => $asset,
            ];
        }, $transfers);

        $nextPageKey = isset($result['pageKey']) && is_string($result['pageKey']) && trim($result['pageKey']) !== ''
            ? trim($result['pageKey'])
            : null;

        return [
            'items' => $items,
            'next_cursor' => $nextPageKey,
            'source' => $this->getName(),
        ];
    }
}
