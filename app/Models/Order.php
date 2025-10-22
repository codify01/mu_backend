<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

     protected $fillable = [
        'user_id',
        'product_id',
        'quantity',
        'total_amount',
        'status',
        'transaction_id',
        'stockist_id',
        'delivery'
    ];
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }


    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
    public function stockist()
{
    return $this->belongsTo(User::class, 'stockist_id', 'id');
}

}
