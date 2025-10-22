<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

class Plan extends Model
{
    use HasFactory, Notifiable;

    protected $fillable = [
      "name",
      "price",
      "point_value",
      "products"
    ];

    public function users(){
        return $this->hasMany(User::class);
    }
}
