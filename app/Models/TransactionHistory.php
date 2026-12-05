<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransactionHistory extends Model
{
    protected $fillable = [
    'transaction_id',
    'status',
    'description',
    ];
    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
}
