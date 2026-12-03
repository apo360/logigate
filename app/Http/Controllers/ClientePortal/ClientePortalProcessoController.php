<?php

namespace App\Http\Controllers\ClientePortal;

use App\Application\ClientePortal\Services\ClientePortalConsultaService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ClientePortalProcessoController extends Controller
{
    public function index(Request $request, ClientePortalConsultaService $consulta): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'estado' => ['nullable', 'string', 'max:80']]);
        $portal = Auth::guard('cliente_portal')->user();
        $customer = $portal->customer;
        $q = trim($filters['q'] ?? '');
        $estado = trim($filters['estado'] ?? '');
        $estados = $consulta->processos($portal)->whereNotNull('Estado')->where('Estado', '<>', '')
            ->distinct()->orderBy('Estado')->pluck('Estado');
        $query = $consulta->processos($portal);
        if ($q !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
            $query->where(function ($search) use ($pattern): void {
                foreach (['NrProcesso', 'RefCliente', 'Descricao', 'NrDU', 'BLC_Porte'] as $field) {
                    $search->orWhereRaw("{$field} LIKE ? ESCAPE '!'", [$pattern]);
                }
            });
        }
        if ($estado !== '') {
            $query->where('Estado', $estado);
        }
        $processos = $query->orderByDesc('updated_at')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('WebSite.ClienteAppPage.processos', compact('portal', 'customer', 'processos', 'estados', 'q', 'estado'));
    }

    public function show(int $processoId, ClientePortalConsultaService $consulta): View
    {
        $portal = Auth::guard('cliente_portal')->user();
        $customer = $portal->customer;
        $processo = $consulta->processos($portal)->findOrFail($processoId);
        $documentos = $consulta->documentos($portal)->where('contexto', 'processo')
            ->where('processo_id', $processo->id)->latest('id')->paginate(15);

        return view('WebSite.ClienteAppPage.processo_show', compact('portal', 'customer', 'processo', 'documentos'));
    }
}
