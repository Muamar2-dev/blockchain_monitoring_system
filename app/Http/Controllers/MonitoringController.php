<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\TransactionHistory;
use App\Models\Wallet;
use App\Services\BlockscoutService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MonitoringController extends Controller
{
    public function __construct(
        private readonly BlockscoutService $blockscout
    ) {}

    public function index(Request $request)
    {
        $user = Auth::user();

        $wallets = Wallet::with('network')
            ->when($user->role !== 'admin', fn ($q) => $q->where('user_id', $user->id))
            ->orderBy('name')
            ->get();

        $transactions = Transaction::with(['wallet.network', 'histories'])
            ->when($user->role !== 'admin', fn ($q) => $q->whereHas('wallet', fn ($w) => $w->where('user_id', $user->id)))
            ->when($request->filled('wallet_id'), fn ($q) => $q->where('wallet_id', $request->input('wallet_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->latest('transaction_timestamp')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('monitoring.index', compact('wallets', 'transactions'));
    }

    public function sync(Request $request, ?Wallet $wallet = null)
    {
        $user = Auth::user();

        if ($wallet) {
            if ($user->role !== 'admin' && $wallet->user_id !== $user->id) {
                abort(403, 'Anda tidak memiliki akses ke wallet ini.');
            }
            $wallets = collect([$wallet->load('network')]);
        } else {
            $wallets = Wallet::with('network')
                ->where('status', true)
                ->when($user->role !== 'admin', fn ($q) => $q->where('user_id', $user->id))
                ->get();
        }

        if ($wallets->isEmpty()) {
            return redirect()->route('monitoring')
                ->with('error', 'Tidak ada wallet aktif untuk disinkronkan.');
        }

        $createdCount = 0;
        $updatedCount = 0;
        $skippedDemoCount = 0;
        $errors = [];

        foreach ($wallets as $targetWallet) {
            // Demo wallets are seeded examples and must never be synchronized as live chain data.
            if (str_contains((string) $targetWallet->name, '[DEMO]')) {
                $skippedDemoCount++;
                continue;
            }

            try {
                $items = $this->blockscout->getAddressTransactions(
                    $targetWallet->address,
                    $targetWallet->network
                );

                foreach ($items as $item) {
                    $hash = $item['hash'] ?? null;
                    if (!$hash) {
                        continue;
                    }

                    $status = (string) ($item['status'] ?? 'unknown');
                    $blockNumber = $item['block_number'] ?? $item['block'] ?? null;
                    $timestamp = isset($item['timestamp']) ? Carbon::parse($item['timestamp'])->utc() : null;
                    $fromAddress = $item['from']['hash'] ?? ($item['from'] ?? '-');
                    $toAddress = $item['to']['hash'] ?? 'Contract Creation';
                    $isNonNative = !empty($item['is_non_native']);
                    $valueEth = $isNonNative
                        ? '0'
                        : ($item['formatted_value'] ?? BlockscoutService::weiToEth((string) ($item['value'] ?? '0')));
                    $gasFeeEth = $item['formatted_fee'] ?? (isset($item['fee']['value'])
                        ? BlockscoutService::weiToEth((string) $item['fee']['value'])
                        : null);

                    $existing = Transaction::where('transaction_hash', $hash)->first();

                    if (!$existing) {
                        $tx = Transaction::create([
                            'wallet_id' => $targetWallet->id,
                            'transaction_hash' => $hash,
                            'from_address' => is_string($fromAddress) ? $fromAddress : '-',
                            'to_address' => is_string($toAddress) ? $toAddress : 'Contract Creation',
                            'value' => $valueEth,
                            'gas_fee' => $gasFeeEth,
                            'block_number' => $blockNumber,
                            'status' => $status,
                            'transaction_timestamp' => $timestamp,
                        ]);

                        $sourceLabel = $targetWallet->network
                            ? $this->blockscout->resolveIndexerProviderName($targetWallet->network)
                            : 'Ankr Advanced API';

                        $category = $item['category'] ?? 'external';
                        $asset = $item['asset'] ?? ($targetWallet->network?->simbol ?? 'BNB');
                        $opAmount = $item['formatted_value'] ?? $valueEth;
                        $assetNote = $isNonNative
                            ? " [Token {$asset}: {$opAmount}]"
                            : ($category !== 'external' ? " [Transfer {$category} {$asset}]" : '');
                        $utxoNote = !empty($item['utxo_summary']) ? " ({$item['utxo_summary']})" : '';

                        TransactionHistory::create([
                            'transaction_id' => $tx->id,
                            'status' => $status,
                            'description' => "Transaksi baru{$assetNote} ditemukan melalui {$sourceLabel}.{$utxoNote}",
                        ]);

                        $createdCount++;
                    } elseif ($isNonNative || ($item['category'] ?? 'external') === 'payment') {
                        $asset = $item['asset'] ?? ($targetWallet->network?->simbol ?? 'XLM');
                        $opAmount = $item['formatted_value'] ?? '0';
                        $opDesc = "[Operasi {$asset}: {$opAmount} dari {$fromAddress} ke {$toAddress}]";

                        TransactionHistory::firstOrCreate([
                            'transaction_id' => $existing->id,
                            'status' => $status,
                            'description' => $opDesc,
                        ]);
                    } elseif ($existing->status !== $status) {
                        $oldStatus = $existing->status;
                        $existing->update([
                            'status' => $status,
                            'block_number' => $blockNumber ?? $existing->block_number,
                            'gas_fee' => $gasFeeEth ?? $existing->gas_fee,
                        ]);

                        TransactionHistory::create([
                            'transaction_id' => $existing->id,
                            'status' => $status,
                            'description' => "Status berubah dari {$oldStatus} menjadi {$status}.",
                        ]);

                        $updatedCount++;
                    }
                }
            } catch (\Throwable $e) {
                $errors[] = "{$targetWallet->name}: {$e->getMessage()}";
            }
        }

        if ($skippedDemoCount === $wallets->count()) {
            $demoMessage = $wallet
                ? "Wallet DEMO ({$wallet->name}) merupakan data simulasi dan tidak disinkronkan dengan blockchain aktual."
                : 'Semua wallet aktif merupakan wallet DEMO. Tambahkan wallet non-DEMO untuk sinkronisasi blockchain aktual.';

            return redirect()->route('monitoring')->with('error', $demoMessage);
        }

        if (!empty($errors) && $createdCount === 0 && $updatedCount === 0) {
            return redirect()->route('monitoring')
                ->with('error', 'Sinkronisasi gagal: ' . implode(' | ', $errors));
        }

        $message = "Sinkronisasi selesai: {$createdCount} transaksi baru, {$updatedCount} pembaruan status.";
        if ($skippedDemoCount > 0) {
            $message .= " ({$skippedDemoCount} wallet DEMO dilewati.)";
        }
        if (!empty($errors)) {
            $message .= ' Sebagian wallet gagal: ' . implode(' | ', $errors);
        }

        return redirect()->route('monitoring')->with('success', $message);
    }

    public function show(string $hash)
    {
        $user = Auth::user();

        $transaction = Transaction::with(['wallet.network', 'wallet.user', 'histories' => fn ($q) => $q->latest()])
            ->where('transaction_hash', $hash)
            ->firstOrFail();

        if ($user->role !== 'admin' && $transaction->wallet?->user_id !== $user->id) {
            abort(403, 'Anda tidak memiliki akses ke detail transaksi ini.');
        }

        return view('transactions.show', compact('transaction'));
    }
}
