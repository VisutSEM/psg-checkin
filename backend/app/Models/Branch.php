<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    protected $fillable = ['name', 'latitude', 'longitude', 'radius_m', 'telegram_chat_id'];
    protected $hidden = ['qr_secret', 'kiosk_key'];

    protected static function booted(): void
    {
        static::creating(function (Branch $b) {
            $b->qr_secret = bin2hex(random_bytes(32));
            $b->kiosk_key = bin2hex(random_bytes(32));
        });
    }
}
