<?php

namespace App\Http\Controllers;

use App\Domains\FacturacaoIntegracao\Clients\HongayetuFacturacaoClientInterface;
use App\Models\EmpresaIntegracao;
use App\Models\ExternalInvoice;
use App\Support\BusinessAuthorization;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class FacturaExternaDocumentoController extends Controller
{
    private function invoice(Request $request, int $id, string $permission): ExternalInvoice
    {
        abort_unless($request->user() && BusinessAuthorization::allows($request->user(), $permission), 403);
        $invoice = ExternalInvoice::where('empresa_id', TenantContext::empresaId())->where('provider', 'hongayetu_facturacao')->findOrFail($id);
        abort_unless($invoice->external_invoice_id, 404);

        return $invoice;
    }

    private function integration(ExternalInvoice $invoice): EmpresaIntegracao
    {
        return EmpresaIntegracao::where('empresa_id', $invoice->empresa_id)->where('provedor', 'hongayetu_facturacao')->findOrFail($invoice->empresa_integracao_id);
    }

    public function pdf(Request $request, int $invoice, HongayetuFacturacaoClientInterface $sdk)
    {
        $document = $this->invoice($request, $invoice, 'invoices.view');
        $integration = $this->integration($document);
        $pdf = $sdk->obterPdfFactura((int) $document->external_invoice_id, false, $integration->config ?? [], $integration->credentials());
        abort_unless(is_string($pdf) && str_starts_with($pdf, '%PDF-'), 502, 'O PDF devolvido pela central é inválido.');

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="factura-'.$document->id.'.pdf"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function anular(Request $request, int $invoice, HongayetuFacturacaoClientInterface $sdk)
    {
        $document = $this->invoice($request, $invoice, 'invoices.update');
        $data = $request->validate(['tipo' => ['required', 'in:RETIFICAÇÃO,DEVOLUÇÃO'], 'texto' => ['required', 'string', 'max:1000']]);
        try {
            Cache::lock('external-invoice-cancel-'.$document->id, 90)->block(5, function () use ($document, $sdk, $request, $data) {
                $document->refresh();
                if ($document->status === ExternalInvoice::STATUS_CANCELLED) {
                    return;
                }
                $integration = $this->integration($document);
                $remote = $sdk->consultarFactura((int) $document->external_invoice_id, $integration->config ?? [], $integration->credentials());
                $factura = $remote['data']['factura'] ?? $remote['data'] ?? [];
                if ((int) ($factura['id'] ?? 0) !== (int) $document->external_invoice_id) {
                    throw new \RuntimeException('A central devolveu outra factura.');
                }
                $result = null;
                if ((int) ($factura['estado'] ?? -1) !== 2) {
                    $result = $sdk->anularFactura((int) $document->external_invoice_id, ['tipo' => $data['tipo'], 'motivo' => 'livre', 'texto' => $data['texto']], $integration->config ?? [], $integration->credentials());
                    $remote = $sdk->consultarFactura((int) $document->external_invoice_id, $integration->config ?? [], $integration->credentials());
                    $factura = $remote['data']['factura'] ?? $remote['data'] ?? [];
                }
                if ((int) ($factura['id'] ?? 0) !== (int) $document->external_invoice_id || (int) ($factura['estado'] ?? -1) !== 2) {
                    throw new \RuntimeException('A central ainda não confirmou a anulação.');
                }
                $document->update(['status' => ExternalInvoice::STATUS_CANCELLED, 'api_estado' => 2, 'cancelled_at' => now(), 'cancelled_by' => $request->user()->id,
                    'balance_due' => 0, 'response_payload' => array_merge($document->response_payload ?? [], ['anulacao' => $result ?? $remote]), 'last_error' => null]);
            });

            return redirect()->route('integracoes.facturacao-hongayetu.facturas')->with('status', 'Factura anulada e confirmada na central.');
        } catch (\Throwable $error) {
            return back()->withErrors(['anulacao' => $error->getMessage()]);
        }
    }
}
