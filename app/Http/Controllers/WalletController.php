<?php

namespace App\Http\Controllers;

use App\Models\Network;
use App\Models\Wallet;
use App\Services\Blockchain\ChainFamilyValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class WalletController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        $wallets = Wallet::with(['network', 'user'])
            ->withCount('transactions')
            ->when($user->role !== 'admin', fn ($q) => $q->where('user_id', $user->id))
            ->latest()
            ->get();

        return view('wallets.index', compact('wallets'));
    }

    public function create()
    {
        $networks = Network::where('status', true)->orderBy('nama_network')->get();

        return view('wallets.create', compact('networks'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'network_id' => 'required|exists:networks,id',
            'address' => 'required|string|max:255',
            'status' => 'nullable|boolean',
        ]);

        $network = Network::findOrFail($validated['network_id']);
        $chainFamily = $network->chain_family ?? 'evm';
        $address = trim($validated['address']);

        if (!ChainFamilyValidator::isValidAddress($address, $chainFamily)) {
            return back()->withErrors([
                'address' => ChainFamilyValidator::addressErrorMessage($chainFamily),
            ])->withInput();
        }

        Wallet::create([
            'user_id' => Auth::id(),
            'network_id' => $validated['network_id'],
            'name' => $validated['name'],
            'address' => $address,
            'status' => $request->boolean('status', true),
        ]);

        return redirect()->route('wallets.index')
            ->with('success', 'Wallet berhasil ditambahkan.');
    }

    public function edit(Wallet $wallet)
    {
        $this->authorizeWallet($wallet);
        $networks = Network::where('status', true)->orderBy('nama_network')->get();

        return view('wallets.edit', compact('wallet', 'networks'));
    }

    public function update(Request $request, Wallet $wallet)
    {
        $this->authorizeWallet($wallet);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'network_id' => 'required|exists:networks,id',
            'address' => 'required|string|max:255',
            'status' => 'nullable|boolean',
        ]);

        $network = Network::findOrFail($validated['network_id']);
        $chainFamily = $network->chain_family ?? 'evm';
        $address = trim($validated['address']);

        if (!ChainFamilyValidator::isValidAddress($address, $chainFamily)) {
            return back()->withErrors([
                'address' => ChainFamilyValidator::addressErrorMessage($chainFamily),
            ])->withInput();
        }

        $wallet->update([
            'network_id' => $validated['network_id'],
            'name' => $validated['name'],
            'address' => $address,
            'status' => $request->boolean('status'),
        ]);

        return redirect()->route('wallets.index')
            ->with('success', 'Wallet berhasil diperbarui.');
    }

    public function destroy(Wallet $wallet)
    {
        $this->authorizeWallet($wallet);
        $wallet->delete();

        return redirect()->route('wallets.index')
            ->with('success', 'Wallet berhasil dihapus.');
    }

    private function authorizeWallet(Wallet $wallet): void
    {
        $user = Auth::user();
        if ($user->role !== 'admin' && $wallet->user_id !== $user->id) {
            abort(403, 'Anda tidak memiliki akses ke wallet ini.');
        }
    }
}
