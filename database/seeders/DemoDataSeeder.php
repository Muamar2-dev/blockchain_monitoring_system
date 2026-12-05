<?php

namespace Database\Seeders;

use App\Models\Network;
use App\Models\Transaction;
use App\Models\TransactionHistory;
use App\Models\User;
use App\Models\Wallet;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoDataSeeder extends Seeder
{
    /**
     * Seed idempotent DEMO data for BNB Smart Chain (Chain ID 56).
     * Safe to run repeatedly without creating duplicate records.
     */
    public function run(): void
    {
        $bnbNetwork = Network::firstOrCreate(
            ['simbol' => 'BNB'],
            [
                'nama_network' => 'BNB Smart Chain',
                'chain_id' => 56,
                'rpc_url' => config('services.bsc.rpc_url', 'https://bsc-dataseed.bnbchain.org'),
                'provider' => 'nodereal',
                'status' => true,
            ]
        );

        $demoUser = User::firstOrCreate(
            ['email' => 'user@blockchain.local'],
            [
                'name' => 'Demo User',
                'password' => Hash::make('password123'),
                'role' => 'user',
            ]
        );

        $demoWalletsData = [
            [
                'name' => 'BSC Hot Wallet [DEMO]',
                'address' => '0x8894E0a0c962CB723c1976a4421c95949bE2D4E3',
            ],
            [
                'name' => 'BSC Treasury [DEMO]',
                'address' => '0xF977814e90dA44bFA03b6295A0616a897441aceC',
            ],
            [
                'name' => 'BSC Staking Vault [DEMO]',
                'address' => '0x28C6c06298d514Db089934071355E5743bf21d60',
            ],
        ];

        $wallets = [];
        foreach ($demoWalletsData as $wData) {
            $wallets[] = Wallet::firstOrCreate(
                [
                    'user_id' => $demoUser->id,
                    'address' => $wData['address'],
                ],
                [
                    'network_id' => $bnbNetwork->id,
                    'name' => $wData['name'],
                    'status' => true,
                ]
            );
        }

        $counterparties = [
            '0x10ED43C718714eb63d5aA57B78B54704E256024E',
            '0xbb4CdB9CBd36B01bD1cBaEBF2De08d9173bc095c',
            '0x55d398326f99059fF775485246999027B3197955',
            '0xe9e7CEA3DedcA5984780Bafc599bD69ADd087D56',
        ];

        $statuses = [
            'ok', 'ok', 'ok', 'pending',
            'ok', 'ok', 'error', 'ok',
            'ok', 'pending', 'ok', 'ok',
        ];

        $values = [
            '0.450000000000000000',
            '1.250000000000000000',
            '0.085000000000000000',
            '2.500000000000000000',
            '0.750000000000000000',
            '5.000000000000000000',
            '0.120000000000000000',
            '3.100000000000000000',
            '0.640000000000000000',
            '1.800000000000000000',
            '0.950000000000000000',
            '4.200000000000000000',
        ];

        $baseTime = Carbon::create(2026, 12, 4, 10, 0, 0, 'UTC');

        for ($i = 0; $i < 12; $i++) {
            $wallet = $wallets[$i % count($wallets)];
            $otherAddress = $counterparties[$i % count($counterparties)];
            $isIncoming = $i % 2 === 0;
            $status = $statuses[$i];
            $hash = '0xde00' . str_pad((string) ($i + 1), 60, '0', STR_PAD_LEFT);

            $tx = Transaction::firstOrCreate(
                ['transaction_hash' => $hash],
                [
                    'wallet_id' => $wallet->id,
                    'from_address' => $isIncoming ? $otherAddress : $wallet->address,
                    'to_address' => $isIncoming ? $wallet->address : $otherAddress,
                    'value' => $values[$i],
                    'gas_fee' => '0.000105000000000000',
                    'block_number' => 44500100 + $i,
                    'status' => $status,
                    'transaction_timestamp' => (clone $baseTime)->addMinutes($i * 25),
                ]
            );

            TransactionHistory::firstOrCreate(
                [
                    'transaction_id' => $tx->id,
                    'status' => 'pending',
                    'description' => '[DEMO] Transaksi simulasi BNB Smart Chain dibuat (bukan data blockchain aktual).',
                ]
            );

            if ($status === 'ok') {
                TransactionHistory::firstOrCreate(
                    [
                        'transaction_id' => $tx->id,
                        'status' => 'ok',
                        'description' => '[DEMO] Simulasi konfirmasi blok selesai: transaksi berstatus OK.',
                    ]
                );
            } elseif ($status === 'error') {
                TransactionHistory::firstOrCreate(
                    [
                        'transaction_id' => $tx->id,
                        'status' => 'error',
                        'description' => '[DEMO] Simulasi eksekusi gagal (reverted) untuk skenario pengujian.',
                    ]
                );
            }
        }
    }
}
