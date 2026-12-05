<?php

namespace App\Services\Blockchain\Providers;

use App\Models\Network;
use App\Services\Blockchain\BlockchainProviderInterface;
use App\Services\Blockchain\ChainFamilyValidator;
use App\Services\Blockchain\Concerns\EvmFormatting;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class StellarProvider implements BlockchainProviderInterface
{
    use EvmFormatting;

    public const DEFAULT_HORIZON_URL = 'https://horizon.stellar.org';

    public function getName(): string
    {
        return 'Stellar Horizon API';
    }

    public function supports(Network $network): bool
    {
        return strtolower(trim((string) $network->chain_family)) === 'stellar'
            || strtolower(trim((string) $network->provider)) === 'stellar';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function validateAddress(string $address, Network $network): bool
    {
        return ChainFamilyValidator::isValidAddress($address, 'stellar');
    }

    public function validateTransactionId(string $txId, Network $network): bool
    {
        return ChainFamilyValidator::isValidTransactionId($txId, 'stellar');
    }

    public function formatValue(string $rawAmount, Network $network, int $scale = 7): string
    {
        $decimals = (int) ($network->decimals ?? 7);

        return self::formatUnits($rawAmount, $decimals, $scale);
    }

    protected function resolveHorizonUrl(Network $network): string
    {
        $indexer = trim((string) $network->indexer_url);
        if ($indexer !== '') {
            return rtrim($indexer, '/');
        }

        $rpc = trim((string) $network->rpc_url);
        if ($rpc !== '') {
            return rtrim($rpc, '/');
        }

        return self::DEFAULT_HORIZON_URL;
    }

    public function getAddressInfo(Network $network, string $address): array
    {
        $baseUrl = $this->resolveHorizonUrl($network);

        try {
            $response = Http::timeout(15)->acceptJson()->get("{$baseUrl}/accounts/{$address}");
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke Stellar Horizon API timeout atau tidak dapat dijangkau.');
        }

        if ($response->status() === 404) {
            throw new \RuntimeException('Alamat Stellar tidak ditemukan di Horizon (akun belum aktif atau belum didanai).');
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Batas rate limit Stellar Horizon API tercapai (HTTP 429). Silakan tunggu beberapa saat.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException("Stellar Horizon API gagal merespons (HTTP {$response->status()}).");
        }

        $json = $response->json() ?? [];
        $balances = $json['balances'] ?? [];
        $nativeBalance = '0';

        if (is_array($balances)) {
            foreach ($balances as $entry) {
                if (($entry['asset_type'] ?? '') === 'native' && isset($entry['balance'])) {
                    $nativeBalance = (string) $entry['balance'];
                    break;
                }
            }
        }

        $decimals = (int) ($network->decimals ?? 7);
        $stroops = self::decimalToSmallestUnits($nativeBalance, $decimals);

        return [
            'address' => [
                'hash' => $json['account_id'] ?? $address,
                'coin_balance' => $stroops,
                'native_balance_decimal' => $nativeBalance,
            ],
            'counters' => [
                'transactions_count' => (string) ($json['sequence'] ?? '0'),
                'counter_label' => 'Sequence Number',
            ],
            'source' => $this->getName(),
        ];
    }

    public function getTransaction(Network $network, string $hash): array
    {
        $baseUrl = $this->resolveHorizonUrl($network);

        try {
            $response = Http::timeout(15)->acceptJson()->get("{$baseUrl}/transactions/{$hash}");
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke Stellar Horizon API timeout atau tidak dapat dijangkau.');
        }

        if ($response->status() === 404) {
            throw new \RuntimeException('Transaksi Stellar tidak ditemukan di Horizon.');
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Batas rate limit Stellar Horizon API tercapai (HTTP 429). Silakan tunggu beberapa saat.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException("Stellar Horizon API gagal merespons (HTTP {$response->status()}).");
        }

        $tx = $response->json() ?? [];
        if (empty($tx['hash'])) {
            throw new \RuntimeException('Transaksi Stellar tidak ditemukan di Horizon.');
        }

        $successful = $tx['successful'] ?? null;
        $status = $successful === true ? 'ok' : ($successful === false ? 'error' : 'pending');

        return [
            'hash' => $tx['hash'],
            'status' => $status,
            'block_number' => $tx['ledger'] ?? null,
            'timestamp' => isset($tx['created_at']) ? Carbon::parse($tx['created_at'])->utc()->toIso8601String() : null,
            'from' => $tx['source_account'] ?? null,
            'to' => isset($tx['operation_count']) ? "Stellar Ledger ({$tx['operation_count']} op)" : 'Stellar Ledger',
            'value' => '0',
            'source' => $this->getName(),
        ];
    }

    public function getAddressTransactionsPaginated(
        Network $network,
        string $address,
        int $limit = 15,
        ?string $pageKey = null,
        int $page = 1
    ): array {
        $baseUrl = $this->resolveHorizonUrl($network);

        $query = [
            'order' => 'desc',
            'limit' => max(1, min(100, $limit)),
        ];

        if ($pageKey !== null && trim($pageKey) !== '') {
            $query['cursor'] = trim($pageKey);
        }

        try {
            $response = Http::timeout(20)->acceptJson()->get("{$baseUrl}/accounts/{$address}/transactions", $query);
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke Stellar Horizon API timeout atau tidak dapat dijangkau.');
        }

        if ($response->status() === 404) {
            throw new \RuntimeException('Alamat Stellar tidak ditemukan di Horizon.');
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Batas rate limit Stellar Horizon API tercapai (HTTP 429). Silakan tunggu beberapa saat.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException("Stellar Horizon API gagal merespons (HTTP {$response->status()}).");
        }

        $json = $response->json() ?? [];
        $records = $json['_embedded']['records'] ?? [];
        if (!is_array($records)) {
            return ['items' => [], 'next_cursor' => null, 'source' => $this->getName()];
        }

        $paymentsByTx = $this->fetchPaymentsGroupedByTransaction($baseUrl, $address, max(50, $limit * 4));
        $decimals = (int) ($network->decimals ?? 7);
        $items = [];

        foreach ($records as $tx) {
            $txHash = $tx['hash'] ?? $tx['id'] ?? null;
            if (!$txHash) {
                continue;
            }

            $successful = $tx['successful'] ?? null;
            $status = $successful === true ? 'ok' : ($successful === false ? 'error' : 'pending');
            $blockNumber = isset($tx['ledger']) ? (int) $tx['ledger'] : null;
            $timestamp = isset($tx['created_at']) ? Carbon::parse($tx['created_at'])->utc()->toIso8601String() : null;
            $feeStroops = (string) ($tx['fee_charged'] ?? '0');
            $feeDecimal = self::formatUnits($feeStroops, $decimals, $decimals);
            $opCount = $tx['operation_count'] ?? 1;

            $txPayments = $paymentsByTx[$txHash] ?? [];

            if (empty($txPayments)) {
                $items[] = [
                    'hash' => $txHash,
                    'status' => $status,
                    'block_number' => $blockNumber,
                    'timestamp' => $timestamp,
                    'from' => ['hash' => $tx['source_account'] ?? '-'],
                    'to' => ['hash' => "Stellar Ledger ({$opCount} op)"],
                    'value' => '0',
                    'formatted_value' => '0',
                    'fee' => ['value' => $feeStroops],
                    'formatted_fee' => $feeDecimal,
                    'category' => 'stellar_tx',
                    'asset' => 'XLM',
                    'is_non_native' => false,
                ];
                continue;
            }

            foreach ($txPayments as $op) {
                $opType = (string) ($op['type'] ?? 'payment');
                $from = $op['from'] ?? $op['funder'] ?? $op['account'] ?? ($tx['source_account'] ?? '-');
                $to = $op['to'] ?? ($opType === 'create_account' ? ($op['account'] ?? '-') : ($op['into'] ?? '-'));

                $assetType = $op['asset_type'] ?? ($opType === 'create_account' ? 'native' : '');
                $isNative = $assetType === 'native';
                $assetCode = $isNative ? 'XLM' : ((string) ($op['asset_code'] ?? 'TOKEN'));

                $rawDecimalAmount = (string) ($op['amount'] ?? $op['starting_balance'] ?? '0');
                $normalizedAmount = self::trimDecimalString($rawDecimalAmount);

                $items[] = [
                    'hash' => $txHash,
                    'status' => $status,
                    'block_number' => $blockNumber,
                    'timestamp' => $op['created_at'] ?? $timestamp,
                    'from' => ['hash' => $from],
                    'to' => ['hash' => $to],
                    'value' => $isNative ? self::decimalToSmallestUnits($normalizedAmount, $decimals) : '0',
                    'formatted_value' => $normalizedAmount,
                    'fee' => ['value' => $feeStroops],
                    'formatted_fee' => $feeDecimal,
                    'category' => $opType,
                    'asset' => $assetCode,
                    'is_non_native' => !$isNative,
                ];
            }
        }

        $nextCursor = null;
        $nextHref = $json['_links']['next']['href'] ?? null;
        if (is_string($nextHref) && $nextHref !== '' && count($records) > 0) {
            $queryStr = parse_url($nextHref, PHP_URL_QUERY);
            if (is_string($queryStr)) {
                parse_str($queryStr, $parsed);
                if (!empty($parsed['cursor']) && is_string($parsed['cursor']) && $parsed['cursor'] !== $pageKey) {
                    $nextCursor = $parsed['cursor'];
                }
            }
        }

        return [
            'items' => $items,
            'next_cursor' => $nextCursor,
            'source' => $this->getName(),
        ];
    }

    /**
     * Fetch payment operations for an account from Horizon /payments and group by transaction_hash.
     */
    protected function fetchPaymentsGroupedByTransaction(string $baseUrl, string $address, int $limit = 100): array
    {
        try {
            $response = Http::timeout(20)->acceptJson()->get("{$baseUrl}/accounts/{$address}/payments", [
                'order' => 'desc',
                'limit' => max(1, min(200, $limit)),
            ]);

            if (!$response->successful()) {
                return [];
            }

            $records = $response->json('_embedded.records');
            if (!is_array($records)) {
                return [];
            }

            $grouped = [];
            foreach ($records as $op) {
                $txHash = $op['transaction_hash'] ?? null;
                if (!$txHash) {
                    continue;
                }
                $grouped[$txHash][] = $op;
            }

            return $grouped;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Normalize a decimal string by trimming trailing zeros after the decimal point.
     */
    public static function trimDecimalString(string $decimal): string
    {
        $clean = trim($decimal);
        if ($clean === '' || !is_numeric($clean)) {
            return '0';
        }
        if (!str_contains($clean, '.')) {
            return ltrim($clean, '0') ?: '0';
        }

        $trimmed = rtrim(rtrim($clean, '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }

    /**
     * Convert a decimal string (e.g. "109.9558737") into smallest integer units (stroops).
     */
    public static function decimalToSmallestUnits(string $decimal, int $decimals = 7): string
    {
        $clean = trim($decimal);
        if ($clean === '' || !preg_match('/^\d+(\.\d+)?$/', $clean)) {
            return '0';
        }

        [$whole, $fraction] = array_pad(explode('.', $clean, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, $decimals), $decimals, '0', STR_PAD_RIGHT);
        $combined = ltrim($whole . $fraction, '0');

        return $combined === '' ? '0' : $combined;
    }
}
