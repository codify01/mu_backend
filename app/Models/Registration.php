<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Registration extends Model
{
    use HasFactory;

    protected $fillable = [
        'transaction_id',
        'amount',
        'plan_id',
        'referral_id'
    ];

    /**
     * Get the transaction associated with the registration.
     */
    public function transaction()
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }
    public function user()
{
    return $this->belongsTo(User::class, 'user_id');
}


    /**
     * Get the plan associated with the registration.
     */
    public function plan()
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    /**
     * Get the referral associated with the registration.
     */
    public function referral()
    {
        return $this->belongsTo(Referral::class, 'referral_id');
    }
}
