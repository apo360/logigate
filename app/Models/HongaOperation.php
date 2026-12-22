<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HongaOperation extends Model
{
    protected $guarded = [];

    protected $hidden = ['payload'];

    protected $casts = ['payload' => 'encrypted:array'];
}
