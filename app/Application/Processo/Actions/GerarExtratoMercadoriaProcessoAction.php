<?php

namespace App\Application\Processo\Actions;

use App\Application\PautaAduaneira\Services\ProcessoTributacaoService;
use App\Application\Processo\Services\ProcessoJasperService;
use App\Application\Processo\Services\ProcessoTenantAccessService;
use App\Models\Processo;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class GerarExtratoMercadoriaProcessoAction
{
    public function __construct(
        private readonly ProcessoTenantAccessService $tenantAccess,
        private readonly ProcessoJasperService $jasper,
        private readonly ProcessoTributacaoService $tributacao,
    ) {}

    public function execute(User $user, Processo $processo): array
    {
        abort_unless($this->tenantAccess->canAccess($user, $processo), 404);
        Gate::forUser($user)->authorize('print', $processo);

        $filename = 'extrato_mercadoria_'.$this->safeName($processo->NrProcesso).'.pdf';
        $outputName = pathinfo($filename, PATHINFO_FILENAME);
        $outputDirectory = storage_path('app/reports/processos/'.$processo->id);

        $processo->loadMissing('cliente');
        abort_if($processo->cliente && (int) $processo->cliente->empresa_id !== (int) $processo->empresa_id, 404);
        $resultado = $this->tributacao->calcular($processo);
        if ($resultado->alertas !== [] && $processo->mercadorias->isNotEmpty()) {
            throw ValidationException::withMessages(['mercadorias' => implode(' ', $resultado->alertas)]);
        }
        $mercadorias = $processo->mercadorias->keyBy('id');
        $items = array_map(function (array $item) use ($mercadorias): array {
            $mercadoria = $mercadorias->get($item['mercadoria_id']);

            return [
                'Fk_Importacao' => $mercadoria->Fk_Importacao,
                'codigo_aduaneiro' => $item['codigo'],
                'Descricao' => $item['descricao'],
                'Quantidade' => $mercadoria->Quantidade,
                'preco_unitario' => $mercadoria->preco_unitario,
                'preco_total' => $item['fob'],
                'Frete_mercadoria' => $item['frete_rateado'],
                'Seguro_mercadoria' => $item['seguro_rateado'],
                'VA' => $item['valor_aduaneiro'],
                'Rg' => $item['valor_aduaneiro'] > 0 ? round($item['direitos_importacao'] / $item['valor_aduaneiro'] * 100, 4) : 0,
                'Direito' => $item['direitos_importacao'],
                'IEQ' => $item['ieq'],
                'IVA' => $item['iva'],
            ];
        }, $resultado->items);

        $path = $this->jasper->generatePdf('extrato_mercadoria.jrxml', $outputDirectory, $outputName, [
            'id' => $processo->id,
            'NrProcesso' => $processo->NrProcesso,
            'RefCliente' => $processo->RefCliente,
            'customer_id' => $processo->customer_id,
            'Moeda' => $processo->Moeda,
            'Cambio' => $processo->Cambio,
            'ValorAduaneiro' => $resultado->totais['valor_aduaneiro'],
            'cif' => $resultado->totais['cif'],
            'CompanyName' => $processo->cliente?->CompanyName,
            'CustomerTaxID' => $processo->cliente?->CustomerTaxID,
            '_items' => $items,

        ]);

        return [
            'path' => $path,
            'filename' => $filename,
            'mime' => 'application/pdf',
        ];
    }

    private function safeName(?string $value): string
    {
        return preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($value ?: 'processo'));
    }
}
