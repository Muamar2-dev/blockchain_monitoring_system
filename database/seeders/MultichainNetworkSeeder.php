<?php

namespace Database\Seeders;

use App\Models\Network;
use Illuminate\Database\Seeder;

class MultichainNetworkSeeder extends Seeder
{
    /**
     * Seed or safely enrich the 7 target EVM networks without duplicating or deleting existing rows.
     */
    public function run(): void
    {
        $networks = [
            [
                'match' => ['nama_network' => 'Ethereum Mainnet'],
                'data' => [
                    'simbol' => 'ETH',
                    'chain_id' => 1,
                    'rpc_url' => 'https://eth.blockscout.com/api/v2',
                    'explorer_url' => 'https://eth.blockscout.com',
                    'indexer_url' => 'https://eth.blockscout.com/api/v2',
                    'provider' => 'blockscout',
                    'status' => true,
                ],
            ],
            [
                'match' => ['simbol' => 'BNB'],
                'data' => [
                    'nama_network' => 'BNB Smart Chain',
                    'chain_id' => 56,
                    'rpc_url' => 'https://bsc-dataseed.bnbchain.org',
                    'explorer_url' => 'https://bscscan.com',
                    'indexer_url' => 'https://bsc-mainnet.nodereal.io/v1',
                    'provider' => 'nodereal',
                    'status' => true,
                ],
            ],
            [
                'match' => ['nama_network' => 'Polygon PoS'],
                'data' => [
                    'simbol' => 'POL',
                    'chain_id' => 137,
                    'rpc_url' => 'https://polygon-bor-rpc.publicnode.com',
                    'explorer_url' => 'https://polygonscan.com',
                    'indexer_url' => 'https://rpc.ankr.com/multichain',
                    'provider' => 'ankr',
                    'status' => true,
                ],
            ],
            [
                'match' => ['nama_network' => 'Arbitrum One'],
                'data' => [
                    'simbol' => 'ETH',
                    'chain_id' => 42161,
                    'rpc_url' => 'https://arb1.arbitrum.io/rpc',
                    'explorer_url' => 'https://arbiscan.io',
                    'indexer_url' => 'https://rpc.ankr.com/multichain',
                    'provider' => 'ankr',
                    'status' => true,
                ],
            ],
            [
                'match' => ['nama_network' => 'Base'],
                'data' => [
                    'simbol' => 'ETH',
                    'chain_id' => 8453,
                    'rpc_url' => 'https://mainnet.base.org',
                    'explorer_url' => 'https://basescan.org',
                    'indexer_url' => 'https://rpc.ankr.com/multichain',
                    'provider' => 'ankr',
                    'status' => true,
                ],
            ],
            [
                'match' => ['nama_network' => 'Avalanche C-Chain'],
                'data' => [
                    'simbol' => 'AVAX',
                    'chain_id' => 43114,
                    'rpc_url' => 'https://api.avax.network/ext/bc/C/rpc',
                    'explorer_url' => 'https://snowtrace.io',
                    'indexer_url' => 'https://rpc.ankr.com/multichain',
                    'provider' => 'ankr',
                    'status' => true,
                ],
            ],
            [
                'match' => ['nama_network' => 'Optimism'],
                'data' => [
                    'simbol' => 'ETH',
                    'chain_id' => 10,
                    'rpc_url' => 'https://mainnet.optimism.io',
                    'explorer_url' => 'https://optimistic.etherscan.io',
                    'indexer_url' => 'https://rpc.ankr.com/multichain',
                    'provider' => 'ankr',
                    'status' => true,
                ],
            ],
            [
                'match' => ['nama_network' => 'Stellar Mainnet'],
                'data' => [
                    'simbol' => 'XLM',
                    'chain_family' => 'stellar',
                    'chain_id' => null,
                    'decimals' => 7,
                    'rpc_url' => 'https://horizon.stellar.org',
                    'explorer_url' => 'https://stellar.expert/explorer/public',
                    'indexer_url' => 'https://horizon.stellar.org',
                    'provider' => 'stellar',
                    'status' => true,
                ],
            ],
            [
                'match' => ['nama_network' => 'Bitcoin Mainnet'],
                'data' => [
                    'simbol' => 'BTC',
                    'chain_family' => 'bitcoin',
                    'chain_id' => null,
                    'decimals' => 8,
                    'rpc_url' => 'https://blockstream.info/api',
                    'explorer_url' => 'https://blockstream.info',
                    'indexer_url' => 'https://blockstream.info/api',
                    'provider' => 'bitcoin',
                    'status' => true,
                ],
            ],
            [
                'match' => ['nama_network' => 'TRON Mainnet'],
                'data' => [
                    'simbol' => 'TRX',
                    'chain_family' => 'tron',
                    'chain_id' => null,
                    'decimals' => 6,
                    'rpc_url' => 'https://api.trongrid.io',
                    'explorer_url' => 'https://tronscan.org',
                    'indexer_url' => 'https://api.trongrid.io',
                    'provider' => 'tron',
                    'status' => true,
                ],
            ],
        ];

        foreach ($networks as $entry) {
            $existing = Network::where($entry['match'])->first();
            if ($existing) {
                $updates = [];
                foreach (['chain_id', 'explorer_url', 'indexer_url', 'provider'] as $col) {
                    if ($existing->{$col} === null && isset($entry['data'][$col])) {
                        $updates[$col] = $entry['data'][$col];
                    }
                }
                if ($existing->rpc_url === 'https://polygon-rpc.com' && isset($entry['data']['rpc_url'])) {
                    $updates['rpc_url'] = $entry['data']['rpc_url'];
                }
                if (!empty($updates)) {
                    $existing->update($updates);
                }
            } else {
                Network::create(array_merge($entry['match'], $entry['data']));
            }
        }
    }
}
