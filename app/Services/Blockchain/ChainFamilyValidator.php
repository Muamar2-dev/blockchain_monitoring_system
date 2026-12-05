<?php

namespace App\Services\Blockchain;

class ChainFamilyValidator
{
    /**
     * Validate a wallet address according to the target chain_family.
     */
    public static function isValidAddress(string $address, ?string $chainFamily = 'evm'): bool
    {
        $clean = trim($address);
        $family = strtolower(trim((string) $chainFamily)) ?: 'evm';

        return match ($family) {
            'evm' => preg_match('/^0x[a-fA-F0-9]{40}$/', $clean) === 1,
            'stellar' => preg_match('/^G[A-Z2-7]{55}$/', $clean) === 1,
            'bitcoin' => self::isValidBitcoinAddress($clean),
            'tron' => preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $clean) === 1,
            default => false,
        };
    }

    /**
     * Validate a transaction hash / ID according to the target chain_family.
     */
    public static function isValidTransactionId(string $txId, ?string $chainFamily = 'evm'): bool
    {
        $clean = trim($txId);
        $family = strtolower(trim((string) $chainFamily)) ?: 'evm';

        return match ($family) {
            'evm' => preg_match('/^0x[a-fA-F0-9]{64}$/', $clean) === 1,
            'stellar', 'bitcoin', 'tron' => preg_match('/^[a-fA-F0-9]{64}$/', $clean) === 1,
            default => false,
        };
    }

    /**
     * Human-readable validation error message for invalid wallet addresses.
     */
    public static function addressErrorMessage(?string $chainFamily = 'evm'): string
    {
        $family = strtolower(trim((string) $chainFamily)) ?: 'evm';

        return match ($family) {
            'evm' => 'Format address wallet harus berupa alamat EVM yang valid (0x diikuti 40 karakter hex).',
            'stellar' => 'Format address Stellar harus berupa StrKey public key yang valid (56 karakter, diawali huruf G).',
            'bitcoin' => 'Format address Bitcoin harus valid (Legacy 1..., P2SH 3..., SegWit bc1q..., atau Taproot bc1p...).',
            'tron' => 'Format address TRON harus berupa Base58Check yang valid (34 karakter, diawali huruf T).',
            default => "Format address untuk chain family '{$family}' belum didukung.",
        };
    }

    /**
     * Human-readable validation error message for invalid Explorer search queries.
     */
    public static function explorerQueryErrorMessage(?string $chainFamily = 'evm'): string
    {
        $family = strtolower(trim((string) $chainFamily)) ?: 'evm';

        return match ($family) {
            'evm' => 'Format address (0x + 40 hex) atau transaction hash (0x + 64 hex) tidak valid.',
            'stellar' => 'Format address Stellar (56 karakter diawali G) atau transaction hash (64 karakter hex) tidak valid.',
            'bitcoin' => 'Format address Bitcoin (1..., 3..., bc1q..., bc1p...) atau txid (64 karakter hex) tidak valid.',
            'tron' => 'Format address TRON (34 karakter diawali T) atau txID (64 karakter hex) tidak valid.',
            default => "Format address atau transaction ID untuk chain family '{$family}' belum didukung.",
        };
    }

    private static function isValidBitcoinAddress(string $address): bool
    {
        if (preg_match('/^[13][1-9A-HJ-NP-Za-km-z]{25,34}$/', $address) === 1) {
            return true;
        }

        if (preg_match('/^bc1q[qpzry9x8gf2tvdw0s3jn54khce6mua7l]{38,58}$/i', $address) === 1) {
            return true;
        }

        return preg_match('/^bc1p[qpzry9x8gf2tvdw0s3jn54khce6mua7l]{58}$/i', $address) === 1;
    }
}
