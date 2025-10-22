<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Referral extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'sponsor_id',
        'placement_id',
        'leg',
        'level'
    ];

    // Relationship to the referred user
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // Relationship to the sponsor (who referred)
    public function sponsor()
    {
        return $this->belongsTo(User::class, 'sponsor_id');
    }

    // Relationship to the placement parent
    public function placement()
    {
        return $this->belongsTo(User::class, 'placement_id');
    }

    // Get downlines of a specific user
    public function scopeDownlinesOf($query, $userId)
    {
        return $query->where('sponsor_id', $userId);
    }

    // Get placement downlines of a specific user
    public function scopePlacementDownlinesOf($query, $userId)
    {
        return $query->where('placement_id', $userId);
    }
}
