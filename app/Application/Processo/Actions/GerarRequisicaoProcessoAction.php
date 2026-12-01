<?php

namespace App\Application\Processo\Actions;

use App\Application\Processo\Services\EmolumentoTarifaTotalsService;
use App\Application\Processo\Services\ProcessoJasperService;
use App\Application\Processo\Services\ProcessoTenantAccessService;
use App\Domains\Customers\Services\CustomerAccountStatementService;
use App\Models\EmpresaBanco;
use App\Models\Processo;
use App\Models\User;
use App\Services\ValorPorExtenso;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class GerarRequisicaoProcessoAction
{
    public function __construct(
        private readonly ProcessoTenantAccessService $tenantAccess,
        private readonly ProcessoJasperService $jasper,
        private readonly EmolumentoTarifaTotalsService $totals,
        private readonly CustomerAccountStatementService $contas,
        private readonly ValorPorExtenso $extenso,
    ) {}

    public function execute(User $user, Processo $processo, ?float $valor = null): array
    {
        abort_unless($this->tenantAccess->canAccess($user, $processo), 404);
        Gate::forUser($user)->authorize('print', $processo);
        $processo->loadMissing(['cliente', 'empresa.provincia', 'emolumentoTarifa']);
        abort_unless($processo->cliente && (int) $processo->cliente->empresa_id === (int) $processo->empresa_id, 404);
        $empresa = $processo->empresa;
        $valor ??= $this->totals->guiaFiscal($processo->emolumentoTarifa);
        if (! is_finite($valor) || round($valor, 2) <= 0 || $valor > 999999999999.99) {
            throw ValidationException::withMessages(['valor' => 'Indique um valor de requisição válido, superior a zero.']);
        }
        $valor = round($valor, 2);
        $saldo = $this->contas->saldo((int) $processo->customer_id, (int) $processo->empresa_id);
        $filename = 'requisicao_'.preg_replace('/[^A-Za-z0-9_-]+/', '-', $processo->NrProcesso ?: 'processo').'.pdf';
        $path = $this->jasper->generatePdf('Requisicao.jrxml', storage_path('app/reports/processos/'.$processo->id), pathinfo($filename, PATHINFO_FILENAME), [
            'EmpresaID' => $empresa->id,
            'ProcessoID' => $processo->id,
            'Empresa' => $empresa->Empresa,
            'Designacao' => $empresa->Designacao,
            'Cedula' => $empresa->Cedula,
            'NIF' => $empresa->NIF,
            'Logotipo' => $empresa->Logotipo ? public_path('logos/'.basename($empresa->Logotipo)) : '',
            'Provincia' => $empresa->provincia?->Nome,
            'Endereco_completo' => $empresa->Endereco_completo,
            'cliente' => $processo->cliente->CompanyName,
            'RefCliente' => $processo->RefCliente,
            'Ref' => $processo->RefCliente,
            'NrProcesso' => $processo->NrProcesso,
            'registo_transporte' => $processo->registo_transporte,
            'BLC_Porte' => $processo->BLC_Porte,
            'guia_fiscal' => number_format($valor, 2, '.', ''),
            'ContaDespacho' => $processo->ContaDespacho,
            'DataCambio' => $processo->created_at?->format('d/m/Y'),
            'Cambio' => $processo->Cambio,
            'Moeda' => $processo->Moeda,
            'cif' => (float) $processo->Cambio > 0 ? number_format($valor / (float) $processo->Cambio, 2, '.', '') : null,
            'saldo' => $saldo,
            // Printing does not post a financial movement.
            'saldoActual' => $saldo,
            'descricao' => $this->extenso->format($valor),
            '_banks' => EmpresaBanco::query()->where('empresa_id', $empresa->id)->get(['code_banco', 'iban', 'conta', 'empresa_id'])->toArray(),
        ]);

        return ['path' => $path, 'filename' => $filename, 'mime' => 'application/pdf'];
    }
}
