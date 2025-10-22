<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'username',
        'first_name',
        'last_name',
        'email',
        'password',
        'e_wallet',
        'purchased_wallet',
        'earning_wallet',
        'incentive_wallet',
        'unilevel_wallet',
        'plan',
        'role',
        'is_admin',
        'mobile',
        'address1',
        'address2',
        'city',
        'state',
        'country',
        'gender',
        'date_of_birth',
        'stockist',
        'total_debit',
        'total_credit',
        'pin',
        'bank_name',
        'account_name',
        'account_number',
        'last_paid_binary_pv',
        'account_number',
        'repurchase_pv',
        'total_pv',
        'personal_pv',
        'stockist_enabled',
        'stockist_plan',
        'stockist_location',
        'left_pv_checkpoint',
        'right_pv_checkpoint',
        'rank'
    ];


    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */

    /**
     * @property float $incentive_wallet
     * @property float $total_pv
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'password' => 'hashed',
        'earning_wallet' => 'decimal:2',
    ];

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function fundWallets()
    {
        return $this->hasMany(FundWallet::class);
    }
    public function stockist()
    {
        return $this->belongsTo(Stockist::class, 'stockist_id');
    }


    // Referral relationships
    public function referralRecord()
    {
        return $this->hasOne(Referral::class, 'user_id');
    }

    // Users I sponsored (direct referrals)
    public function directReferrals()
    {
        return $this->hasMany(Referral::class, 'sponsor_id');
    }

    // Users placed under me in binary tree
    public function placementDownlines()
    {
        return $this->hasMany(Referral::class, 'placement_id');
    }

    // Get my sponsor
    public function sponsor()
    {
        return $this->hasOneThrough(User::class, Referral::class, 'user_id', 'id', 'id', 'sponsor_id');
    }

    // Get my placement parent
    public function placementParent()
    {
        return $this->hasOneThrough(User::class, Referral::class, 'user_id', 'id', 'id', 'placement_id');
    }

    // Get my plan
    public function plan()
    {
        return $this->belongsTo(Plan::class, 'plan');
    }

    // Get my stockist
    public function stockistOrders()
    {
        return $this->hasMany(Order::class, 'stockist_id', 'id');
    }

    public function stockistUser()
    {
        return $this->belongsTo(User::class, 'stockist_id');
        // 'stockist_id' is the column on THIS user that points to another user who is the stockist
    }
}
