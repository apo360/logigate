<?php

namespace App\Application\ClientePortal\Services;

use App\Models\{ClientePortal, Customer, DocumentoArquivo, Processo};
use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Builder;

final class ClientePortalConsultaService
{
    public function processos(ClientePortal $portal): Builder
    {
        return Processo::query()->withoutGlobalScope(TenantScope::class)
            ->when(! $portal->is_active || ! $portal->customer_id || ! $portal->empresa_id,
                fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->where('customer_id', $portal->customer_id)->where('empresa_id', $portal->empresa_id);
    }

    public function documentos(ClientePortal $portal): Builder
    {
        return DocumentoArquivo::query()
            ->when(! $portal->is_active || ! $portal->customer_id || ! $portal->empresa_id,
                fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->where('empresa_id', $portal->empresa_id)->where('customer_id', $portal->customer_id)
            ->where(fn (Builder $query) => $query->whereNull('is_confidential')->orWhere('is_confidential', false))
            ->where(function (Builder $query) use ($portal): void {
                $query->where(function (Builder $customer) use ($portal): void {
                    $customer->where('contexto', 'customer')->where('documentable_type', Customer::class)
                        ->where('documentable_id', $portal->customer_id);
                })->orWhere(function (Builder $processo) use ($portal): void {
                    $processo->where('contexto', 'processo')->where('documentable_type', Processo::class)
                        ->whereColumn('documentable_id', 'processo_id')
                        ->whereIn('processo_id', $this->processos($portal)->select('id'));
                });
            })
            ->where(fn (Builder $query) => $query->whereIn('visibilidade', ['cliente', 'portal', 'publico'])
                ->orWhere('metadata->portal_visible', true)->orWhere('metadata->uploaded_from', 'cliente_portal'));
    }
}
