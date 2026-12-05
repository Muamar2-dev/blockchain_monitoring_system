@extends('layouts.app')

@section('title', 'Tambah Wallet - Blockchain Transaction Monitoring')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-7">
        <div class="card shadow-sm border-0">
            <div class="card-header">
                <h4 class="mb-0">Tambah Wallet Baru</h4>
            </div>
            <div class="card-body">
                @if($networks->isEmpty())
                    <div class="alert alert-warning">
                        Belum ada network aktif yang tersedia. Hubungi Administrator untuk menambahkan network.
                    </div>
                @endif

                <form action="{{ route('wallets.store') }}" method="POST">
                    @csrf

                    <div class="mb-3">
                        <label for="name" class="form-label">Nama / Label Wallet</label>
                        <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" placeholder="Contoh: Wallet Utama" required>
                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="network_id" class="form-label">Network</label>
                        <select id="network_id" name="network_id" class="form-select @error('network_id') is-invalid @enderror" required>
                            <option value="">-- Pilih Network --</option>
                            @foreach($networks as $network)
                                <option value="{{ $network->id }}" {{ old('network_id') == $network->id ? 'selected' : '' }}>
                                    {{ $network->nama_network }} ({{ $network->simbol }})
                                </option>
                            @endforeach
                        </select>
                        @error('network_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="address" class="form-label">Wallet Address</label>
                        <input type="text" id="address" name="address" class="form-control font-monospace @error('address') is-invalid @enderror" value="{{ old('address') }}" placeholder="0x..." required>
                        @error('address')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text">Masukkan alamat EVM valid (42 karakter diawali 0x).</div>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="status" name="status" value="1" {{ old('status', '1') ? 'checked' : '' }}>
                        <label class="form-check-label" for="status">Aktifkan monitoring untuk wallet ini</label>
                    </div>

                    <div class="d-flex justify-content-between">
                        <a href="{{ route('wallets.index') }}" class="btn btn-outline-secondary">Batal</a>
                        <button type="submit" class="btn btn-primary">Simpan Wallet</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
