<?php

namespace Tests\Feature;

use App\Models\Network;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BlockchainMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_dashboard_and_explorer_pages_render_html(): void
    {
        $this->get('/')->assertStatus(200)->assertSee('Dashboard Monitoring');
        $this->get('/dashboard')->assertStatus(200)->assertSee('Dashboard Monitoring');
        $this->get('/explorer')->assertStatus(200)->assertSee('Blockchain Explorer');
    }

    public function test_explorer_rejects_invalid_query_format(): void
    {
        $response = $this->from('/explorer')->get('/explorer/search?query=invalid-hash');

        $response->assertRedirect('/explorer');
        $response->assertSessionHasErrors('query');
    }

    public function test_explorer_displays_address_and_transaction_summary_from_bnb_rpc_and_blockscout(): void
    {
        $bnbNetwork = Network::create([
            'nama_network' => 'BNB Smart Chain',
            'simbol' => 'BNB',
            'rpc_url' => 'https://bsc-dataseed.bnbchain.org',
            'status' => true,
        ]);

        $ethNetwork = Network::create([
            'nama_network' => 'Ethereum Mainnet',
            'simbol' => 'ETH',
            'rpc_url' => 'https://eth.blockscout.com/api/v2',
            'status' => true,
        ]);

        Http::fake([
            'bsc-dataseed.bnbchain.org' => function ($request) {
                $method = $request->data()['method'] ?? '';
                if ($method === 'eth_getBalance') {
                    // 2.5 BNB = 2500000000000000000 wei = 0x22b1c8c1227a0000
                    return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0x22b1c8c1227a0000'], 200);
                }
                if ($method === 'eth_getTransactionCount') {
                    return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0x10'], 200);
                }
                if ($method === 'eth_getTransactionByHash') {
                    return Http::response([
                        'jsonrpc' => '2.0',
                        'id' => 1,
                        'result' => [
                            'hash' => '0x' . str_repeat('a', 64),
                            'blockNumber' => '0x2a70a00',
                            'from' => '0x' . str_repeat('1', 40),
                            'to' => '0x' . str_repeat('2', 40),
                            'value' => '0x0',
                        ],
                    ], 200);
                }
                if ($method === 'eth_getTransactionReceipt') {
                    return Http::response([
                        'jsonrpc' => '2.0',
                        'id' => 1,
                        'result' => ['status' => '0x1'],
                    ], 200);
                }
                if ($method === 'eth_getBlockByNumber') {
                    return Http::response([
                        'jsonrpc' => '2.0',
                        'id' => 1,
                        'result' => ['timestamp' => '0x6930b000'],
                    ], 200);
                }

                return Http::response([], 404);
            },
            'eth.blockscout.com/api/v2/addresses/0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045' => Http::response([
                'hash' => '0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045',
                'coin_balance' => '2500000000000000000',
            ], 200),
            'eth.blockscout.com/api/v2/addresses/0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045/counters' => Http::response([
                'transactions_count' => '1234',
            ], 200),
        ]);

        // Default BNB Smart Chain RPC lookup
        $this->get("/explorer/search?network_id={$bnbNetwork->id}&query=0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045")
            ->assertStatus(200)
            ->assertSee('Address Summary')
            ->assertSee('2.5 BNB')
            ->assertSee('16')
            ->assertSee('BNB Smart Chain RPC');

        $this->get('/explorer/search?query=0x' . str_repeat('a', 64))
            ->assertStatus(200)
            ->assertSee('Transaction Summary')
            ->assertSee('44501504')
            ->assertSee('Login diperlukan');

        // Explicit Blockscout network lookup still works
        $this->get("/explorer/search?network_id={$ethNetwork->id}&query=0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045")
            ->assertStatus(200)
            ->assertSee('2.5 ETH')
            ->assertSee('1234');
    }

    public function test_authentication_register_login_and_logout(): void
    {
        $registerResponse = $this->post('/register', [
            'name' => 'Mahasiswa Test',
            'email' => 'mahasiswa@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $registerResponse->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', [
            'email' => 'mahasiswa@example.com',
            'password' => 'secret123',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticated();
    }

    public function test_guest_cannot_access_protected_routes(): void
    {
        $this->get('/wallets')->assertRedirect('/login');
        $this->get('/monitoring')->assertRedirect('/login');
        $this->get('/networks')->assertRedirect('/login');
        $this->get('/transactions/0x' . str_repeat('a', 64))->assertRedirect('/login');
    }

    public function test_user_wallet_crud_and_authorization(): void
    {
        $network = Network::create([
            'nama_network' => 'Ethereum Mainnet',
            'simbol' => 'ETH',
            'rpc_url' => 'https://eth.blockscout.com/api/v2',
            'status' => true,
        ]);

        $user1 = User::factory()->create(['role' => 'user']);
        $user2 = User::factory()->create(['role' => 'user']);

        $this->actingAs($user1);

        $this->post('/wallets', [
            'name' => 'Wallet Kuliah',
            'network_id' => $network->id,
            'address' => '0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045',
            'status' => '1',
        ])->assertRedirect('/wallets');

        $wallet = Wallet::firstOrFail();

        $this->put("/wallets/{$wallet->id}", [
            'name' => 'Wallet Kuliah Updated',
            'network_id' => $network->id,
            'address' => '0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045',
            'status' => '1',
        ])->assertRedirect('/wallets');

        $this->assertDatabaseHas('wallets', ['id' => $wallet->id, 'name' => 'Wallet Kuliah Updated']);

        // User 2 cannot edit or delete User 1's wallet
        $this->actingAs($user2);
        $this->get("/wallets/{$wallet->id}/edit")->assertStatus(403);
        $this->delete("/wallets/{$wallet->id}")->assertStatus(403);
        $this->get('/networks')->assertStatus(403);

        // User 1 can delete own wallet
        $this->actingAs($user1);
        $this->delete("/wallets/{$wallet->id}")->assertRedirect('/wallets');
        $this->assertDatabaseMissing('wallets', ['id' => $wallet->id]);
    }

    public function test_admin_can_manage_networks(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get('/networks')->assertStatus(200);
        $this->post('/networks', [
            'nama_network' => 'Base Mainnet',
            'simbol' => 'ETH',
            'rpc_url' => 'https://base.blockscout.com/api/v2',
            'status' => '1',
        ])->assertRedirect('/networks');

        $this->assertDatabaseHas('networks', ['nama_network' => 'Base Mainnet']);
    }

    public function test_monitoring_sync_avoids_duplicates_and_tracks_history(): void
    {
        $network = Network::create([
            'nama_network' => 'Ethereum Mainnet',
            'simbol' => 'ETH',
            'rpc_url' => 'https://eth.blockscout.com/api/v2',
            'status' => true,
        ]);

        $user = User::factory()->create(['role' => 'user']);
        $wallet = Wallet::create([
            'user_id' => $user->id,
            'network_id' => $network->id,
            'name' => 'Vitalik',
            'address' => '0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045',
            'status' => true,
        ]);

        $txHash = '0x' . str_repeat('b', 64);

        Http::fake([
            'eth.blockscout.com/api/v2/addresses/*/transactions' => Http::sequence()
                ->push([
                    'items' => [[
                        'hash' => $txHash,
                        'status' => 'pending',
                        'block_number' => 21000001,
                        'timestamp' => '2026-12-04T01:00:00Z',
                        'value' => '1000000000000000000',
                        'fee' => ['value' => '21000000000000'],
                        'from' => ['hash' => '0x' . str_repeat('1', 40)],
                        'to' => ['hash' => '0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045'],
                    ]],
                ], 200)
                ->push([
                    'items' => [[
                        'hash' => $txHash,
                        'status' => 'ok',
                        'block_number' => 21000001,
                        'timestamp' => '2026-12-04T01:00:00Z',
                        'value' => '1000000000000000000',
                        'fee' => ['value' => '21000000000000'],
                        'from' => ['hash' => '0x' . str_repeat('1', 40)],
                        'to' => ['hash' => '0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045'],
                    ]],
                ], 200),
        ]);

        $this->actingAs($user);

        // First sync: inserts transaction + initial history
        $this->post("/monitoring/sync/{$wallet->id}")->assertRedirect('/monitoring');
        $this->assertEquals(1, Transaction::count());
        $tx = Transaction::firstOrFail();
        $this->assertEquals('pending', $tx->status);
        $this->assertEquals(1, $tx->histories()->count());

        // Second sync: updates status without duplicating transaction_hash, adds history
        $this->post("/monitoring/sync/{$wallet->id}")->assertRedirect('/monitoring');
        $this->assertEquals(1, Transaction::count());
        $tx->refresh();
        $this->assertEquals('ok', $tx->status);
        $this->assertEquals(2, $tx->histories()->count());

        // Detail page renders for owner
        $this->get("/transactions/{$txHash}")
            ->assertStatus(200)
            ->assertSee($txHash)
            ->assertSee('Status berubah dari pending menjadi ok');

        // Other user cannot view transaction detail
        $otherUser = User::factory()->create(['role' => 'user']);
        $this->actingAs($otherUser)
            ->get("/transactions/{$txHash}")
            ->assertStatus(403);
    }

    public function test_demo_seeder_is_idempotent_and_marks_demo_data(): void
    {
        $this->seed(\Database\Seeders\DemoDataSeeder::class);
        $this->seed(\Database\Seeders\DemoDataSeeder::class);

        $this->assertDatabaseCount('wallets', 3);
        $this->assertDatabaseCount('transactions', 12);

        $demoUser = User::where('email', 'user@blockchain.local')->firstOrFail();
        $this->actingAs($demoUser);

        $this->get('/dashboard')->assertStatus(200)->assertSee('My Transactions');
        $this->get('/monitoring')->assertStatus(200)->assertSee('DEMO (Simulasi)');
        $this->get('/wallets')->assertStatus(200)->assertSee('Sync (DEMO)');

        // Syncing only DEMO wallets must not call live APIs or pretend success
        Http::fake();
        $this->post('/monitoring/sync')
            ->assertRedirect('/monitoring')
            ->assertSessionHas('error');

        $demoWallet = Wallet::where('name', 'like', '%[DEMO]%')->firstOrFail();
        $this->post("/monitoring/sync/{$demoWallet->id}")
            ->assertRedirect('/monitoring')
            ->assertSessionHas('error');

        Http::assertNothingSent();
    }

    public function test_bnb_explorer_shows_config_notice_without_api_key_and_paginated_history_with_nodereal(): void
    {
        $bnbNetwork = Network::create([
            'nama_network' => 'BNB Smart Chain',
            'simbol' => 'BNB',
            'rpc_url' => 'https://bsc-dataseed.bnbchain.org',
            'status' => true,
        ]);

        $address = '0x8894E0a0c962CB723c1976a4421c95949bE2D4E3';
        $secretKey = 'nodereal-secret-key-xyz';

        Http::fake([
            'bsc-dataseed.bnbchain.org' => function ($request) {
                $method = $request->data()['method'] ?? '';
                if ($method === 'eth_getBalance') {
                    return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0xde0b6b3a7640000'], 200);
                }
                if ($method === 'eth_getTransactionCount') {
                    return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0x5'], 200);
                }

                return Http::response([], 404);
            },
            'bsc-mainnet.nodereal.io/v1/*' => Http::response([
                'jsonrpc' => '2.0',
                'id' => 1,
                'result' => [
                    'pageKey' => 'next-page-key-123',
                    'transfers' => [
                        [
                            'category' => 'external',
                            'blockNum' => '0x2a70bf0',
                            'from' => '0x' . str_repeat('1', 40),
                            'to' => $address,
                            'value' => '0x6f05b59d3b20000', // 0.5 BNB
                            'asset' => 'BNB',
                            'hash' => '0x' . str_repeat('c', 64),
                            'blockTimeStamp' => 1764896400,
                            'gasPrice' => '3000000000',
                            'gasUsed' => '21000',
                            'receiptsStatus' => 1,
                        ],
                    ],
                ],
            ], 200),
        ]);

        // Without API key: shows clear config message, no fake transactions
        config([
            'services.bsc.explorer_api_key' => '',
            'services.ankr.api_key' => '',
        ]);
        $this->get("/explorer/search?network_id={$bnbNetwork->id}&query={$address}")
            ->assertStatus(200)
            ->assertSee('1 BNB')
            ->assertSee('Nonce (Jumlah Transaksi Keluar)')
            ->assertSee('ANKR_API_KEY');

        // With API key: fetches paginated incoming & outgoing transactions from NodeReal MegaNode
        config([
            'services.bsc.explorer_api_url' => 'https://bsc-mainnet.nodereal.io/v1',
            'services.bsc.explorer_api_key' => $secretKey,
        ]);

        $this->get("/explorer/search?network_id={$bnbNetwork->id}&query={$address}")
            ->assertStatus(200)
            ->assertSee('Riwayat Transaksi Terbaru')
            ->assertSee('NodeReal MegaNode API')
            ->assertSeeText('0.5 BNB')
            ->assertSee('44502000')
            ->assertSee('Halaman Berikutnya')
            ->assertSee('next-page-key-123')
            ->assertDontSee($secretKey);
    }

    public function test_bnb_monitoring_sync_handles_nodereal_pagination_rate_limit_and_no_duplicates(): void
    {
        $this->seed(\Database\Seeders\DemoDataSeeder::class);

        $bnbNetwork = Network::where('simbol', 'BNB')->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);

        $actualAddress = '0x8894E0a0c962CB723c1976a4421c95949bE2D4E3';
        $actualWallet = Wallet::create([
            'user_id' => $admin->id,
            'network_id' => $bnbNetwork->id,
            'name' => 'Admin BSC Wallet',
            'address' => $actualAddress,
            'status' => true,
        ]);

        $secretKey = 'nodereal-secret-key-xyz';
        config([
            'services.bsc.explorer_api_url' => 'https://bsc-mainnet.nodereal.io/v1',
            'services.bsc.explorer_api_key' => $secretKey,
        ]);

        $txInHash = '0x' . str_repeat('d', 64);
        $txOutHash = '0x' . str_repeat('e', 64);

        Http::fake([
            'bsc-mainnet.nodereal.io/v1/*' => function ($request) use ($actualAddress, $txInHash, $txOutHash) {
                $params = $request->data()['params'][0] ?? [];
                if (empty($params['pageKey'])) {
                    return Http::response([
                        'jsonrpc' => '2.0',
                        'id' => 1,
                        'result' => [
                            'pageKey' => 'page-key-2',
                            'transfers' => [[
                                'category' => 'external',
                                'blockNum' => '0x2a70c54',
                                'from' => '0x' . str_repeat('9', 40),
                                'to' => $actualAddress,
                                'value' => '0xde0b6b3a7640000', // 1 BNB
                                'asset' => 'BNB',
                                'hash' => $txInHash,
                                'blockTimeStamp' => 1764900000,
                                'gasPrice' => '3000000000',
                                'gasUsed' => '21000',
                                'receiptsStatus' => 1,
                            ]],
                        ],
                    ], 200);
                }

                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => 1,
                    'result' => [
                        'pageKey' => '',
                        'transfers' => [[
                            'category' => '20',
                            'blockNum' => '0x2a70c53',
                            'from' => $actualAddress,
                            'to' => '0x' . str_repeat('8', 40),
                            'value' => '0x3b9aca00', // 1e9 with 6 decimals = 1000
                            'decimal' => '6',
                            'asset' => 'USDT',
                            'hash' => $txOutHash,
                            'blockTimeStamp' => 1764899700,
                            'gasPrice' => '3000000000',
                            'gasUsed' => '45000',
                            'receiptsStatus' => 0,
                        ]],
                    ],
                ], 200);
            },
        ]);

        $this->actingAs($admin);

        // First sync: fetches both pages (external + BEP-20), skips DEMO wallets
        $this->post("/monitoring/sync/{$actualWallet->id}")
            ->assertRedirect('/monitoring')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $actualWallet->id,
            'transaction_hash' => $txInHash,
            'status' => 'ok',
            'block_number' => 44502100,
        ]);
        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $actualWallet->id,
            'transaction_hash' => $txOutHash,
            'status' => 'error',
            'block_number' => 44502099,
        ]);
        $this->assertDatabaseHas('transaction_histories', [
            'description' => 'Transaksi baru [Transfer 20 USDT] ditemukan melalui NodeReal MegaNode API.',
        ]);
        $this->assertEquals(2, $actualWallet->transactions()->count());
        $this->assertEquals(14, Transaction::count()); // 12 DEMO + 2 actual

        // Second sync: no duplicate transactions created
        $this->post("/monitoring/sync/{$actualWallet->id}")
            ->assertRedirect('/monitoring')
            ->assertSessionHas('success');

        $this->assertEquals(2, $actualWallet->transactions()->count());
        $this->assertEquals(14, Transaction::count());
    }

    public function test_bnb_monitoring_sync_handles_nodereal_rate_limit_and_timeout_safely(): void
    {
        $bnbNetwork = Network::create([
            'nama_network' => 'BNB Smart Chain',
            'simbol' => 'BNB',
            'rpc_url' => 'https://bsc-dataseed.bnbchain.org',
            'status' => true,
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $wallet = Wallet::create([
            'user_id' => $admin->id,
            'network_id' => $bnbNetwork->id,
            'name' => 'Admin BSC Wallet',
            'address' => '0x8894E0a0c962CB723c1976a4421c95949bE2D4E3',
            'status' => true,
        ]);

        $secretKey = 'nodereal-secret-key-xyz';
        config([
            'services.bsc.explorer_api_url' => 'https://bsc-mainnet.nodereal.io/v1',
            'services.bsc.explorer_api_key' => $secretKey,
        ]);

        Http::fake([
            'bsc-mainnet.nodereal.io/v1/*' => Http::response(['message' => 'Too Many Requests'], 429),
        ]);

        $this->actingAs($admin);

        $response = $this->post("/monitoring/sync/{$wallet->id}");
        $response->assertRedirect('/monitoring')->assertSessionHas('error');
        $errorMsg = (string) session('error');
        $this->assertStringContainsString('rate limit', strtolower($errorMsg));
        $this->assertStringNotContainsString($secretKey, $errorMsg);
    }

    public function test_multichain_ankr_provider_syncs_polygon_and_handles_pagination_without_duplicates(): void
    {
        $this->seed(\Database\Seeders\MultichainNetworkSeeder::class);
        $this->seed(\Database\Seeders\MultichainNetworkSeeder::class);

        $this->assertDatabaseHas('networks', ['chain_id' => 1, 'provider' => 'blockscout']);
        $this->assertDatabaseHas('networks', ['chain_id' => 56, 'provider' => 'nodereal']);
        $this->assertDatabaseHas('networks', ['chain_id' => 137, 'provider' => 'ankr']);
        $this->assertDatabaseHas('networks', ['chain_id' => 42161, 'provider' => 'ankr']);
        $this->assertDatabaseHas('networks', ['chain_id' => 8453, 'provider' => 'ankr']);
        $this->assertDatabaseHas('networks', ['chain_id' => 43114, 'provider' => 'ankr']);
        $this->assertDatabaseHas('networks', ['chain_id' => 10, 'provider' => 'ankr']);

        $polygon = Network::where('chain_id', 137)->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);
        $walletAddress = '0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045';
        $wallet = Wallet::create([
            'user_id' => $admin->id,
            'network_id' => $polygon->id,
            'name' => 'Polygon Wallet',
            'address' => $walletAddress,
            'status' => true,
        ]);

        $ankrKey = 'ankr-secret-key-abc';
        config([
            'services.ankr.multichain_url' => 'https://rpc.ankr.com/multichain',
            'services.ankr.api_key' => $ankrKey,
        ]);

        $tx1 = '0x' . str_repeat('1', 64);
        $tx2 = '0x' . str_repeat('2', 64);

        Http::fake([
            'rpc.ankr.com/multichain/*' => function ($request) use ($walletAddress, $tx1, $tx2) {
                $params = $request->data()['params'] ?? [];
                $this->assertEquals(['polygon'], $params['blockchain'] ?? []);

                if (empty($params['pageToken'])) {
                    return Http::response([
                        'jsonrpc' => '2.0',
                        'id' => 1,
                        'result' => [
                            'nextPageToken' => 'ankr-page-2',
                            'transactions' => [[
                                'hash' => $tx1,
                                'from' => '0x' . str_repeat('3', 40),
                                'to' => $walletAddress,
                                'value' => '0xde0b6b3a7640000',
                                'blockNumber' => '0x3d09000',
                                'timestamp' => 1764900000,
                                'gasUsed' => '0x5208',
                                'gasPrice' => '0x77359400',
                                'status' => '0x1',
                            ]],
                        ],
                    ], 200);
                }

                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => 1,
                    'result' => [
                        'nextPageToken' => '',
                        'transactions' => [[
                            'hash' => $tx2,
                            'from' => $walletAddress,
                            'to' => '0x' . str_repeat('4', 40),
                            'value' => '0x6f05b59d3b20000',
                            'blockNumber' => '0x3d08fff',
                            'timestamp' => 1764899900,
                            'gasUsed' => '0x5208',
                            'gasPrice' => '0x77359400',
                            'status' => '0x0',
                        ]],
                    ],
                ], 200);
            },
        ]);

        $this->actingAs($admin);

        $this->post("/monitoring/sync/{$wallet->id}")
            ->assertRedirect('/monitoring')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $wallet->id,
            'transaction_hash' => $tx1,
            'status' => 'ok',
        ]);
        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $wallet->id,
            'transaction_hash' => $tx2,
            'status' => 'error',
        ]);
        $this->assertEquals(2, $wallet->transactions()->count());

        // Repeat sync does not duplicate
        $this->post("/monitoring/sync/{$wallet->id}")->assertRedirect('/monitoring');
        $this->assertEquals(2, $wallet->transactions()->count());
    }

    public function test_bnb_uses_ankr_provider_for_explorer_monitoring_and_error_handling_when_ankr_key_is_set(): void
    {
        $this->seed(\Database\Seeders\DemoDataSeeder::class);

        $bnb = Network::where('chain_id', 56)->firstOrFail();
        // Simulate DB state where provider is 'nodereal' but only ANKR_API_KEY is configured
        $bnb->update(['provider' => 'nodereal']);

        $ankrKey = 'ankr-bsc-secret-token-999';
        config([
            'services.bsc.explorer_api_key' => '',
            'services.ankr.multichain_url' => 'https://rpc.ankr.com/multichain',
            'services.ankr.api_key' => $ankrKey,
        ]);

        $address = '0x8894E0a0c962CB723c1976a4421c95949bE2D4E3';
        $txIn = '0x' . str_repeat('a', 64);
        $txOut = '0x' . str_repeat('b', 64);

        Http::fake([
            'bsc-dataseed.bnbchain.org' => function ($request) {
                $method = $request->data()['method'] ?? '';
                if ($method === 'eth_getBalance') {
                    return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0xde0b6b3a7640000'], 200);
                }
                if ($method === 'eth_getTransactionCount') {
                    return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0x7'], 200);
                }

                return Http::response([], 404);
            },
            'rpc.ankr.com/multichain/*' => function ($request) use ($address, $txIn, $txOut) {
                $params = $request->data()['params'] ?? [];
                $this->assertEquals('ankr_getTransactionsByAddress', $request->data()['method'] ?? '');
                $this->assertEquals(['bsc'], $params['blockchain'] ?? []);

                if (empty($params['pageToken'])) {
                    return Http::response([
                        'jsonrpc' => '2.0',
                        'id' => 1,
                        'result' => [
                            'nextPageToken' => 'bsc-page-2',
                            'transactions' => [[
                                'hash' => $txIn,
                                'from' => '0x' . str_repeat('1', 40),
                                'to' => $address,
                                'value' => '0x6f05b59d3b20000', // 0.5 BNB
                                'blockNumber' => '0x2a70c54', // 44502100
                                'timestamp' => '0x69322b60', // hex timestamp
                                'gasUsed' => '0x5208',
                                'gasPrice' => '0xb2d05e00',
                                'status' => '0x1',
                            ]],
                        ],
                    ], 200);
                }

                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => 1,
                    'result' => [
                        'nextPageToken' => '',
                        'transactions' => [[
                            'hash' => $txOut,
                            'from' => $address,
                            'to' => '0x' . str_repeat('2', 40),
                            'value' => '0xde0b6b3a7640000', // 1 BNB
                            'blockNumber' => '0x2a70c53', // 44502099
                            'timestamp' => 1764895000,
                            'gasUsed' => '0x5208',
                            'gasPrice' => '0xb2d05e00',
                            'status' => '0x0',
                        ]],
                    ],
                ], 200);
            },
        ]);

        // Explorer uses AnkrProvider for BNB history + pagination
        $this->get("/explorer/search?network_id={$bnb->id}&query={$address}")
            ->assertStatus(200)
            ->assertSee('Ankr Advanced API')
            ->assertSee('Riwayat Transaksi Terbaru')
            ->assertSeeText('0.5 BNB')
            ->assertSee('44502100')
            ->assertSee('Halaman Berikutnya')
            ->assertSee('bsc-page-2')
            ->assertDontSee($ankrKey);

        // Monitoring sync uses AnkrProvider for actual BNB wallet without mixing DEMO
        $admin = User::factory()->create(['role' => 'admin']);
        $wallet = Wallet::create([
            'user_id' => $admin->id,
            'network_id' => $bnb->id,
            'name' => 'Admin Actual BSC',
            'address' => $address,
            'status' => true,
        ]);

        $this->actingAs($admin)
            ->post("/monitoring/sync/{$wallet->id}")
            ->assertRedirect('/monitoring')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $wallet->id,
            'transaction_hash' => $txIn,
            'status' => 'ok',
        ]);
        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $wallet->id,
            'transaction_hash' => $txOut,
            'status' => 'error',
        ]);
        $this->assertDatabaseHas('transaction_histories', [
            'description' => 'Transaksi baru ditemukan melalui Ankr Advanced API.',
        ]);
        $this->assertEquals(2, $wallet->transactions()->count());
        $this->assertEquals(14, Transaction::count()); // 12 DEMO + 2 actual
    }

    public function test_ankr_api_error_does_not_leak_api_key(): void
    {
        $bnb = Network::create([
            'nama_network' => 'BNB Smart Chain',
            'simbol' => 'BNB',
            'chain_id' => 56,
            'rpc_url' => 'https://bsc-dataseed.bnbchain.org',
            'provider' => 'ankr',
            'status' => true,
        ]);

        $ankrKey = 'ankr-secret-do-not-leak';
        config([
            'services.bsc.explorer_api_key' => '',
            'services.ankr.multichain_url' => 'https://rpc.ankr.com/multichain',
            'services.ankr.api_key' => $ankrKey,
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $wallet = Wallet::create([
            'user_id' => $admin->id,
            'network_id' => $bnb->id,
            'name' => 'Admin BSC',
            'address' => '0x8894E0a0c962CB723c1976a4421c95949bE2D4E3',
            'status' => true,
        ]);

        Http::fake([
            'rpc.ankr.com/multichain/*' => Http::response([
                'jsonrpc' => '2.0',
                'id' => 1,
                'error' => ['code' => -32000, 'message' => "Unauthorized for key {$ankrKey}"],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->post("/monitoring/sync/{$wallet->id}")
            ->assertRedirect('/monitoring')
            ->assertSessionHas('error');

        $errorMsg = (string) session('error');
        $this->assertStringContainsString('Ankr Advanced API Error', $errorMsg);
        $this->assertStringNotContainsString($ankrKey, $errorMsg);
    }

    public function test_blockscout_null_coin_balance_displays_zero_eth_instead_of_unavailable(): void
    {
        $ethNetwork = Network::create([
            'nama_network' => 'Ethereum Mainnet',
            'simbol' => 'ETH',
            'chain_id' => 1,
            'rpc_url' => 'https://eth.blockscout.com/api/v2',
            'provider' => 'blockscout',
            'status' => true,
        ]);

        $unusedAddress = '0x7a9b3c4d5e6f7a8b9c0d1e2f3a4b5c6d7e8f9a0b';

        Http::fake([
            "eth.blockscout.com/api/v2/addresses/{$unusedAddress}" => Http::response([
                'hash' => $unusedAddress,
                'coin_balance' => null,
                'block_number_balance_updated_at' => null,
            ], 200),
            "eth.blockscout.com/api/v2/addresses/{$unusedAddress}/counters" => Http::response([
                'transactions_count' => '0',
            ], 200),
            "eth.blockscout.com/api/v2/addresses/{$unusedAddress}/transactions" => Http::response([
                'items' => [],
            ], 200),
        ]);

        $this->get("/explorer/search?network_id={$ethNetwork->id}&query={$unusedAddress}")
            ->assertStatus(200)
            ->assertSee('0 ETH')
            ->assertSee('(0 Wei)')
            ->assertDontSee('Tidak tersedia');
    }

    public function test_http_401_403_404_errors_are_distinguished_on_polygon_explorer(): void
    {
        $polygon = Network::create([
            'nama_network' => 'Polygon PoS',
            'simbol' => 'POL',
            'chain_id' => 137,
            'rpc_url' => 'https://polygon-bor-rpc.publicnode.com',
            'provider' => 'ankr',
            'status' => true,
        ]);

        $address = '0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045';

        Http::fake([
            'polygon-bor-rpc.publicnode.com' => Http::sequence()
                ->push(['error' => 'Unauthorized'], 401)
                ->push(['error' => 'Forbidden'], 403)
                ->push(['error' => 'Not Found'], 404),
        ]);

        $this->from('/explorer')->get("/explorer/search?network_id={$polygon->id}&query={$address}")
            ->assertRedirect('/explorer')
            ->assertSessionHasErrors('query');
        $this->assertStringContainsString('401', session('errors')->first('query'));

        $this->from('/explorer')->get("/explorer/search?network_id={$polygon->id}&query={$address}")
            ->assertRedirect('/explorer')
            ->assertSessionHasErrors('query');
        $this->assertStringContainsString('403', session('errors')->first('query'));

        $this->from('/explorer')->get("/explorer/search?network_id={$polygon->id}&query={$address}")
            ->assertRedirect('/explorer')
            ->assertSessionHasErrors('query');
        $this->assertStringContainsString('404', session('errors')->first('query'));
    }

    public function test_phase_0_chain_family_validation_and_decimals_formatting(): void
    {
        $this->assertTrue(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress('0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045', 'evm'));
        $this->assertFalse(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress('not-an-address', 'evm'));
        $this->assertFalse(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress('0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045', 'bitcoin'));

        $this->assertTrue(\App\Services\Blockchain\ChainFamilyValidator::isValidTransactionId('0x' . str_repeat('a', 64), 'evm'));
        $this->assertFalse(\App\Services\Blockchain\ChainFamilyValidator::isValidTransactionId('0x1234', 'evm'));

        $this->assertEquals('1.5', \App\Services\BlockscoutService::formatUnits('150000000', 8, 6));
        $this->assertEquals('2.5', \App\Services\BlockscoutService::formatUnits('2500000000', 9, 6));
        $this->assertEquals('1', \App\Services\BlockscoutService::formatUnits('1000000', 6, 6));

        $network = Network::create([
            'nama_network' => 'Test EVM',
            'simbol' => 'ETH',
            'rpc_url' => 'https://eth.blockscout.com/api/v2',
            'status' => true,
        ]);

        $network->refresh();
        $this->assertEquals('evm', $network->chain_family);
        $this->assertEquals(18, $network->decimals);

        $user = User::factory()->create(['role' => 'user']);
        $this->actingAs($user)
            ->from('/wallets/create')
            ->post('/wallets', [
                'name' => 'Invalid Wallet',
                'network_id' => $network->id,
                'address' => 'invalid-address',
            ])
            ->assertRedirect('/wallets/create')
            ->assertSessionHasErrors('address');
    }

    public function test_stellar_address_validation_explorer_monitoring_pagination_and_errors(): void
    {
        $stellar = Network::create([
            'nama_network' => 'Stellar Mainnet',
            'simbol' => 'XLM',
            'chain_family' => 'stellar',
            'chain_id' => null,
            'decimals' => 7,
            'rpc_url' => 'https://horizon.stellar.org',
            'indexer_url' => 'https://horizon.stellar.org',
            'provider' => 'stellar',
            'status' => true,
        ]);

        $validAddr = 'GAAZI4TCR3TY5OJHCTJC2A4QSY6CJWJH5IAJTGKIN2ER7LBNVKOCCWN7';
        $validTxHash = str_repeat('a1b2c3d4', 8); // 64 hex chars without 0x
        $txHash2 = str_repeat('e5f60718', 8);

        // 1. Address & TxHash validation
        $this->assertTrue(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress($validAddr, 'stellar'));
        $this->assertFalse(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress('0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045', 'stellar'));
        $this->assertFalse(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress('GBAD', 'stellar'));
        $this->assertFalse(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress('X' . substr($validAddr, 1), 'stellar'));
        $this->assertFalse(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress($validAddr . 'A', 'stellar'));
        $this->assertTrue(\App\Services\Blockchain\ChainFamilyValidator::isValidTransactionId($validTxHash, 'stellar'));
        $this->assertFalse(\App\Services\Blockchain\ChainFamilyValidator::isValidTransactionId('0x' . $validTxHash, 'stellar'));

        $user = User::factory()->create(['role' => 'user']);
        $this->actingAs($user)
            ->from('/wallets/create')
            ->post('/wallets', [
                'name' => 'Bad Stellar',
                'network_id' => $stellar->id,
                'address' => '0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045',
            ])
            ->assertRedirect('/wallets/create')
            ->assertSessionHasErrors('address');

        $receiverAddr = 'GB7TAYRUZGE6TVT7NHP5SMIZRNQA6PLM423EYISAOAP3MKYIQMVYP2JO';
        $nonPaymentTxHash = str_repeat('b2c3d4e5', 8);

        // 2. Explorer address balance + /payments merge (XLM + non-native token + multi-op + non-payment) + cursor pagination
        Http::fake([
            "horizon.stellar.org/accounts/{$validAddr}" => Http::response([
                'account_id' => $validAddr,
                'sequence' => '123456',
                'balances' => [
                    ['balance' => '109.9558737', 'asset_type' => 'native'],
                ],
            ], 200),
            "horizon.stellar.org/accounts/{$validAddr}/payments*" => Http::response([
                '_embedded' => [
                    'records' => [
                        [
                            'type' => 'payment',
                            'transaction_hash' => $validTxHash,
                            'from' => $validAddr,
                            'to' => $receiverAddr,
                            'asset_type' => 'native',
                            'amount' => '25.5000000',
                            'created_at' => '2026-12-05T01:00:00Z',
                        ],
                        [
                            'type' => 'payment',
                            'transaction_hash' => $validTxHash,
                            'from' => $validAddr,
                            'to' => $receiverAddr,
                            'asset_type' => 'credit_alphanum4',
                            'asset_code' => 'USDC',
                            'amount' => '100.0000000',
                            'created_at' => '2026-12-05T01:00:00Z',
                        ],
                    ],
                ],
            ], 200),
            "horizon.stellar.org/accounts/{$validAddr}/transactions*" => function ($request) use ($validAddr, $validTxHash, $nonPaymentTxHash, $txHash2) {
                $cursor = $request->data()['cursor'] ?? null;
                if (!$cursor) {
                    return Http::response([
                        '_links' => [
                            'next' => ['href' => "https://horizon.stellar.org/accounts/{$validAddr}/transactions?cursor=cursor-page-2&limit=10&order=desc"],
                        ],
                        '_embedded' => [
                            'records' => [
                                [
                                    'hash' => $validTxHash,
                                    'successful' => true,
                                    'ledger' => 54000100,
                                    'created_at' => '2026-12-05T01:00:00Z',
                                    'source_account' => $validAddr,
                                    'fee_charged' => '100',
                                    'operation_count' => 2,
                                ],
                                [
                                    'hash' => $nonPaymentTxHash,
                                    'successful' => true,
                                    'ledger' => 54000098,
                                    'created_at' => '2026-12-05T00:50:00Z',
                                    'source_account' => $validAddr,
                                    'fee_charged' => '100',
                                    'operation_count' => 1,
                                ],
                            ],
                        ],
                    ], 200);
                }

                return Http::response([
                    '_links' => ['next' => ['href' => '']],
                    '_embedded' => [
                        'records' => [[
                            'hash' => $txHash2,
                            'successful' => false,
                            'ledger' => 54000099,
                            'created_at' => '2026-12-05T00:55:00Z',
                            'source_account' => $validAddr,
                            'fee_charged' => '200',
                            'operation_count' => 1,
                        ]],
                    ],
                ], 200);
            },
            "horizon.stellar.org/transactions/{$validTxHash}" => Http::response([
                'hash' => $validTxHash,
                'successful' => true,
                'ledger' => 54000100,
                'created_at' => '2026-12-05T01:00:00Z',
                'source_account' => $validAddr,
                'operation_count' => 2,
            ], 200),
        ]);

        $this->get("/explorer/search?network_id={$stellar->id}&query={$validAddr}")
            ->assertStatus(200)
            ->assertSee('109.9558737 XLM')
            ->assertSee('Stroops')
            ->assertSee('Sequence Number')
            ->assertSee('123456')
            ->assertSee('Stellar Horizon API')
            ->assertSeeText('25.5 XLM')
            ->assertSeeText('100 USDC')
            ->assertSee('Token')
            ->assertSee('cursor=cursor-page-2');

        $this->get("/explorer/search?network_id={$stellar->id}&query={$validTxHash}")
            ->assertStatus(200)
            ->assertSee('Transaction Summary')
            ->assertSee('54000100');

        // 3. Wallet creation + Monitoring sync across pages without duplicates
        $this->actingAs($user)
            ->post('/wallets', [
                'name' => 'Stellar Wallet',
                'network_id' => $stellar->id,
                'address' => $validAddr,
                'status' => '1',
            ])
            ->assertRedirect('/wallets');

        $wallet = Wallet::where('address', $validAddr)->firstOrFail();

        $this->post("/monitoring/sync/{$wallet->id}")
            ->assertRedirect('/monitoring')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $wallet->id,
            'transaction_hash' => $validTxHash,
            'status' => 'ok',
            'value' => '25.500000000000000000',
            'block_number' => 54000100,
        ]);
        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $wallet->id,
            'transaction_hash' => $nonPaymentTxHash,
            'status' => 'ok',
            'value' => '0.000000000000000000',
            'block_number' => 54000098,
        ]);
        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $wallet->id,
            'transaction_hash' => $txHash2,
            'status' => 'error',
            'block_number' => 54000099,
        ]);
        $this->assertDatabaseHas('transaction_histories', [
            'description' => "[Operasi USDC: 100 dari {$validAddr} ke {$receiverAddr}]",
        ]);
        $this->assertEquals(3, $wallet->transactions()->count());
    }

    public function test_stellar_error_handling_404_and_429(): void
    {
        $stellar = Network::create([
            'nama_network' => 'Stellar Mainnet',
            'simbol' => 'XLM',
            'chain_family' => 'stellar',
            'decimals' => 7,
            'rpc_url' => 'https://horizon.stellar.org',
            'indexer_url' => 'https://horizon.stellar.org',
            'provider' => 'stellar',
            'status' => true,
        ]);

        $validAddr = 'GAAZI4TCR3TY5OJHCTJC2A4QSY6CJWJH5IAJTGKIN2ER7LBNVKOCCWN7';
        $missingTx = str_repeat('f1e2d3c4', 8);

        Http::fake([
            "horizon.stellar.org/accounts/{$validAddr}" => Http::response(['status' => 404], 404),
            "horizon.stellar.org/transactions/{$missingTx}" => Http::response(['status' => 404], 404),
            'horizon.stellar.org/accounts/*' => Http::response(['status' => 429], 429),
        ]);

        $this->from('/explorer')->get("/explorer/search?network_id={$stellar->id}&query={$validAddr}")
            ->assertRedirect('/explorer')
            ->assertSessionHasErrors('query');
        $this->assertStringContainsString('tidak ditemukan', strtolower(session('errors')->first('query')));

        $this->from('/explorer')->get("/explorer/search?network_id={$stellar->id}&query={$missingTx}")
            ->assertRedirect('/explorer')
            ->assertSessionHasErrors('query');
        $this->assertStringContainsString('transaksi stellar tidak ditemukan', strtolower(session('errors')->first('query')));
    }

    public function test_bitcoin_validation_explorer_utxo_pagination_monitoring_and_errors(): void
    {
        $btc = Network::create([
            'nama_network' => 'Bitcoin Mainnet',
            'simbol' => 'BTC',
            'chain_family' => 'bitcoin',
            'chain_id' => null,
            'decimals' => 8,
            'rpc_url' => 'https://blockstream.info/api',
            'indexer_url' => 'https://blockstream.info/api',
            'provider' => 'bitcoin',
            'status' => true,
        ]);

        // 1. Validate Legacy (1...), P2SH (3...), SegWit (bc1q...), Taproot (bc1p...), and invalid/EVM
        $legacy = '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa';
        $p2sh = '3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy';
        $segwit = 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq';
        $taproot = 'bc1p5d7rjq7g6rdk2yhzks9smlaqtedr4dekq08ge8ztwac72sfr9rusxg3297';

        $this->assertTrue(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress($legacy, 'bitcoin'));
        $this->assertTrue(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress($p2sh, 'bitcoin'));
        $this->assertTrue(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress($segwit, 'bitcoin'));
        $this->assertTrue(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress($taproot, 'bitcoin'));
        $this->assertFalse(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress('0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045', 'bitcoin'));

        $txid1 = str_repeat('1a2b3c4d', 8);
        $txid2 = str_repeat('5e6f7a8b', 8);
        $this->assertTrue(\App\Services\Blockchain\ChainFamilyValidator::isValidTransactionId($txid1, 'bitcoin'));
        $this->assertFalse(\App\Services\Blockchain\ChainFamilyValidator::isValidTransactionId('0x' . $txid1, 'bitcoin'));

        $user = User::factory()->create(['role' => 'user']);
        $this->actingAs($user)
            ->from('/wallets/create')
            ->post('/wallets', [
                'name' => 'Bad BTC',
                'network_id' => $btc->id,
                'address' => '0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045',
            ])
            ->assertRedirect('/wallets/create')
            ->assertSessionHasErrors('address');

        // 2. Explorer: confirmed/unconfirmed balance, total received/sent, UTXO multi-in/out, last_seen_txid pagination
        Http::fake([
            "blockstream.info/api/address/{$segwit}" => Http::response([
                'address' => $segwit,
                'chain_stats' => [
                    'funded_txo_sum' => 250000000, // 2.5 BTC
                    'spent_txo_sum' => 100000000,  // 1.0 BTC
                    'tx_count' => 12,
                ],
                'mempool_stats' => [
                    'funded_txo_sum' => 50000000,  // 0.5 BTC unconfirmed
                    'spent_txo_sum' => 0,
                    'tx_count' => 1,
                ],
            ], 200),
            "blockstream.info/api/address/{$segwit}/txs/chain/{$txid1}" => Http::response([
                [
                    'txid' => $txid2,
                    'fee' => 1500,
                    'status' => ['confirmed' => true, 'block_height' => 870000, 'block_time' => 1764890000],
                    'vin' => [
                        ['prevout' => ['scriptpubkey_address' => $legacy, 'value' => 50000000]],
                    ],
                    'vout' => [
                        ['scriptpubkey_address' => $segwit, 'value' => 49998500],
                    ],
                ],
            ], 200),
            "blockstream.info/api/address/{$segwit}/txs" => Http::response(
                array_map(fn ($i) => [
                    'txid' => $i === 9 ? $txid1 : str_pad(dechex($i + 1), 64, '0', STR_PAD_LEFT),
                    'fee' => 2500,
                    'status' => ['confirmed' => $i !== 0, 'block_height' => $i === 0 ? null : 870001 + $i, 'block_time' => 1764900000],
                    'vin' => [
                        ['prevout' => ['scriptpubkey_address' => $segwit, 'value' => 100000000]],
                        ['prevout' => ['scriptpubkey_address' => $p2sh, 'value' => 50000000]],
                    ],
                    'vout' => [
                        ['scriptpubkey_address' => $taproot, 'value' => 75000000],
                        ['scriptpubkey_address' => $segwit, 'value' => 74997500],
                    ],
                ], range(0, 24)),
                200
            ),
            "blockstream.info/api/tx/{$txid1}" => Http::response([
                'txid' => $txid1,
                'fee' => 2500,
                'status' => ['confirmed' => true, 'block_height' => 870025, 'block_time' => 1764900000],
                'vin' => [
                    ['prevout' => ['scriptpubkey_address' => $segwit, 'value' => 100000000]],
                ],
                'vout' => [
                    ['scriptpubkey_address' => $taproot, 'value' => 99997500],
                ],
            ], 200),
        ]);

        $this->get("/explorer/search?network_id={$btc->id}&query={$segwit}")
            ->assertStatus(200)
            ->assertSee('1.5 BTC')
            ->assertSee('150000000 Satoshis')
            ->assertSee('0.5 BTC')
            ->assertSee('3 BTC')
            ->assertSee('1 BTC')
            ->assertSee('UTXO: 2 input')
            ->assertSee('2 output')
            ->assertSee("cursor={$txid1}");

        // Page 2 using last_seen_txid cursor
        $this->get("/explorer/search?network_id={$btc->id}&query={$segwit}&cursor={$txid1}")
            ->assertStatus(200)
            ->assertSee('870000');

        $this->get("/explorer/search?network_id={$btc->id}&query={$txid1}")
            ->assertStatus(200)
            ->assertSee('Transaction Summary')
            ->assertSee('870025');

        // 3. Wallet creation + Monitoring sync (stores BTC 8 decimals + UTXO metadata)
        $this->actingAs($user)
            ->post('/wallets', [
                'name' => 'BTC SegWit Wallet',
                'network_id' => $btc->id,
                'address' => $segwit,
                'status' => '1',
            ])
            ->assertRedirect('/wallets');

        $wallet = Wallet::where('address', $segwit)->firstOrFail();

        $this->post("/monitoring/sync/{$wallet->id}")
            ->assertRedirect('/monitoring')
            ->assertSessionHas('success');

        $this->assertEquals(15, $wallet->transactions()->count());
        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $wallet->id,
            'status' => 'pending',
            'value' => '0.750000000000000000',
            'gas_fee' => '0.000025000000000000',
        ]);
        $this->assertTrue(
            \App\Models\TransactionHistory::where('description', 'like', '%UTXO: 2 input%')->exists()
        );
    }

    public function test_bitcoin_error_handling_404_and_429(): void
    {
        $btc = Network::create([
            'nama_network' => 'Bitcoin Mainnet',
            'simbol' => 'BTC',
            'chain_family' => 'bitcoin',
            'decimals' => 8,
            'rpc_url' => 'https://blockstream.info/api',
            'indexer_url' => 'https://blockstream.info/api',
            'provider' => 'bitcoin',
            'status' => true,
        ]);

        $segwit = 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq';
        $missingTx = str_repeat('00112233', 8);

        Http::fake([
            "blockstream.info/api/address/{$segwit}" => Http::response('Not found', 404),
            "blockstream.info/api/tx/{$missingTx}" => Http::response('Too many requests', 429),
        ]);

        $this->from('/explorer')->get("/explorer/search?network_id={$btc->id}&query={$segwit}")
            ->assertRedirect('/explorer')
            ->assertSessionHasErrors('query');
        $this->assertStringContainsString('tidak ditemukan', strtolower(session('errors')->first('query')));

        $this->from('/explorer')->get("/explorer/search?network_id={$btc->id}&query={$missingTx}")
            ->assertRedirect('/explorer')
            ->assertSessionHasErrors('query');
        $this->assertStringContainsString('rate limit', strtolower(session('errors')->first('query')));
    }

    public function test_tron_validation_explorer_trx_trc20_pagination_monitoring_and_errors(): void
    {
        $tron = Network::create([
            'nama_network' => 'TRON Mainnet',
            'simbol' => 'TRX',
            'chain_family' => 'tron',
            'chain_id' => null,
            'decimals' => 6,
            'rpc_url' => 'https://api.trongrid.io',
            'indexer_url' => 'https://api.trongrid.io',
            'provider' => 'tron',
            'status' => true,
        ]);

        $tronAddr = 'TLa2f6VPqDgRE67v1736s7bJ8Ray5wYjU7';
        $receiverAddr = 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t';
        $txIdTrx = str_repeat('a1b2c3d4', 8);
        $txIdTrc20 = str_repeat('e5f60718', 8);
        $txIdPage2 = str_repeat('99887766', 8);

        // 1. Validate Base58Check T... (34 chars) and reject EVM
        $this->assertTrue(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress($tronAddr, 'tron'));
        $this->assertFalse(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress('0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045', 'tron'));
        $this->assertFalse(\App\Services\Blockchain\ChainFamilyValidator::isValidAddress('TBAD', 'tron'));
        $this->assertTrue(\App\Services\Blockchain\ChainFamilyValidator::isValidTransactionId($txIdTrx, 'tron'));
        $this->assertFalse(\App\Services\Blockchain\ChainFamilyValidator::isValidTransactionId('0x' . $txIdTrx, 'tron'));

        $user = User::factory()->create(['role' => 'user']);
        $this->actingAs($user)
            ->from('/wallets/create')
            ->post('/wallets', [
                'name' => 'Bad TRON',
                'network_id' => $tron->id,
                'address' => '0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045',
            ])
            ->assertRedirect('/wallets/create')
            ->assertSessionHasErrors('address');

        // 2. Explorer: TRX balance (Sun -> 6 dec), Bandwidth/Energy, TRX + TRC-20, fingerprint pagination, tx detail
        Http::fake([
            "api.trongrid.io/v1/accounts/{$tronAddr}" => Http::response([
                'data' => [[
                    'address' => $tronAddr,
                    'balance' => 14494935477, // 14494.935477 TRX
                    'trc20' => [],
                ]],
            ], 200),
            'api.trongrid.io/wallet/getaccountresource' => Http::response([
                'freeNetLimit' => 600,
                'freeNetUsed' => 100,
                'NetLimit' => 1000,
                'NetUsed' => 200,
                'EnergyLimit' => 50000,
                'EnergyUsed' => 10000,
            ], 200),
            "api.trongrid.io/v1/accounts/{$tronAddr}/transactions/trc20*" => Http::response([
                'data' => [[
                    'transaction_id' => $txIdTrc20,
                    'from' => $tronAddr,
                    'to' => $receiverAddr,
                    'value' => '250500000', // 250.5 USDT
                    'block_timestamp' => 1764900000000,
                    'token_info' => [
                        'symbol' => 'USDT',
                        'decimals' => 6,
                    ],
                ]],
            ], 200),
            "api.trongrid.io/v1/accounts/{$tronAddr}/transactions*" => function ($request) use ($tronAddr, $receiverAddr, $txIdTrx, $txIdTrc20, $txIdPage2) {
                $fp = $request->data()['fingerprint'] ?? null;
                if (!$fp) {
                    return Http::response([
                        'meta' => ['fingerprint' => 'tron-fp-2', 'page_size' => 2],
                        'data' => [
                            [
                                'txID' => $txIdTrx,
                                'blockNumber' => 67500100,
                                'block_timestamp' => 1764900100000,
                                'net_fee' => 100000, // 0.1 TRX
                                'energy_fee' => 0,
                                'ret' => [['contractRet' => 'SUCCESS']],
                                'raw_data' => [
                                    'contract' => [[
                                        'type' => 'TransferContract',
                                        'parameter' => [
                                            'value' => [
                                                'owner_address' => $tronAddr,
                                                'to_address' => $receiverAddr,
                                                'amount' => 5000000, // 5 TRX
                                            ],
                                        ],
                                    ]],
                                ],
                            ],
                            [
                                'txID' => $txIdTrc20,
                                'blockNumber' => 67500099,
                                'block_timestamp' => 1764900000000,
                                'net_fee' => 0,
                                'energy_fee' => 4200000, // 4.2 TRX
                                'ret' => [['contractRet' => 'SUCCESS']],
                                'raw_data' => [
                                    'contract' => [[
                                        'type' => 'TriggerSmartContract',
                                        'parameter' => [
                                            'value' => [
                                                'owner_address' => $tronAddr,
                                                'contract_address' => $receiverAddr,
                                            ],
                                        ],
                                    ]],
                                ],
                            ],
                        ],
                    ], 200);
                }

                return Http::response([
                    'meta' => ['fingerprint' => '', 'page_size' => 1],
                    'data' => [[
                        'txID' => $txIdPage2,
                        'blockNumber' => 67500090,
                        'block_timestamp' => 1764899000000,
                        'ret' => [['contractRet' => 'REVERT']],
                        'raw_data' => [
                            'contract' => [[
                                'type' => 'TriggerSmartContract',
                                'parameter' => [
                                    'value' => ['owner_address' => $tronAddr, 'contract_address' => $receiverAddr],
                                ],
                            ]],
                        ],
                    ]],
                ], 200);
            },
            'api.trongrid.io/wallet/gettransactionbyid' => Http::response([
                'txID' => $txIdTrx,
                'ret' => [['contractRet' => 'SUCCESS']],
                'raw_data' => [
                    'timestamp' => 1764900100000,
                    'contract' => [[
                        'type' => 'TransferContract',
                        'parameter' => ['value' => ['owner_address' => $tronAddr, 'to_address' => $receiverAddr, 'amount' => 5000000]],
                    ]],
                ],
            ], 200),
            'api.trongrid.io/wallet/gettransactioninfobyid' => Http::response([
                'blockNumber' => 67500100,
                'blockTimeStamp' => 1764900100000,
                'fee' => 100000,
            ], 200),
        ]);

        $this->get("/explorer/search?network_id={$tron->id}&query={$tronAddr}")
            ->assertStatus(200)
            ->assertSee('14494.935477 TRX')
            ->assertSee('14494935477 Sun')
            ->assertSee('Bandwidth Tersedia: 1300')
            ->assertSee('Energy Tersedia: 40000')
            ->assertSeeText('5 TRX')
            ->assertSeeText('250.5 USDT')
            ->assertSee('Token')
            ->assertSee('cursor=tron-fp-2');

        $this->get("/explorer/search?network_id={$tron->id}&query={$tronAddr}&cursor=tron-fp-2")
            ->assertStatus(200)
            ->assertSee('67500090');

        $this->get("/explorer/search?network_id={$tron->id}&query={$txIdTrx}")
            ->assertStatus(200)
            ->assertSee('Transaction Summary')
            ->assertSee('67500100');

        // 3. Wallet creation + Monitoring sync (TRX + TRC-20 stored without duplicates)
        $this->actingAs($user)
            ->post('/wallets', [
                'name' => 'TRON Wallet',
                'network_id' => $tron->id,
                'address' => $tronAddr,
                'status' => '1',
            ])
            ->assertRedirect('/wallets');

        $wallet = Wallet::where('address', $tronAddr)->firstOrFail();

        $this->post("/monitoring/sync/{$wallet->id}")
            ->assertRedirect('/monitoring')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $wallet->id,
            'transaction_hash' => $txIdTrx,
            'status' => 'ok',
            'value' => '5.000000000000000000',
            'gas_fee' => '0.100000000000000000',
        ]);
        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $wallet->id,
            'transaction_hash' => $txIdTrc20,
            'status' => 'ok',
            'value' => '0.000000000000000000',
            'gas_fee' => '4.200000000000000000',
        ]);
        $this->assertDatabaseHas('transaction_histories', [
            'description' => 'Transaksi baru [Token USDT: 250.5] ditemukan melalui TronGrid API.',
        ]);
        $this->assertEquals(3, $wallet->transactions()->count());
    }

    public function test_tron_error_handling_not_found_and_429(): void
    {
        $tron = Network::create([
            'nama_network' => 'TRON Mainnet',
            'simbol' => 'TRX',
            'chain_family' => 'tron',
            'decimals' => 6,
            'rpc_url' => 'https://api.trongrid.io',
            'indexer_url' => 'https://api.trongrid.io',
            'provider' => 'tron',
            'status' => true,
        ]);

        $tronAddr = 'TLa2f6VPqDgRE67v1736s7bJ8Ray5wYjU7';
        $missingTx = str_repeat('00112233', 8);

        Http::fake([
            "api.trongrid.io/v1/accounts/{$tronAddr}" => Http::response(['data' => []], 200),
            'api.trongrid.io/wallet/gettransactionbyid' => Http::response(['error' => 'Rate limited'], 429),
        ]);

        $this->from('/explorer')->get("/explorer/search?network_id={$tron->id}&query={$tronAddr}")
            ->assertRedirect('/explorer')
            ->assertSessionHasErrors('query');
        $this->assertStringContainsString('tidak ditemukan', strtolower(session('errors')->first('query')));

        $this->from('/explorer')->get("/explorer/search?network_id={$tron->id}&query={$missingTx}")
            ->assertRedirect('/explorer')
            ->assertSessionHasErrors('query');
        $this->assertStringContainsString('rate limit', strtolower(session('errors')->first('query')));
    }

    public function test_multichain_dashboard_displays_live_and_unavailable_networks_filters_and_block_search(): void
    {
        $eth = Network::create([
            'nama_network' => 'Ethereum Mainnet',
            'simbol' => 'ETH',
            'chain_family' => 'evm',
            'chain_id' => 1,
            'decimals' => 18,
            'rpc_url' => 'https://eth.blockscout.com/api/v2',
            'provider' => 'blockscout',
            'status' => true,
        ]);

        $bnb = Network::create([
            'nama_network' => 'BNB Smart Chain',
            'simbol' => 'BNB',
            'chain_family' => 'evm',
            'chain_id' => 56,
            'decimals' => 18,
            'rpc_url' => 'https://bsc-dataseed.bnbchain.org',
            'provider' => 'ankr',
            'status' => true,
        ]);

        $offlinePoly = Network::create([
            'nama_network' => 'Polygon PoS',
            'simbol' => 'POL',
            'chain_family' => 'evm',
            'chain_id' => 137,
            'decimals' => 18,
            'rpc_url' => 'https://polygon-bor-rpc.publicnode.com',
            'provider' => 'ankr',
            'status' => true,
        ]);

        Http::fake([
            'eth.blockscout.com/api/v2/blocks?type=block' => Http::response([
                'items' => [['height' => 21000555, 'timestamp' => '2026-12-05T05:00:00Z', 'tx_count' => 120]],
            ], 200),
            'eth.blockscout.com/api/v2/stats' => Http::response([
                'gas_prices' => ['average' => 12.34],
            ], 200),
            'eth.blockscout.com/api/v2/blocks/21000555' => Http::response([
                'height' => 21000555,
                'hash' => '0x' . str_repeat('a', 64),
                'timestamp' => '2026-12-05T05:00:00Z',
                'tx_count' => 120,
                'gas_used' => '15000000',
            ], 200),
            'bsc-dataseed.bnbchain.org' => function ($request) {
                $method = $request->data()['method'] ?? '';
                if ($method === 'eth_getBlockByNumber') {
                    return Http::response([
                        'jsonrpc' => '2.0',
                        'id' => 1,
                        'result' => [
                            'number' => '0x2a70c54', // 44502100
                            'hash' => '0x' . str_repeat('b', 64),
                            'timestamp' => '0x69322b60',
                            'transactions' => ['0x1', '0x2', '0x3'],
                            'gasUsed' => '0x5208',
                        ],
                    ], 200);
                }
                if ($method === 'eth_gasPrice') {
                    return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0xb2d05e00'], 200); // 3 Gwei
                }

                return Http::response([], 404);
            },
            'polygon-bor-rpc.publicnode.com' => Http::response(['error' => 'Down'], 503),
        ]);

        $this->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('Multi-Chain Blockchain Explorer')
            ->assertSee('Dashboard Monitoring')
            ->assertSee('Ethereum Mainnet')
            ->assertSee('21,000,555')
            ->assertSee('12.34 Gwei')
            ->assertSee('BNB Smart Chain')
            ->assertSee('44,502,100')
            ->assertSee('3 Gwei')
            ->assertSee('Live')
            ->assertSee('Unavailable');

        // Filter Latest Blocks by BNB network only
        $this->get("/dashboard?block_network_id={$bnb->id}")
            ->assertStatus(200)
            ->assertSee('44,502,100');

        // Block Number search in Explorer
        $this->get("/explorer/search?network_id={$eth->id}&query=21000555")
            ->assertStatus(200)
            ->assertSee('Block Summary')
            ->assertSee('21000555')
            ->assertSee('120');

        $this->get("/explorer/search?network_id={$bnb->id}&query=44502100")
            ->assertStatus(200)
            ->assertSee('Block Summary')
            ->assertSee('44502100');
    }

    public function test_dashboard_statistics_are_scoped_by_role_guest_user_and_admin(): void
    {
        $bnb = Network::create([
            'nama_network' => 'BNB Smart Chain',
            'simbol' => 'BNB',
            'chain_family' => 'evm',
            'chain_id' => 56,
            'decimals' => 18,
            'rpc_url' => 'https://bsc-dataseed.bnbchain.org',
            'provider' => 'ankr',
            'status' => true,
        ]);

        Http::fake([
            'bsc-dataseed.bnbchain.org' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => null], 200),
        ]);

        $user1 = User::factory()->create(['role' => 'user']);
        $user2 = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);

        $w1 = Wallet::create([
            'user_id' => $user1->id,
            'network_id' => $bnb->id,
            'name' => 'User1 Wallet',
            'address' => '0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045',
            'status' => true,
        ]);

        $w2 = Wallet::create([
            'user_id' => $user2->id,
            'network_id' => $bnb->id,
            'name' => 'User2 Wallet',
            'address' => '0x8894E0a0c962CB723c1976a4421c95949bE2D4E3',
            'status' => true,
        ]);

        Transaction::create([
            'wallet_id' => $w1->id,
            'transaction_hash' => '0x' . str_repeat('1', 64),
            'from_address' => $w1->address,
            'to_address' => $w2->address,
            'value' => '1',
            'status' => 'ok',
        ]);

        Transaction::create([
            'wallet_id' => $w2->id,
            'transaction_hash' => '0x' . str_repeat('2', 64),
            'from_address' => $w2->address,
            'to_address' => $w1->address,
            'value' => '2',
            'status' => 'ok',
        ]);

        Transaction::create([
            'wallet_id' => $w2->id,
            'transaction_hash' => '0x' . str_repeat('3', 64),
            'from_address' => $w2->address,
            'to_address' => $w1->address,
            'value' => '3',
            'status' => 'error',
        ]);

        // 1. Guest: only network stats, no internal DB transaction/wallet stats
        $guestRes = $this->get('/dashboard');
        $guestRes->assertStatus(200)
            ->assertSee('Supported Networks')
            ->assertSee('Active Networks')
            ->assertSee('Network Overview')
            ->assertSee('Latest Blocks')
            ->assertSee('Latest Transactions')
            ->assertDontSee('Transactions (DB)')
            ->assertDontSee('Wallets Monitored')
            ->assertDontSee('My Transactions')
            ->assertDontSee('My Wallets')
            ->assertDontSee('Total Transactions')
            ->assertDontSee('Total Wallets')
            ->assertDontSee('Total Users')
            ->assertViewHas('totalWallets', null)
            ->assertViewHas('totalTransactions', null)
            ->assertViewHas('totalUsers', null);

        // 2. User 1: only sees own wallet (1) and own transaction (1)
        $userRes = $this->actingAs($user1)->get('/dashboard');
        $userRes->assertStatus(200)
            ->assertSee('My Transactions')
            ->assertSee('My Wallets')
            ->assertDontSee('Total Users')
            ->assertViewHas('totalWallets', 1)
            ->assertViewHas('totalTransactions', 1)
            ->assertViewHas('totalUsers', null);

        // 3. Admin: sees aggregate totals across all users (2 wallets, 3 transactions, 3 users)
        $adminRes = $this->actingAs($admin)->get('/dashboard');
        $adminRes->assertStatus(200)
            ->assertSee('Total Transactions')
            ->assertSee('Total Wallets')
            ->assertSee('Total Users')
            ->assertViewHas('totalWallets', 2)
            ->assertViewHas('totalTransactions', 3)
            ->assertViewHas('totalUsers', 3);
    }

    public function test_dashboard_live_multichain_transactions_sorting_filtering_caching_and_fault_isolation(): void
    {
        $eth = Network::create([
            'nama_network' => 'Ethereum Mainnet',
            'simbol' => 'ETH',
            'chain_family' => 'evm',
            'chain_id' => 1,
            'decimals' => 18,
            'rpc_url' => 'https://eth.blockscout.com/api/v2',
            'provider' => 'blockscout',
            'status' => true,
        ]);

        $bnb = Network::create([
            'nama_network' => 'BNB Smart Chain',
            'simbol' => 'BNB',
            'chain_family' => 'evm',
            'chain_id' => 56,
            'decimals' => 18,
            'rpc_url' => 'https://bsc-dataseed.bnbchain.org',
            'provider' => 'ankr',
            'status' => true,
        ]);

        $poly = Network::create([
            'nama_network' => 'Polygon PoS',
            'simbol' => 'POL',
            'chain_family' => 'evm',
            'chain_id' => 137,
            'decimals' => 18,
            'rpc_url' => 'https://polygon-bor-rpc.publicnode.com',
            'provider' => 'ankr',
            'status' => true,
        ]);

        $ethTxHash = '0x' . str_repeat('a', 64);
        $bnbTxHash = '0x' . str_repeat('b', 64);

        Http::fake([
            'eth.blockscout.com/api/v2/blocks?type=block' => Http::response([
                'items' => [['height' => 21000555, 'timestamp' => '2026-12-05T05:00:00Z', 'tx_count' => 1]],
            ], 200),
            'eth.blockscout.com/api/v2/stats' => Http::response(['gas_prices' => ['average' => 10]], 200),
            'eth.blockscout.com/api/v2/transactions*' => Http::response([
                'items' => [[
                    'hash' => $ethTxHash,
                    'from' => ['hash' => '0x' . str_repeat('1', 40)],
                    'to' => ['hash' => '0x' . str_repeat('2', 40)],
                    'value' => '1500000000000000000', // 1.5 ETH
                    'block_number' => 21000555,
                    'status' => 'ok',
                    'timestamp' => '2026-12-05T05:00:00Z', // Older
                ]],
            ], 200),
            'bsc-dataseed.bnbchain.org' => function ($request) use ($bnbTxHash) {
                $method = $request->data()['method'] ?? '';
                if ($method === 'eth_getBlockByNumber') {
                    return Http::response([
                        'jsonrpc' => '2.0',
                        'id' => 1,
                        'result' => [
                            'number' => '0x2a70c54', // 44502100
                            'hash' => '0x' . str_repeat('c', 64),
                            'timestamp' => '0x' . dechex(strtotime('2026-12-05T06:00:00Z')), // Newer than 05:00:00Z
                            'transactions' => [[
                                'hash' => $bnbTxHash,
                                'from' => '0x' . str_repeat('3', 40),
                                'to' => '0x' . str_repeat('4', 40),
                                'value' => '0x22b1c8c1227a0000', // 2.5 BNB
                            ]],
                        ],
                    ], 200);
                }
                if ($method === 'eth_gasPrice') {
                    return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0xb2d05e00'], 200);
                }
                return Http::response([], 404);
            },
            'polygon-bor-rpc.publicnode.com' => Http::response(['error' => 'Timeout'], 503),
        ]);

        // 1. Combined live multichain view: sorted newest first (BNB before ETH) + Polygon failure isolated
        $res = $this->get('/dashboard');
        $res->assertStatus(200)
            ->assertSee('1.5 ETH')
            ->assertSee('2.5 BNB')
            ->assertSee('Polygon PoS')
            ->assertSee('Sebagian jaringan tidak tersedia');

        $liveTxs = $res->viewData('liveTransactions');
        $this->assertEquals($bnbTxHash, $liveTxs->items()[0]['hash']);
        $this->assertEquals($ethTxHash, $liveTxs->items()[1]['hash']);

        // 2. Network filter (BNB only)
        $filtered = $this->get("/dashboard?tx_network_id={$bnb->id}");
        $filtered->assertStatus(200)
            ->assertSee('2.5 BNB')
            ->assertDontSee('1.5 ETH');

        // 3. Caching: second request uses Cache and does not hit HTTP again
        Http::fake();
        $cachedRes = $this->get('/dashboard');
        $cachedRes->assertStatus(200)->assertSee('2.5 BNB')->assertSee('1.5 ETH');
        Http::assertNothingSent();
    }

    public function test_bnb_latest_transactions_uses_two_step_hash_fetch_and_distinguishes_native_vs_contract(): void
    {
        $bnb = Network::create([
            'nama_network' => 'BNB Smart Chain',
            'simbol' => 'BNB',
            'chain_family' => 'evm',
            'chain_id' => 56,
            'decimals' => 18,
            'rpc_url' => 'https://bsc-dataseed.bnbchain.org',
            'provider' => 'ankr',
            'status' => true,
        ]);

        $nativeHash = '0x' . str_repeat('1', 64);
        $contractHash = '0x' . str_repeat('2', 64);

        Http::fake([
            'bsc-dataseed.bnbchain.org' => function ($request) use ($nativeHash, $contractHash) {
                $method = $request->data()['method'] ?? '';
                if ($method === 'eth_getBlockByNumber') {
                    // hydrate=false returns tx hashes only
                    return Http::response([
                        'jsonrpc' => '2.0',
                        'id' => 1,
                        'result' => [
                            'number' => '0x2a70c54',
                            'timestamp' => '0x693271b0',
                            'transactions' => [$nativeHash, $contractHash],
                        ],
                    ], 200);
                }
                if ($method === 'eth_getTransactionByHash') {
                    $hash = $request->data()['params'][0] ?? '';
                    if ($hash === $nativeHash) {
                        return Http::response([
                            'jsonrpc' => '2.0',
                            'id' => 1,
                            'result' => [
                                'hash' => $nativeHash,
                                'from' => '0x' . str_repeat('a', 40),
                                'to' => '0x' . str_repeat('b', 40),
                                'value' => '0xde0b6b3a7640000', // 1 BNB
                                'input' => '0x',
                            ],
                        ], 200);
                    }
                    return Http::response([
                        'jsonrpc' => '2.0',
                        'id' => 2,
                        'result' => [
                            'hash' => $contractHash,
                            'from' => '0x' . str_repeat('c', 40),
                            'to' => '0x' . str_repeat('d', 40),
                            'value' => '0x0', // 0 BNB contract call
                            'input' => '0xa9059cbb00000000',
                        ],
                    ], 200);
                }
                if ($method === 'eth_gasPrice') {
                    return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0xb2d05e00'], 200);
                }

                return Http::response([], 404);
            },
        ]);

        $res = $this->get('/dashboard');
        $res->assertStatus(200)
            ->assertSee('1 BNB')
            ->assertSee('Native')
            ->assertSee('0 BNB')
            ->assertSee('Contract');
    }

    public function test_dashboard_live_transactions_pagination_preserves_descending_timestamp_order(): void
    {
        $eth = Network::create([
            'nama_network' => 'Ethereum Mainnet',
            'simbol' => 'ETH',
            'chain_family' => 'evm',
            'chain_id' => 1,
            'decimals' => 18,
            'rpc_url' => 'https://eth.blockscout.com/api/v2',
            'provider' => 'blockscout',
            'status' => true,
        ]);

        $bnb = Network::create([
            'nama_network' => 'BNB Smart Chain',
            'simbol' => 'BNB',
            'chain_family' => 'evm',
            'chain_id' => 56,
            'decimals' => 18,
            'rpc_url' => 'https://bsc-dataseed.bnbchain.org',
            'provider' => 'ankr',
            'status' => true,
        ]);

        $poly = Network::create([
            'nama_network' => 'Polygon PoS',
            'simbol' => 'POL',
            'chain_family' => 'evm',
            'chain_id' => 137,
            'decimals' => 18,
            'rpc_url' => 'https://polygon-bor-rpc.publicnode.com',
            'provider' => 'ankr',
            'status' => true,
        ]);

        Http::fake([
            'eth.blockscout.com/api/v2/blocks?type=block' => Http::response([
                'items' => [['height' => 21000555, 'timestamp' => '2026-12-05T10:00:00Z', 'tx_count' => 5]],
            ], 200),
            'eth.blockscout.com/api/v2/stats' => Http::response(['gas_prices' => ['average' => 10]], 200),
            'eth.blockscout.com/api/v2/transactions*' => Http::response([
                'items' => array_map(fn ($i) => [
                    'hash' => '0x' . str_pad((string) ($i + 1), 64, 'a', STR_PAD_LEFT),
                    'from' => ['hash' => '0x' . str_repeat('1', 40)],
                    'to' => ['hash' => '0x' . str_repeat('2', 40)],
                    'value' => '1000000000000000000',
                    'block_number' => 21000555,
                    'status' => 'ok',
                    'timestamp' => '2026-12-05T10:00:0' . (5 - $i) . 'Z',
                ], range(0, 4)),
            ], 200),
            'bsc-dataseed.bnbchain.org' => function ($request) {
                $method = $request->data()['method'] ?? '';
                if ($method === 'eth_getBlockByNumber') {
                    return Http::response([
                        'jsonrpc' => '2.0',
                        'id' => 1,
                        'result' => [
                            'number' => '0x2a70c54',
                            'timestamp' => '0x' . dechex(strtotime('2026-12-05T10:01:00Z')),
                            'transactions' => array_map(fn ($i) => [
                                'hash' => '0x' . str_pad((string) ($i + 1), 64, 'b', STR_PAD_LEFT),
                                'from' => '0x' . str_repeat('3', 40),
                                'to' => '0x' . str_repeat('4', 40),
                                'value' => '0xde0b6b3a7640000',
                                'input' => '0x',
                            ], range(0, 4)),
                        ],
                    ], 200);
                }
                return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0xb2d05e00'], 200);
            },
            'polygon-bor-rpc.publicnode.com' => function ($request) {
                $method = $request->data()['method'] ?? '';
                if ($method === 'eth_getBlockByNumber') {
                    return Http::response([
                        'jsonrpc' => '2.0',
                        'id' => 1,
                        'result' => [
                            'number' => '0x5df0000',
                            'timestamp' => '0x' . dechex(strtotime('2026-12-05T09:59:00Z')), // Older than ETH & BNB
                            'transactions' => array_map(fn ($i) => [
                                'hash' => '0x' . str_pad((string) ($i + 1), 64, 'c', STR_PAD_LEFT),
                                'from' => '0x' . str_repeat('5', 40),
                                'to' => '0x' . str_repeat('6', 40),
                                'value' => '0xde0b6b3a7640000',
                                'input' => '0x',
                            ], range(0, 4)),
                        ],
                    ], 200);
                }
                return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0xb2d05e00'], 200);
            },
        ]);

        // Total 15 live txs across 3 chains: Page 1 (10 items) = BNB (5) + ETH (5); Page 2 (5 items) = POL (5)
        $page1 = $this->get('/dashboard?page=1');
        $page1->assertStatus(200);
        $p1Items = $page1->viewData('liveTransactions')->items();
        $this->assertCount(10, $p1Items);

        $page2 = $this->get('/dashboard?page=2');
        $page2->assertStatus(200);
        $p2Items = $page2->viewData('liveTransactions')->items();
        $this->assertCount(5, $p2Items);

        $minPage1Ts = min(array_column($p1Items, 'timestamp_unix'));
        $maxPage2Ts = max(array_column($p2Items, 'timestamp_unix'));
        $this->assertGreaterThanOrEqual($maxPage2Ts, $minPage1Ts);
    }

    public function test_ui_theme_toggle_and_role_views_render_consistently(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'user']);

        // Guest pages
        foreach (['/dashboard', '/explorer', '/login', '/register'] as $uri) {
            $this->get($uri)
                ->assertStatus(200)
                ->assertSee('id="themeToggle"', false)
                ->assertSee('css/theme.css', false)
                ->assertSee('js/ui.js', false)
                ->assertSee('id="bcmToastContainer"', false)
                ->assertSee('bcm_theme', false);
        }

        // User pages
        foreach (['/dashboard', '/explorer', '/wallets', '/monitoring'] as $uri) {
            $this->actingAs($user)->get($uri)
                ->assertStatus(200)
                ->assertSee('id="themeToggle"', false)
                ->assertSee('css/theme.css', false);
        }
        $this->actingAs($user)->get('/networks')->assertStatus(403);

        // Admin pages
        foreach (['/dashboard', '/networks'] as $uri) {
            $this->actingAs($admin)->get($uri)
                ->assertStatus(200)
                ->assertSee('id="themeToggle"', false)
                ->assertSee('css/theme.css', false);
        }
    }
}
