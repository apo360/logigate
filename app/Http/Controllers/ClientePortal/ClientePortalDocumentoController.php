<?php

namespace App\Http\Controllers\ClientePortal;

use App\Application\Arquivo\Actions\UploadDocumentoClientePortalAction;
use App\Application\Arquivo\Services\ArquivoStorageService;
use App\Application\Arquivo\Services\ArquivoUploadError;
use App\Application\ClientePortal\Services\ClientePortalConsultaService;
use App\Domains\Arquivo\Enums\DocumentoCategoriaEnum;
use App\Domains\Arquivo\ValueObjects\S3Path;
use App\Http\Controllers\Controller;
use App\Models\DocumentoArquivo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ClientePortalDocumentoController extends Controller
{
    public function index(ClientePortalConsultaService $consulta): View
    {
        $portal = Auth::guard('cliente_portal')->user();
        $customer = $portal->customer;
        $documentos = $consulta->documentos($portal)->latest('id')->paginate(15);

        return view('WebSite.ClienteAppPage.documentos', compact('portal', 'customer', 'documentos'));
    }

    public function upload(Request $request, UploadDocumentoClientePortalAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'documento' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx'],
            'categoria' => ['nullable', 'string', 'in:documentos,documentos_identificacao,contratos,comprovativos,recibos,outros'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ]);

        $categoria = DocumentoCategoriaEnum::tryFrom((string) ($validated['categoria'] ?? DocumentoCategoriaEnum::DOCUMENTOS->value))
            ?? DocumentoCategoriaEnum::DOCUMENTOS;

        try {
            $action->execute(
                Auth::guard('cliente_portal')->user(),
                $request->file('documento'),
                $categoria,
                trim((string) ($validated['observacao'] ?? '')) ?: null,
            );
        } catch (\Throwable $exception) {
            return back()->with('status', ArquivoUploadError::message($exception));
        }

        return back()->with('status', 'Documento enviado com sucesso.');
    }

    public function download(int $documentoId, ArquivoStorageService $storage): RedirectResponse
    {
        $portal = Auth::guard('cliente_portal')->user();
        $documento = DocumentoArquivo::query()
            ->where('empresa_id', $portal->empresa_id)
            ->where('customer_id', $portal->customer_id)
            ->whereKey($documentoId)
            ->firstOrFail();

        Gate::forUser($portal)->authorize('downloadPortal', $documento);
        abort_unless((bool) $documento->storage_key, 404);
        abort_unless($storage->isConfigured(), 503, 'S3 não configurado para Gestão Documental.');

        return redirect()->away($storage->temporaryUrl(new S3Path($documento->storage_key), 5));
    }
}
