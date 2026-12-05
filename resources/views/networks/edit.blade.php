@extends('layouts.app')

@section('title', 'Edit Network - Blockchain Transaction Monitoring')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-7">
        <div class="card shadow-sm border-0">
            <div class="card-header">
                <h4 class="mb-0">Edit Network</h4>
            </div>
            <div class="card-body">
                <form action="{{ route('networks.update', $network) }}" method="POST">
                    @csrf
                    @method('PUT')

                    <div class="mb-3">
                        <label for="nama_network" class="form-label">Nama Network</label>
                        <input type="text" id="nama_network" name="nama_network" class="form-control @error('nama_network') is-invalid @enderror" value="{{ old('nama_network', $network->nama_network) }}" required>
                        @error('nama_network')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="simbol" class="form-label">Simbol</label>
                            <input type="text" id="simbol" name="simbol" class="form-control @error('simbol') is-invalid @enderror" value="{{ old('simbol', $network->simbol) }}" required>
                            @error('simbol')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-md-6">
                            <label for="chain_id" class="form-label">Chain ID</label>
                            <input type="number" id="chain_id" name="chain_id" class="form-control @error('chain_id') is-invalid @enderror" value="{{ old('chain_id', $network->chain_id) }}">
                            @error('chain_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="rpc_url" class="form-label">RPC URL</label>
                        <input type="url" id="rpc_url" name="rpc_url" class="form-control @error('rpc_url') is-invalid @enderror" value="{{ old('rpc_url', $network->rpc_url) }}" required>
                        @error('rpc_url')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="explorer_url" class="form-label">Explorer URL (Opsional)</label>
                        <input type="url" id="explorer_url" name="explorer_url" class="form-control @error('explorer_url') is-invalid @enderror" value="{{ old('explorer_url', $network->explorer_url) }}">
                        @error('explorer_url')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="indexer_url" class="form-label">Indexer URL (Opsional)</label>
                        <input type="url" id="indexer_url" name="indexer_url" class="form-control @error('indexer_url') is-invalid @enderror" value="{{ old('indexer_url', $network->indexer_url) }}">
                        @error('indexer_url')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="provider" class="form-label">Provider Adapter</label>
                        <select id="provider" name="provider" class="form-select @error('provider') is-invalid @enderror">
                            <option value="">Auto</option>
                            <option value="ankr" {{ old('provider', $network->provider) === 'ankr' ? 'selected' : '' }}>Ankr Advanced API</option>
                            <option value="nodereal" {{ old('provider', $network->provider) === 'nodereal' ? 'selected' : '' }}>NodeReal MegaNode (BNB)</option>
                            <option value="blockscout" {{ old('provider', $network->provider) === 'blockscout' ? 'selected' : '' }}>Blockscout API</option>
                            <option value="rpc" {{ old('provider', $network->provider) === 'rpc' ? 'selected' : '' }}>EVM JSON-RPC Only</option>
                        </select>
                        @error('provider')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="status" name="status" value="1" {{ old('status', $network->status) ? 'checked' : '' }}>
                        <label class="form-check-label" for="status">Aktif</label>
                    </div>

                    <div class="d-flex justify-content-between">
                        <a href="{{ route('networks.index') }}" class="btn btn-outline-secondary">Batal</a>
                        <button type="submit" class="btn btn-primary">Perbarui Network</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
