<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    protected $fillable = [
        'wallet_id',
        'transaction_hash',
        'from_address',
        'to_address',
        'value',
        'gas_fee',
        'block_number',
        'status',
        'transaction_timestamp',
    ];
    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }

    public function histories()
    {
        return $this->hasMany(TransactionHistory::class);
    }
}
