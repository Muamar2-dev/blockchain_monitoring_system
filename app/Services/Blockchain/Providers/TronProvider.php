<?php

namespace App\Services\Blockchain\Providers;

use App\Models\Network;
use App\Services\Blockchain\BlockchainProviderInterface;
use App\Services\Blockchain\ChainFamilyValidator;
use App\Services\Blockchain\Concerns\EvmFormatting;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class TronProvider implements BlockchainProviderInterface
{
    use EvmFormatting;

    public const DEFAULT_TRONGRID_URL = 'https://api.trongrid.io';

    public function getName(): string
    {
        return 'TronGrid API';
    }

    public function supports(Network $network): bool
    {
        return strtolower(trim((string) $network->chain_family)) === 'tron'
            || strtolower(trim((string) $network->provider)) === 'tron';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function validateAddress(string $address, Network $network): bool
    {
        return ChainFamilyValidator::isValidAddress($address, 'tron');
    }

    public function validateTransactionId(string $txId, Network $network): bool
    {
        return ChainFamilyValidator::isValidTransactionId($txId, 'tron');
    }

    public function formatValue(string $rawAmount, Network $network, int $scale = 6): string
    {
        $decimals = (int) ($network->decimals ?? 6);

        return self::formatUnits($rawAmount, $decimals, $scale);
    }

    protected function resolveTronGridUrl(Network $network): string
    {
        $indexer = trim((string) $network->indexer_url);
        if ($indexer !== '') {
            return rtrim($indexer, '/');
        }

        $rpc = trim((string) $network->rpc_url);
        if ($rpc !== '') {
            return rtrim($rpc, '/');
        }

        return rtrim((string) config('services.trongrid.url', self::DEFAULT_TRONGRID_URL), '/');
    }

    protected function httpClient(): PendingRequest
    {
        $client = Http::timeout(15)->acceptJson();
        $apiKey = trim((string) config('services.trongrid.api_key', ''));

        if ($apiKey !== '') {
            $client = $client->withHeaders(['TRON-PRO-API-KEY' => $apiKey]);
        }

        return $client;
    }

    public function getAddressInfo(Network $network, string $address): array
    {
        $baseUrl = $this->resolveTronGridUrl($network);

        try {
            $response = $this->httpClient()->get("{$baseUrl}/v1/accounts/{$address}");
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke TronGrid API timeout atau tidak dapat dijangkau.');
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Batas rate limit TronGrid API tercapai (HTTP 429). Silakan tunggu beberapa saat.');
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new \RuntimeException('API key TronGrid tidak valid atau akses ditolak.');
        }

        if ($response->status() === 404) {
            throw new \RuntimeException('Alamat TRON tidak ditemukan di TronGrid.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException("TronGrid API gagal merespons (HTTP {$response->status()}).");
        }

        $account = $response->json('data.0');
        if (!is_array($account)) {
            throw new \RuntimeException('Alamat TRON tidak ditemukan atau belum aktif di jaringan TRON.');
        }

        $sunBalance = (string) ($account['balance'] ?? '0');

        // Optional resource lookup for Bandwidth & Energy
        $bandwidthAvailable = null;
        $energyAvailable = null;
        try {
            $resResponse = $this->httpClient()->post("{$baseUrl}/wallet/getaccountresource", [
                'address' => $address,
                'visible' => true,
            ]);
            if ($resResponse->successful()) {
                $resJson = $resResponse->json() ?? [];
                $freeNetLimit = (int) ($resJson['freeNetLimit'] ?? 0);
                $freeNetUsed = (int) ($resJson['freeNetUsed'] ?? 0);
                $netLimit = (int) ($resJson['NetLimit'] ?? 0);
                $netUsed = (int) ($resJson['NetUsed'] ?? 0);
                $bandwidthAvailable = max(0, ($freeNetLimit + $netLimit) - ($freeNetUsed + $netUsed));

                $energyLimit = (int) ($resJson['EnergyLimit'] ?? 0);
                $energyUsed = (int) ($resJson['EnergyUsed'] ?? 0);
                $energyAvailable = max(0, $energyLimit - $energyUsed);
            }
        } catch (\Throwable) {
            // Bandwidth & energy are optional metadata
        }

        $txCount = null;
        try {
            $txMetaResponse = $this->httpClient()->get("{$baseUrl}/v1/accounts/{$address}/transactions", ['limit' => 1]);
            if ($txMetaResponse->successful()) {
                $txCount = $txMetaResponse->json('meta.page_size') !== null
                    ? (count($txMetaResponse->json('data') ?? []) > 0 ? 'Tersedia' : '0')
                    : null;
            }
        } catch (\Throwable) {
            // Optional
        }

        return [
            'address' => [
                'hash' => $address,
                'coin_balance' => $sunBalance,
                'tron_bandwidth' => $bandwidthAvailable,
                'tron_energy' => $energyAvailable,
            ],
            'counters' => [
                'transactions_count' => $txCount ?? (string) count($account['trc20'] ?? []),
                'counter_label' => 'Status Aktivitas Akun',
            ],
            'source' => $this->getName(),
        ];
    }

    public function getTransaction(Network $network, string $hash): array
    {
        $baseUrl = $this->resolveTronGridUrl($network);

        try {
            $txResponse = $this->httpClient()->post("{$baseUrl}/wallet/gettransactionbyid", [
                'value' => $hash,
                'visible' => true,
            ]);
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke TronGrid API timeout atau tidak dapat dijangkau.');
        }

        if ($txResponse->status() === 429) {
            throw new \RuntimeException('Batas rate limit TronGrid API tercapai (HTTP 429). Silakan tunggu beberapa saat.');
        }

        if (!$txResponse->successful()) {
            throw new \RuntimeException("TronGrid API gagal merespons (HTTP {$txResponse->status()}).");
        }

        $tx = $txResponse->json() ?? [];
        if (empty($tx['txID'])) {
            throw new \RuntimeException('Transaksi TRON (txID) tidak ditemukan.');
        }

        $info = [];
        try {
            $infoResponse = $this->httpClient()->post("{$baseUrl}/wallet/gettransactioninfobyid", [
                'value' => $hash,
                'visible' => true,
            ]);
            if ($infoResponse->successful()) {
                $info = $infoResponse->json() ?? [];
            }
        } catch (\Throwable) {
            // Optional receipt info
        }

        $retStatus = strtoupper((string) ($tx['ret'][0]['contractRet'] ?? ''));
        $status = $retStatus === 'SUCCESS'
            ? 'ok'
            : ($retStatus !== '' ? 'error' : 'pending');

        $blockNumber = $info['blockNumber'] ?? null;
        $tsMs = $info['blockTimeStamp'] ?? ($tx['raw_data']['timestamp'] ?? null);
        $timestamp = is_numeric($tsMs) && (int) $tsMs > 0
            ? Carbon::createFromTimestampUTC((int) floor(((int) $tsMs) / 1000))->toIso8601String()
            : null;

        $contract = $tx['raw_data']['contract'][0] ?? [];
        $contractType = (string) ($contract['type'] ?? 'Contract');
        $paramValue = $contract['parameter']['value'] ?? [];
        $from = $paramValue['owner_address'] ?? '-';
        $to = $paramValue['to_address'] ?? ($paramValue['contract_address'] ?? $contractType);
        $sunAmount = $contractType === 'TransferContract' ? (string) ($paramValue['amount'] ?? '0') : '0';

        $trc20LogsCount = is_array($info['log'] ?? null) ? count($info['log']) : 0;

        return [
            'hash' => $tx['txID'],
            'status' => $status,
            'block_number' => $blockNumber,
            'timestamp' => $timestamp,
            'from' => $from,
            'to' => $to,
            'value' => $sunAmount,
            'fee_sun' => isset($info['fee']) ? (string) $info['fee'] : null,
            'trc20_logs_count' => $trc20LogsCount,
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
        $baseUrl = $this->resolveTronGridUrl($network);
        $decimals = (int) ($network->decimals ?? 6);

        $query = ['limit' => max(1, min(100, $limit))];
        if ($pageKey !== null && trim($pageKey) !== '') {
            $query['fingerprint'] = trim($pageKey);
        }

        try {
            $response = $this->httpClient()->get("{$baseUrl}/v1/accounts/{$address}/transactions", $query);
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke TronGrid API timeout atau tidak dapat dijangkau.');
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Batas rate limit TronGrid API tercapai (HTTP 429). Silakan tunggu beberapa saat.');
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new \RuntimeException('API key TronGrid tidak valid atau akses ditolak.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException("TronGrid API gagal merespons (HTTP {$response->status()}).");
        }

        $json = $response->json() ?? [];
        $records = $json['data'] ?? [];
        $trc20ByTx = $this->fetchTrc20TransfersGrouped($baseUrl, $address, max(20, $limit * 2));

        $items = [];
        if (is_array($records)) {
            foreach ($records as $tx) {
                $txId = $tx['txID'] ?? null;
                if (!$txId) {
                    continue;
                }

                $retStatus = strtoupper((string) ($tx['ret'][0]['contractRet'] ?? ''));
                $status = $retStatus === 'SUCCESS'
                    ? 'ok'
                    : ($retStatus !== '' ? 'error' : 'pending');

                $blockNumber = isset($tx['blockNumber']) ? (int) $tx['blockNumber'] : null;
                $tsMs = $tx['block_timestamp'] ?? ($tx['raw_data']['timestamp'] ?? null);
                $timestamp = is_numeric($tsMs) && (int) $tsMs > 0
                    ? Carbon::createFromTimestampUTC((int) floor(((int) $tsMs) / 1000))->toIso8601String()
                    : null;

                $netFee = (int) ($tx['net_fee'] ?? 0);
                $energyFee = (int) ($tx['energy_fee'] ?? 0);
                $totalFeeSun = $netFee + $energyFee;
                $formattedFee = $totalFeeSun > 0 ? self::formatUnits((string) $totalFeeSun, $decimals, $decimals) : null;

                // Check if TRC-20 events exist for this transaction
                if (!empty($trc20ByTx[$txId])) {
                    foreach ($trc20ByTx[$txId] as $trc20) {
                        $items[] = $this->mapTrc20Event($trc20, $status, $blockNumber, $totalFeeSun, $formattedFee);
                    }
                    unset($trc20ByTx[$txId]);
                    continue;
                }

                $contract = $tx['raw_data']['contract'][0] ?? [];
                $contractType = (string) ($contract['type'] ?? 'Contract');
                $paramValue = $contract['parameter']['value'] ?? [];

                $from = $paramValue['owner_address'] ?? '-';
                $to = $paramValue['to_address'] ?? ($paramValue['contract_address'] ?? $contractType);
                $isNativeTrxTransfer = $contractType === 'TransferContract';
                $sunAmount = $isNativeTrxTransfer ? (string) ($paramValue['amount'] ?? '0') : '0';

                $items[] = [
                    'hash' => $txId,
                    'status' => $status,
                    'block_number' => $blockNumber,
                    'timestamp' => $timestamp,
                    'from' => ['hash' => $from],
                    'to' => ['hash' => $to],
                    'value' => $sunAmount,
                    'formatted_value' => self::formatUnits($sunAmount, $decimals, $decimals),
                    'fee' => ['value' => $totalFeeSun > 0 ? (string) $totalFeeSun : null],
                    'formatted_fee' => $formattedFee,
                    'category' => $isNativeTrxTransfer ? 'trx_transfer' : $contractType,
                    'asset' => 'TRX',
                    'is_non_native' => false,
                ];
            }
        }

        // Include any TRC-20 events not already matched in the current TRX transaction page (initial page)
        if ($pageKey === null && !empty($trc20ByTx)) {
            foreach ($trc20ByTx as $txId => $events) {
                foreach ($events as $trc20) {
                    $items[] = $this->mapTrc20Event($trc20, 'ok', null, 0, null);
                }
            }
        }

        $fingerprint = $json['meta']['fingerprint'] ?? null;
        $nextCursor = is_string($fingerprint) && trim($fingerprint) !== '' && $fingerprint !== $pageKey
            ? trim($fingerprint)
            : null;

        return [
            'items' => $items,
            'next_cursor' => $nextCursor,
            'source' => $this->getName(),
        ];
    }

    protected function fetchTrc20TransfersGrouped(string $baseUrl, string $address, int $limit = 40): array
    {
        try {
            $response = $this->httpClient()->get("{$baseUrl}/v1/accounts/{$address}/transactions/trc20", [
                'limit' => max(1, min(100, $limit)),
            ]);

            if (!$response->successful()) {
                return [];
            }

            $rows = $response->json('data');
            if (!is_array($rows)) {
                return [];
            }

            $grouped = [];
            foreach ($rows as $row) {
                $txId = $row['transaction_id'] ?? null;
                if (!$txId) {
                    continue;
                }
                $grouped[$txId][] = $row;
            }

            return $grouped;
        } catch (\Throwable) {
            return [];
        }
    }

    protected function mapTrc20Event(
        array $trc20,
        string $status,
        ?int $blockNumber,
        int $totalFeeSun,
        ?string $formattedFee
    ): array {
        $tokenInfo = $trc20['token_info'] ?? [];
        $tokenDecimals = isset($tokenInfo['decimals']) && is_numeric($tokenInfo['decimals'])
            ? (int) $tokenInfo['decimals']
            : 6;
        $symbol = (string) ($tokenInfo['symbol'] ?? 'TRC20');
        $rawVal = (string) ($trc20['value'] ?? '0');

        $tsMs = $trc20['block_timestamp'] ?? null;
        $timestamp = is_numeric($tsMs) && (int) $tsMs > 0
            ? Carbon::createFromTimestampUTC((int) floor(((int) $tsMs) / 1000))->toIso8601String()
            : null;

        return [
            'hash' => $trc20['transaction_id'] ?? null,
            'status' => $status,
            'block_number' => $blockNumber,
            'timestamp' => $timestamp,
            'from' => ['hash' => $trc20['from'] ?? '-'],
            'to' => ['hash' => $trc20['to'] ?? '-'],
            'value' => '0',
            'formatted_value' => self::formatUnits($rawVal, $tokenDecimals, $tokenDecimals),
            'fee' => ['value' => $totalFeeSun > 0 ? (string) $totalFeeSun : null],
            'formatted_fee' => $formattedFee,
            'category' => 'trc20',
            'asset' => $symbol,
            'is_non_native' => true,
        ];
    }
}
