<?php

namespace App\Http\Controllers;

use App\Models\Network;
use Illuminate\Http\Request;

class NetworkController extends Controller
{
    public function index()
    {
        $networks = Network::withCount('wallets')->latest()->get();

        return view('networks.index', compact('networks'));
    }

    public function create()
    {
        return view('networks.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_network' => 'required|string|max:255',
            'simbol' => 'required|string|max:20',
            'chain_family' => 'nullable|string|in:evm,bitcoin,solana,tron,stellar',
            'chain_id' => 'nullable|integer|min:1',
            'decimals' => 'nullable|integer|min:0|max:18',
            'rpc_url' => 'required|url|max:500',
            'explorer_url' => 'nullable|url|max:500',
            'indexer_url' => 'nullable|url|max:500',
            'provider' => 'nullable|string|in:ankr,nodereal,blockscout,rpc,stellar,bitcoin,tron',
            'status' => 'nullable|boolean',
        ]);

        Network::create([
            'nama_network' => $validated['nama_network'],
            'simbol' => strtoupper($validated['simbol']),
            'chain_family' => $validated['chain_family'] ?? 'evm',
            'chain_id' => $validated['chain_id'] ?? null,
            'decimals' => $validated['decimals'] ?? 18,
            'rpc_url' => $validated['rpc_url'],
            'explorer_url' => $validated['explorer_url'] ?? null,
            'indexer_url' => $validated['indexer_url'] ?? null,
            'provider' => $validated['provider'] ?? null,
            'status' => $request->boolean('status', true),
        ]);

        return redirect()->route('networks.index')
            ->with('success', 'Network berhasil ditambahkan.');
    }

    public function edit(Network $network)
    {
        return view('networks.edit', compact('network'));
    }

    public function update(Request $request, Network $network)
    {
        $validated = $request->validate([
            'nama_network' => 'required|string|max:255',
            'simbol' => 'required|string|max:20',
            'chain_family' => 'nullable|string|in:evm,bitcoin,solana,tron,stellar',
            'chain_id' => 'nullable|integer|min:1',
            'decimals' => 'nullable|integer|min:0|max:18',
            'rpc_url' => 'required|url|max:500',
            'explorer_url' => 'nullable|url|max:500',
            'indexer_url' => 'nullable|url|max:500',
            'provider' => 'nullable|string|in:ankr,nodereal,blockscout,rpc,stellar,bitcoin,tron',
            'status' => 'nullable|boolean',
        ]);

        $network->update([
            'nama_network' => $validated['nama_network'],
            'simbol' => strtoupper($validated['simbol']),
            'chain_family' => $validated['chain_family'] ?? ($network->chain_family ?? 'evm'),
            'chain_id' => $validated['chain_id'] ?? null,
            'decimals' => $validated['decimals'] ?? ($network->decimals ?? 18),
            'rpc_url' => $validated['rpc_url'],
            'explorer_url' => $validated['explorer_url'] ?? null,
            'indexer_url' => $validated['indexer_url'] ?? null,
            'provider' => $validated['provider'] ?? null,
            'status' => $request->boolean('status'),
        ]);

        return redirect()->route('networks.index')
            ->with('success', 'Network berhasil diperbarui.');
    }

    public function destroy(Network $network)
    {
        if ($network->wallets()->exists()) {
            return redirect()->route('networks.index')
                ->with('error', 'Network tidak dapat dihapus karena masih digunakan oleh wallet.');
        }

        $network->delete();

        return redirect()->route('networks.index')
            ->with('success', 'Network berhasil dihapus.');
    }
}
