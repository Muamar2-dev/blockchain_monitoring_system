<?php

namespace App\Services\Blockchain;

use App\Models\Network;

interface BlockchainProviderInterface
{
    /**
     * Human-readable provider name.
     */
    public function getName(): string;

    /**
     * Whether this provider supports the given network.
     */
    public function supports(Network $network): bool;

    /**
     * Whether this provider is currently configured (e.g. API key available if required).
     */
    public function isConfigured(): bool;

    /**
     * Validate a wallet address for the given network.
     */
    public function validateAddress(string $address, Network $network): bool;

    /**
     * Validate a transaction hash / ID for the given network.
     */
    public function validateTransactionId(string $txId, Network $network): bool;

    /**
     * Format a smallest-unit integer amount into a human-readable decimal string.
     */
    public function formatValue(string $rawAmount, Network $network, int $scale = 6): string;

    /**
     * Fetch address balance and transaction count/nonce.
     */
    public function getAddressInfo(Network $network, string $address): array;

    /**
     * Fetch a single transaction summary by hash.
     */
    public function getTransaction(Network $network, string $hash): array;

    /**
     * Fetch a single page of incoming & outgoing transactions for an address.
     */
    public function getAddressTransactionsPaginated(
        Network $network,
        string $address,
        int $limit = 15,
        ?string $pageKey = null,
        int $page = 1
    ): array;
}
