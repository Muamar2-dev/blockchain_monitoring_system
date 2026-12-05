<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Wallet extends Model
{
    protected $fillable = [
        'user_id',
        'network_id',
        'name',
        'address',
        'status',
    ];
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function network()
    {
        return $this->belongsTo(Network::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }
}