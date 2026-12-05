<?php

namespace App\Services\Blockchain;

use App\Models\Network;
use App\Services\Blockchain\Providers\AnkrProvider;
use App\Services\Blockchain\Providers\BitcoinProvider;
use App\Services\Blockchain\Providers\BlockscoutProvider;
use App\Services\Blockchain\Providers\EvmRpcProvider;
use App\Services\Blockchain\Providers\NodeRealProvider;
use App\Services\Blockchain\Providers\StellarProvider;
use App\Services\Blockchain\Providers\TronProvider;

class BlockchainProviderManager
{
    public function __construct(
        private readonly AnkrProvider $ankr,
        private readonly NodeRealProvider $nodeReal,
        private readonly BlockscoutProvider $blockscout,
        private readonly EvmRpcProvider $evmRpc,
        private readonly ?StellarProvider $stellar = null,
        private readonly ?BitcoinProvider $bitcoin = null,
        private readonly ?TronProvider $tron = null,
    ) {}

    private function stellarProvider(): StellarProvider
    {
        return $this->stellar ?? new StellarProvider();
    }

    private function bitcoinProvider(): BitcoinProvider
    {
        return $this->bitcoin ?? new BitcoinProvider();
    }

    private function tronProvider(): TronProvider
    {
        return $this->tron ?? new TronProvider();
    }

    public function resolveRpcProvider(Network $network): BlockchainProviderInterface
    {
        if ($this->stellarProvider()->supports($network)) {
            return $this->stellarProvider();
        }

        if ($this->bitcoinProvider()->supports($network)) {
            return $this->bitcoinProvider();
        }

        if ($this->tronProvider()->supports($network)) {
            return $this->tronProvider();
        }

        if (str_contains(strtolower((string) $network->rpc_url), 'blockscout')) {
            return $this->blockscout;
        }

        return $this->evmRpc;
    }

    public function resolveIndexerProvider(Network $network): BlockchainProviderInterface
    {
        if ($this->stellarProvider()->supports($network)) {
            return $this->stellarProvider();
        }

        if ($this->bitcoinProvider()->supports($network)) {
            return $this->bitcoinProvider();
        }

        if ($this->tronProvider()->supports($network)) {
            return $this->tronProvider();
        }
        $explicit = strtolower(trim((string) $network->provider));

        if ($explicit === 'nodereal') {
            if ($this->nodeReal->isConfigured()) {
                return $this->nodeReal;
            }
            if ($this->ankr->supports($network) && $this->ankr->isConfigured()) {
                return $this->ankr;
            }
            return $this->nodeReal;
        }

        if ($explicit === 'blockscout') {
            return $this->blockscout;
        }

        if ($explicit === 'rpc') {
            return $this->evmRpc;
        }

        if ($explicit === 'ankr') {
            if ($this->ankr->isConfigured()) {
                return $this->ankr;
            }
            if ($this->nodeReal->supports($network) && $this->nodeReal->isConfigured()) {
                return $this->nodeReal;
            }
            if ($this->blockscout->supports($network)) {
                return $this->blockscout;
            }
            return $this->ankr;
        }

        // For BNB Smart Chain (Chain ID 56): use Ankr when ANKR_API_KEY is configured, or NodeReal when NODEREAL_API_KEY is configured
        if ($this->nodeReal->supports($network)) {
            if ($this->ankr->isConfigured() && !$this->nodeReal->isConfigured()) {
                return $this->ankr;
            }
            if ($this->nodeReal->isConfigured()) {
                return $this->nodeReal;
            }
            if ($this->ankr->isConfigured()) {
                return $this->ankr;
            }
            return $this->ankr;
        }

        // If network RPC/indexer URL is explicitly Blockscout, preserve Blockscout unless provider is set to 'ankr'
        if ($this->blockscout->supports($network)) {
            return $this->blockscout;
        }

        // For other EVM chains: prefer Ankr if supported and configured
        if ($this->ankr->supports($network) && $this->ankr->isConfigured()) {
            return $this->ankr;
        }

        if ($this->ankr->supports($network)) {
            return $this->ankr;
        }

        return $this->evmRpc;
    }

    public function canFetchHistory(Network $network): bool
    {
        $provider = $this->resolveIndexerProvider($network);

        if ($provider instanceof EvmRpcProvider) {
            return false;
        }

        return $provider->isConfigured();
    }
}
