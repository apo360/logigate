<?php

namespace App\Http\Controllers\ClientePortal;

use App\Application\ClientePortal\Services\ClientePortalConsultaService;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ClientePortalDashboardController extends Controller
{
    public function __invoke(ClientePortalConsultaService $consulta): View
    {
        $portal = Auth::guard('cliente_portal')->user();
        $customer = $portal->customer;
        $processosCount = $consulta->processos($portal)->count();
        $documentosCount = $consulta->documentos($portal)->count();
        $estados = $consulta->processos($portal)->selectRaw('Estado, COUNT(*) AS total')
            ->groupBy('Estado')->orderByDesc('total')->get();
        $processosRecentes = $consulta->processos($portal)->orderByDesc('updated_at')->orderByDesc('id')->limit(5)->get();
        $documentosRecentes = $consulta->documentos($portal)->latest('id')->limit(4)->get();

        return view('WebSite.ClienteAppPage.dashboard', compact(
            'portal', 'customer', 'processosCount', 'documentosCount', 'estados', 'processosRecentes', 'documentosRecentes',
        ));
    }
}
