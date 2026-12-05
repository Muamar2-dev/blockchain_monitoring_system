<?php

namespace Database\Seeders;

use App\Models\Network;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed initial networks and demo users safely without wiping existing data.
     */
    public function run(): void
    {
        Network::firstOrCreate(
            ['simbol' => 'ETH', 'nama_network' => 'Ethereum Mainnet'],
            [
                'rpc_url' => 'https://eth.blockscout.com/api/v2',
                'status' => true,
            ]
        );

        Network::firstOrCreate(
            ['simbol' => 'SEP', 'nama_network' => 'Ethereum Sepolia'],
            [
                'rpc_url' => 'https://eth-sepolia.blockscout.com/api/v2',
                'status' => true,
            ]
        );

        User::firstOrCreate(
            ['email' => 'admin@blockchain.local'],
            [
                'name' => 'Administrator',
                'password' => Hash::make('password123'),
                'role' => 'admin',
            ]
        );

        User::firstOrCreate(
            ['email' => 'user@blockchain.local'],
            [
                'name' => 'Demo User',
                'password' => Hash::make('password123'),
                'role' => 'user',
            ]
        );

        $this->call([
            MultichainNetworkSeeder::class,
            DemoDataSeeder::class,
        ]);
    }
}
