<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HongaSession extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $hidden = ['access_token'];
    protected $casts = [
        'access_token' => 'encrypted',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];
}
