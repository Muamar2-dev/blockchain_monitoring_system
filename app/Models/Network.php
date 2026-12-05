<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Network extends Model
{
    protected $fillable = [
        'nama_network',
        'simbol',
        'chain_family',
        'chain_id',
        'decimals',
        'rpc_url',
        'explorer_url',
        'indexer_url',
        'provider',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'chain_id' => 'integer',
            'decimals' => 'integer',
            'status' => 'boolean',
        ];
    }

    public function wallets()
    {
        return $this->hasMany(Wallet::class);
    }
}
