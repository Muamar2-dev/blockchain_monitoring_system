<?php

namespace App\Services\Blockchain\Concerns;

use App\Models\Network;
use App\Services\Blockchain\ChainFamilyValidator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

trait EvmFormatting
{
    public function validateAddress(string $address, Network $network): bool
    {
        return ChainFamilyValidator::isValidAddress($address, $network->chain_family ?? 'evm');
    }

    public function validateTransactionId(string $txId, Network $network): bool
    {
        return ChainFamilyValidator::isValidTransactionId($txId, $network->chain_family ?? 'evm');
    }

    public function formatValue(string $rawAmount, Network $network, int $scale = 6): string
    {
        $decimals = (int) ($network->decimals ?? 18);

        return self::formatUnits($rawAmount, $decimals, $scale);
    }

    /**
     * Convert a smallest-unit integer string into a decimal string for arbitrary $decimals.
     */
    public static function formatUnits(?string $rawAmount, int $decimals = 18, int $scale = 18): string
    {
        $clean = preg_replace('/\D/', '', (string) $rawAmount);
        if ($clean === '' || $clean === '0') {
            return '0';
        }

        if ($decimals <= 0) {
            return ltrim($clean, '0') ?: '0';
        }

        $len = strlen($clean);
        if ($len <= $decimals) {
            $fraction = str_pad($clean, $decimals, '0', STR_PAD_LEFT);
            $whole = '0';
        } else {
            $whole = substr($clean, 0, $len - $decimals);
            $fraction = substr($clean, $len - $decimals);
        }

        if ($scale < $decimals) {
            $fraction = substr($fraction, 0, max(0, $scale));
        }

        $formatted = $fraction === ''
            ? $whole
            : rtrim(rtrim($whole . '.' . $fraction, '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }
    /**
     * Execute a standard EVM JSON-RPC POST request.
     */
    protected function jsonRpcCall(string $rpcUrl, string $method, array $params = [], string $apiKeyToRedact = ''): mixed
    {
        try {
            $response = Http::timeout(15)->acceptJson()->post($rpcUrl, [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => $method,
                'params' => $params,
            ]);
        } catch (ConnectionException) {
            throw new \RuntimeException('Koneksi ke RPC/API blockchain timeout atau tidak dapat dijangkau.');
        }

        if ($response->status() === 401) {
            throw new \RuntimeException('Autentikasi endpoint RPC/API gagal atau API key tidak valid (HTTP 401 Unauthorized).');
        }

        if ($response->status() === 403) {
            throw new \RuntimeException('Akses ke endpoint RPC/API ditolak (HTTP 403 Forbidden).');
        }

        if ($response->status() === 404) {
            throw new \RuntimeException('Endpoint RPC/API tidak ditemukan (HTTP 404 Not Found).');
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Batas rate limit RPC/API tercapai (HTTP 429). Silakan tunggu beberapa saat.');
        }

        if (!$response->successful()) {
            throw new \RuntimeException("Provider RPC/API gagal merespons (HTTP {$response->status()}).");
        }

        $json = $response->json();
        if (isset($json['error']['message'])) {
            $msg = (string) $json['error']['message'];
            if ($apiKeyToRedact !== '') {
                $msg = str_replace($apiKeyToRedact, '[REDACTED]', $msg);
            }
            throw new \RuntimeException("RPC Error: {$msg}");
        }

        return $json['result'] ?? null;
    }

    /**
     * Scale an integer token amount from $decimals to 18-decimal wei representation.
     */
    public static function scaleTo18Decimals(string $amount, int $decimals): string
    {
        $clean = ltrim(preg_replace('/\D/', '', $amount), '0');
        if ($clean === '') {
            return '0';
        }
        if ($decimals === 18) {
            return $clean;
        }
        if ($decimals < 18) {
            return $clean . str_repeat('0', 18 - $decimals);
        }

        $trim = strlen($clean) - ($decimals - 18);
        return $trim > 0 ? substr($clean, 0, $trim) : '0';
    }

    /**
     * Convert hex string (0x...) to base-10 integer string without float precision loss.
     */
    public static function hexToDecString(string $hex): string
    {
        $clean = strtolower(trim($hex));
        if (str_starts_with($clean, '0x')) {
            $clean = substr($clean, 2);
        }
        $clean = ltrim($clean, '0');

        if ($clean === '') {
            return '0';
        }

        $dec = '0';
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $digit = hexdec($clean[$i]);
            $dec = self::addDecimalStrings(self::multiplyDecimalStrings($dec, '16'), (string) $digit);
        }

        return $dec;
    }

    /**
     * Convert wei integer string to decimal coin string (18 decimals) without float precision loss.
     */
    public static function weiToEth(?string $wei, int $scale = 18): string
    {
        $clean = preg_replace('/\D/', '', (string) $wei);
        if ($clean === '' || $clean === '0') {
            return '0';
        }

        $len = strlen($clean);
        if ($len <= 18) {
            $fraction = str_pad($clean, 18, '0', STR_PAD_LEFT);
            $whole = '0';
        } else {
            $whole = substr($clean, 0, $len - 18);
            $fraction = substr($clean, $len - 18);
        }

        if ($scale < 18) {
            $fraction = substr($fraction, 0, $scale);
        }

        $formatted = rtrim(rtrim($whole . '.' . $fraction, '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }

    public static function addDecimalStrings(string $a, string $b): string
    {
        $a = ltrim($a, '0') ?: '0';
        $b = ltrim($b, '0') ?: '0';
        $i = strlen($a) - 1;
        $j = strlen($b) - 1;
        $carry = 0;
        $res = '';

        while ($i >= 0 || $j >= 0 || $carry > 0) {
            $sum = $carry;
            if ($i >= 0) {
                $sum += (int) $a[$i--];
            }
            if ($j >= 0) {
                $sum += (int) $b[$j--];
            }
            $res = ($sum % 10) . $res;
            $carry = intdiv($sum, 10);
        }

        return ltrim($res, '0') ?: '0';
    }

    public static function multiplyDecimalStrings(string $a, string $b): string
    {
        $a = ltrim($a, '0') ?: '0';
        $b = ltrim($b, '0') ?: '0';
        if ($a === '0' || $b === '0') {
            return '0';
        }

        $lenA = strlen($a);
        $lenB = strlen($b);
        $prod = array_fill(0, $lenA + $lenB, 0);

        for ($i = $lenA - 1; $i >= 0; $i--) {
            for ($j = $lenB - 1; $j >= 0; $j--) {
                $mul = ((int) $a[$i]) * ((int) $b[$j]);
                $p1 = $i + $j;
                $p2 = $i + $j + 1;
                $sum = $mul + $prod[$p2];
                $prod[$p2] = $sum % 10;
                $prod[$p1] += intdiv($sum, 10);
            }
        }

        $res = ltrim(implode('', $prod), '0');
        return $res === '' ? '0' : $res;
    }
}
