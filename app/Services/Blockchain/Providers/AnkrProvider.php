<?php

namespace App\Services\Blockchain\Providers;

use App\Models\Network;
use App\Services\Blockchain\BlockchainProviderInterface;
use App\Services\Blockchain\Concerns\EvmFormatting;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class AnkrProvider implements BlockchainProviderInterface
{
    use EvmFormatting;

    /**
     * Official Ankr Advanced API blockchain aliases verified for ankr_getTransactionsByAddress.
     */
    public const CHAIN_ALIASES = [
        1 => 'eth',
        56 => 'bsc',
        137 => 'polygon',
        42161 => 'arbitrum',
        8453 => 'base',
        43114 => 'avalanche',
        10 => 'optimism',
    ];

    public function getName(): string
    {
        return 'Ankr Advanced API';
    }

    public function supports(Network $network): bool
    {
        return $this->resolveBlockchainAlias($network) !== null;
    }

    public function isConfigured(): bool
    {
        return trim((string) config('services.ankr.api_key', '')) !== '';
    }

    public function resolveBlockchainAlias(Network $network): ?string
    {
        if ($network->chain_id && isset(self::CHAIN_ALIASES[(int) $network->chain_id])) {
            return self::CHAIN_ALIASES[(int) $network->chain_id];
        }

        return match (strtoupper(trim((string) $network->simbol))) {
            'ETH' => str_contains(strtolower((string) $network->nama_network), 'sepolia') ? null : 'eth',
            'BNB' => 'bsc',
            'MATIC', 'POL' => 'polygon',
            'ARB' => 'arbitrum',
            'BASE' => 'base',
            'AVAX' => 'avalanche',
            'OP' => 'optimism',
            default => null,
        };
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
        $alias = $this->resolveBlockchainAlias($network);
        if ($alias === null) {
            throw new \RuntimeException("Jaringan {$network->nama_network} belum didukung oleh Ankr Advanced API.");
        }

        $apiKey = trim((string) config('services.ankr.api_key', ''));
        if ($apiKey === '') {
            throw new \RuntimeException(
                "Sinkronisasi riwayat transaksi aktual untuk {$network->nama_network} membutuhkan ANKR_API_KEY pada file .env."
            );
        }

        $baseUrl = rtrim(trim((string) config('services.ankr.multichain_url', 'https://rpc.ankr.com/multichain')), '/');
        if ($baseUrl === '') {
            $baseUrl = 'https://rpc.ankr.com/multichain';
        }

        $endpoint = str_ends_with($baseUrl, $apiKey) ? $baseUrl : "{$baseUrl}/{$apiKey}";

        $params = [
            'address' => $address,
            'blockchain' => [$alias],
            'pageSize' => max(1, min(100, $limit)),
            'includeLogs' => true,
        ];

        if ($pageKey !== null && trim($pageKey) !== '') {
            $params['pageToken'] = trim($pageKey);
        }

        try {
            $response = Http::timeout(20)
                ->acceptJson()
                ->post($endpoint, [
                    'jsonrpc' => '2.0',
                    'id' => 1,
                    'method' => 'ankr_getTransactionsByAddress',
                    'params' => $params,
                ]);
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke Ankr Advanced API timeout atau tidak dapat dijangkau. Silakan coba lagi.');
        }

        if ($response->status() === 401) {
            throw new \RuntimeException('API key Ankr Advanced API tidak valid atau ditolak (HTTP 401 Unauthorized).');
        }

        if ($response->status() === 403) {
            throw new \RuntimeException('Akses Ankr Advanced API ditolak (HTTP 403 Forbidden).');
        }

        if ($response->status() === 404) {
            throw new \RuntimeException('Endpoint Ankr Advanced API tidak ditemukan (HTTP 404 Not Found).');
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Batas rate limit Ankr Advanced API tercapai (HTTP 429). Silakan tunggu beberapa saat.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException("Ankr Advanced API gagal merespons (HTTP {$response->status()}).");
        }

        $json = $response->json() ?? [];
        if (isset($json['error'])) {
            $errMsg = (string) ($json['error']['message'] ?? 'Unknown RPC error');
            $safeMsg = str_replace($apiKey, '[REDACTED]', $errMsg);
            throw new \RuntimeException("Ankr Advanced API Error: {$safeMsg}");
        }

        $result = $json['result'] ?? [];
        $rows = $result['transactions'] ?? [];
        if (!is_array($rows)) {
            return ['items' => [], 'next_cursor' => null, 'source' => $this->getName()];
        }

        $items = array_map(function (array $tx) use ($network): array {
            $rawValue = (string) ($tx['value'] ?? '0x0');
            $valueWei = str_starts_with(strtolower($rawValue), '0x')
                ? self::hexToDecString($rawValue)
                : (preg_replace('/\D/', '', $rawValue) ?: '0');

            $blockRaw = $tx['blockNumber'] ?? null;
            $blockNumber = null;
            if (is_int($blockRaw)) {
                $blockNumber = $blockRaw;
            } elseif (is_string($blockRaw) && $blockRaw !== '') {
                $blockNumber = str_starts_with(strtolower($blockRaw), '0x')
                    ? (int) self::hexToDecString($blockRaw)
                    : (int) $blockRaw;
            }

            $statusRaw = $tx['status'] ?? null;
            if ($statusRaw !== null) {
                $s = strtolower((string) $statusRaw);
                $status = in_array($s, ['1', '0x1', 'ok', 'success'], true)
                    ? 'ok'
                    : (in_array($s, ['0', '0x0', 'error', 'failed'], true) ? 'error' : 'pending');
            } else {
                $status = $blockNumber !== null ? 'ok' : 'pending';
            }

            $timestampRaw = $tx['timestamp'] ?? null;
            $timestamp = null;
            if (is_int($timestampRaw)) {
                $timestamp = Carbon::createFromTimestampUTC($timestampRaw)->toIso8601String();
            } elseif (is_string($timestampRaw) && $timestampRaw !== '') {
                $unix = str_starts_with(strtolower($timestampRaw), '0x')
                    ? (int) self::hexToDecString($timestampRaw)
                    : (int) $timestampRaw;
                if ($unix > 0) {
                    $timestamp = Carbon::createFromTimestampUTC($unix)->toIso8601String();
                }
            }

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

            $hasLogs = !empty($tx['logs']) && is_array($tx['logs']);

            return [
                'hash' => $tx['hash'] ?? null,
                'status' => $status,
                'block_number' => $blockNumber,
                'timestamp' => $timestamp,
                'from' => ['hash' => $tx['from'] ?? '-'],
                'to' => ['hash' => !empty($tx['to']) ? $tx['to'] : 'Contract Creation'],
                'value' => $valueWei,
                'fee' => ['value' => $feeWei],
                'category' => $hasLogs ? 'contract/logs' : 'external',
                'asset' => $network->simbol ?? 'ETH',
            ];
        }, $rows);

        $nextToken = isset($result['nextPageToken']) && is_string($result['nextPageToken']) && trim($result['nextPageToken']) !== ''
            ? trim($result['nextPageToken'])
            : null;

        return [
            'items' => $items,
            'next_cursor' => $nextToken,
            'source' => $this->getName(),
        ];
    }
}
