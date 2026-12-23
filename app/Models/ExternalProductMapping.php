<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalProductMapping extends Model
{
    public const PROVIDER_HONGAYETU_FACTURACAO = 'hongayetu_facturacao';

    protected $fillable = [
        'empresa_id', 'empresa_integracao_id', 'produto_id', 'provider', 'product_type',
        'external_product_id', 'external_product_name', 'external_product_code',
        'external_payload', 'request_payload', 'response_payload', 'synced_at', 'last_error',
    ];

    protected $casts = [
        'external_product_id' => 'integer',
        'external_payload' => 'array',
        'request_payload' => 'array',
        'response_payload' => 'array',
        'synced_at' => 'datetime',
    ];

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function empresaIntegracao(): BelongsTo
    {
        return $this->belongsTo(EmpresaIntegracao::class);
    }
}
