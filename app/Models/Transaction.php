<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use HasFactory;
     protected $fillable = [
        'user_id',
        'transaction_type',
        'amount',
        'ref_no',
        'status',
        'proof_of_payment',
        'payment_method',
        'stockist_id'
    ];
    public function user()
    {
        return $this->belongsTo(User::class);
    }
    public function deposits()
{
    return $this->hasOne(Deposit::class);
}
   public function withdraws()
{
    return $this->hasOne(Withdraw::class);
}
//    public function registrations()
// {
//     return $this->hasMany(Registration::class);
// }
public function fundWallets()
{
    return $this->hasMany(FundWallet::class);
}
public function order()
{
    return $this->hasOne(Order::class, 'transaction_id');
}
public function withdraw()
{
    return $this->hasOne(Withdraw::class, 'transaction_id');
}
// public function registration()
// {
//     return $this->hasMany(Registration::class, 'transaction_id');
// }
public function orders()
{
    return $this->hasMany(Order::class);
}

public function stockist()
{
    return $this->belongsTo(Stockist::class, 'stockist_id');
}

}
