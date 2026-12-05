<?php

namespace App\Services\Blockchain\Providers;

use App\Models\Network;
use App\Services\Blockchain\BlockchainProviderInterface;
use App\Services\Blockchain\ChainFamilyValidator;
use App\Services\Blockchain\Concerns\EvmFormatting;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class BitcoinProvider implements BlockchainProviderInterface
{
    use EvmFormatting;

    public const DEFAULT_ESPLORA_URL = 'https://mempool.space/api';

    public function getName(): string
    {
        return 'Bitcoin Esplora API';
    }

    public function supports(Network $network): bool
    {
        return strtolower(trim((string) $network->chain_family)) === 'bitcoin'
            || strtolower(trim((string) $network->provider)) === 'bitcoin';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function validateAddress(string $address, Network $network): bool
    {
        return ChainFamilyValidator::isValidAddress($address, 'bitcoin');
    }

    public function validateTransactionId(string $txId, Network $network): bool
    {
        return ChainFamilyValidator::isValidTransactionId($txId, 'bitcoin');
    }

    public function formatValue(string $rawAmount, Network $network, int $scale = 8): string
    {
        $decimals = (int) ($network->decimals ?? 8);

        return self::formatUnits($rawAmount, $decimals, $scale);
    }

    protected function resolveEsploraUrl(Network $network): string
    {
        $indexer = trim((string) $network->indexer_url);
        if ($indexer !== '') {
            return rtrim($indexer, '/');
        }

        $rpc = trim((string) $network->rpc_url);
        if ($rpc !== '') {
            return rtrim($rpc, '/');
        }

        return self::DEFAULT_ESPLORA_URL;
    }

    public function getAddressInfo(Network $network, string $address): array
    {
        $baseUrl = $this->resolveEsploraUrl($network);

        try {
            $response = Http::timeout(15)->acceptJson()->get("{$baseUrl}/address/{$address}");
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke Bitcoin Esplora API timeout atau tidak dapat dijangkau.');
        }

        if ($response->status() === 400 || $response->status() === 404) {
            throw new \RuntimeException('Alamat Bitcoin tidak ditemukan atau tidak valid pada Esplora API.');
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Batas rate limit Bitcoin Esplora API tercapai (HTTP 429). Silakan tunggu beberapa saat.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException("Bitcoin Esplora API gagal merespons (HTTP {$response->status()}).");
        }

        $json = $response->json() ?? [];
        $chain = $json['chain_stats'] ?? [];
        $mempool = $json['mempool_stats'] ?? [];

        $confirmedFunded = (int) ($chain['funded_txo_sum'] ?? 0);
        $confirmedSpent = (int) ($chain['spent_txo_sum'] ?? 0);
        $confirmedBalance = max(0, $confirmedFunded - $confirmedSpent);

        $unconfirmedFunded = (int) ($mempool['funded_txo_sum'] ?? 0);
        $unconfirmedSpent = (int) ($mempool['spent_txo_sum'] ?? 0);
        $unconfirmedBalance = $unconfirmedFunded - $unconfirmedSpent;

        $totalReceived = $confirmedFunded + $unconfirmedFunded;
        $totalSent = $confirmedSpent + $unconfirmedSpent;
        $txCount = (int) ($chain['tx_count'] ?? 0) + (int) ($mempool['tx_count'] ?? 0);

        $decimals = (int) ($network->decimals ?? 8);

        return [
            'address' => [
                'hash' => $json['address'] ?? $address,
                'coin_balance' => (string) $confirmedBalance,
                'unconfirmed_balance_btc' => self::formatSignedSatoshis($unconfirmedBalance, $decimals),
                'total_received_btc' => self::formatUnits((string) $totalReceived, $decimals, $decimals),
                'total_sent_btc' => self::formatUnits((string) $totalSent, $decimals, $decimals),
            ],
            'counters' => [
                'transactions_count' => (string) $txCount,
                'counter_label' => 'Total Transaksi UTXO',
            ],
            'source' => $this->getName(),
        ];
    }

    public function getTransaction(Network $network, string $hash): array
    {
        $baseUrl = $this->resolveEsploraUrl($network);

        try {
            $response = Http::timeout(15)->acceptJson()->get("{$baseUrl}/tx/{$hash}");
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke Bitcoin Esplora API timeout atau tidak dapat dijangkau.');
        }

        if ($response->status() === 404) {
            throw new \RuntimeException('Transaksi Bitcoin (txid) tidak ditemukan.');
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Batas rate limit Bitcoin Esplora API tercapai (HTTP 429). Silakan tunggu beberapa saat.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException("Bitcoin Esplora API gagal merespons (HTTP {$response->status()}).");
        }

        $tx = $response->json() ?? [];
        if (empty($tx['txid'])) {
            throw new \RuntimeException('Transaksi Bitcoin (txid) tidak ditemukan.');
        }

        $mapped = $this->mapEsploraTransaction($tx, null, (int) ($network->decimals ?? 8));

        return [
            'hash' => $mapped['hash'],
            'status' => $mapped['status'],
            'block_number' => $mapped['block_number'],
            'timestamp' => $mapped['timestamp'],
            'from' => $mapped['from']['hash'],
            'to' => $mapped['to']['hash'],
            'value' => $mapped['value'],
            'utxo_summary' => $mapped['utxo_summary'],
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
        $baseUrl = $this->resolveEsploraUrl($network);

        $url = ($pageKey !== null && trim($pageKey) !== '')
            ? "{$baseUrl}/address/{$address}/txs/chain/" . trim($pageKey)
            : "{$baseUrl}/address/{$address}/txs";

        try {
            $response = Http::timeout(20)->acceptJson()->get($url);
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke Bitcoin Esplora API timeout atau tidak dapat dijangkau.');
        }

        if ($response->status() === 400 || $response->status() === 404) {
            throw new \RuntimeException('Alamat Bitcoin tidak ditemukan pada Esplora API.');
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Batas rate limit Bitcoin Esplora API tercapai (HTTP 429). Silakan tunggu beberapa saat.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException("Bitcoin Esplora API gagal merespons (HTTP {$response->status()}).");
        }

        $records = $response->json();
        if (!is_array($records) || empty($records)) {
            return ['items' => [], 'next_cursor' => null, 'source' => $this->getName()];
        }

        $decimals = (int) ($network->decimals ?? 8);
        $sliced = array_slice($records, 0, $limit);
        $items = array_map(fn (array $tx) => $this->mapEsploraTransaction($tx, $address, $decimals), $sliced);

        $lastRecord = end($sliced);
        $lastTxid = is_array($lastRecord) ? ($lastRecord['txid'] ?? null) : null;
        $nextCursor = (count($records) > $limit || count($records) >= 25) && is_string($lastTxid) && $lastTxid !== $pageKey
            ? $lastTxid
            : null;

        return [
            'items' => $items,
            'next_cursor' => $nextCursor,
            'source' => $this->getName(),
        ];
    }

    /**
     * Map an Esplora UTXO transaction into normalized summary + UTXO input/output metadata.
     */
    protected function mapEsploraTransaction(array $tx, ?string $contextAddress, int $decimals): array
    {
        $txStatus = $tx['status'] ?? [];
        $confirmed = (bool) ($txStatus['confirmed'] ?? false);
        $status = $confirmed ? 'ok' : 'pending';
        $blockNumber = isset($txStatus['block_height']) ? (int) $txStatus['block_height'] : null;
        $timestamp = isset($txStatus['block_time']) && is_numeric($txStatus['block_time'])
            ? Carbon::createFromTimestampUTC((int) $txStatus['block_time'])->toIso8601String()
            : null;

        $vins = is_array($tx['vin'] ?? null) ? $tx['vin'] : [];
        $vouts = is_array($tx['vout'] ?? null) ? $tx['vout'] : [];

        $inputAddresses = [];
        $isCoinbase = false;
        $spentByContext = 0;

        foreach ($vins as $vin) {
            if (!empty($vin['is_coinbase'])) {
                $isCoinbase = true;
                continue;
            }
            $prevAddr = $vin['prevout']['scriptpubkey_address'] ?? null;
            $prevVal = (int) ($vin['prevout']['value'] ?? 0);
            if ($prevAddr) {
                $inputAddresses[] = $prevAddr;
                if ($contextAddress && $prevAddr === $contextAddress) {
                    $spentByContext += $prevVal;
                }
            }
        }

        $outputAddresses = [];
        $totalOutputSats = 0;
        $receivedByContext = 0;
        $sentExternalByContext = 0;

        foreach ($vouts as $vout) {
            $outAddr = $vout['scriptpubkey_address'] ?? null;
            $outVal = (int) ($vout['value'] ?? 0);
            $totalOutputSats += $outVal;
            if ($outAddr) {
                $outputAddresses[] = $outAddr;
                if ($contextAddress) {
                    if ($outAddr === $contextAddress) {
                        $receivedByContext += $outVal;
                    } else {
                        $sentExternalByContext += $outVal;
                    }
                }
            }
        }

        $uniqueInputs = array_values(array_unique($inputAddresses));
        $uniqueOutputs = array_values(array_unique($outputAddresses));

        $fromLabel = $isCoinbase
            ? 'Coinbase (Block Reward)'
            : (count($uniqueInputs) === 0
                ? 'Unknown Input'
                : (count($uniqueInputs) === 1
                    ? $uniqueInputs[0]
                    : "{$uniqueInputs[0]} (+" . (count($uniqueInputs) - 1) . ' input)'));

        $toLabel = count($uniqueOutputs) === 0
            ? 'OP_RETURN / Non-standard'
            : (count($uniqueOutputs) === 1
                ? $uniqueOutputs[0]
                : "{$uniqueOutputs[0]} (+" . (count($uniqueOutputs) - 1) . ' output)');

        if ($contextAddress) {
            $relevantSats = $spentByContext > 0
                ? ($sentExternalByContext > 0 ? $sentExternalByContext : $totalOutputSats)
                : $receivedByContext;
        } else {
            $relevantSats = $totalOutputSats;
        }

        $feeSats = (int) ($tx['fee'] ?? 0);
        $utxoSummary = sprintf(
            'UTXO: %d input (%s), %d output (%s)',
            count($vins),
            $isCoinbase ? 'Coinbase' : (implode(', ', array_slice($uniqueInputs, 0, 2)) ?: '-'),
            count($vouts),
            implode(', ', array_slice($uniqueOutputs, 0, 2)) ?: '-'
        );

        return [
            'hash' => $tx['txid'] ?? null,
            'status' => $status,
            'block_number' => $blockNumber,
            'timestamp' => $timestamp,
            'from' => ['hash' => $fromLabel],
            'to' => ['hash' => $toLabel],
            'value' => (string) $relevantSats,
            'formatted_value' => self::formatUnits((string) $relevantSats, $decimals, $decimals),
            'fee' => ['value' => (string) $feeSats],
            'formatted_fee' => self::formatUnits((string) $feeSats, $decimals, $decimals),
            'category' => 'bitcoin_utxo',
            'asset' => 'BTC',
            'utxo_summary' => $utxoSummary,
        ];
    }

    public static function formatSignedSatoshis(int $sats, int $decimals = 8): string
    {
        if ($sats < 0) {
            return '-' . self::formatUnits((string) abs($sats), $decimals, $decimals);
        }

        return self::formatUnits((string) $sats, $decimals, $decimals);
    }
}
