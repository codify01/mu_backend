<?php


namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RegistrationSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'session_id',
        'data',
        'current_step'
    ];

    protected $casts = [
        'data' => 'array'
    ];
}
