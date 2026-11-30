<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesLine extends Model
{
    protected $table = 'sales_line';

    public function product(): BelongsTo
    {
        return $this->belongsTo(Produto::class, 'productID');
    }
}
