<?php

namespace App\Http\Controllers;

use App\Application\Honga\LigarEmpresaAoLogigate;
use App\Infrastructure\Honga\HongaProjectClient;
use App\Infrastructure\Honga\HongaRequestException;
use App\Models\EmpresaIntegracao;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class LigacaoLogigateController extends Controller
{
    public function index(Request $request, HongaProjectClient $central)
    {
        $empresa = TenantContext::empresa($request->user());
        abort_unless($empresa, 403);
        Gate::authorize('manageIntegrations', $empresa);
        $integration = EmpresaIntegracao::where('empresa_id', $empresa->id)->where('provedor', 'hongayetu_facturacao')->first();
        $catalogue = [];
        $error = null;
        try {
            $catalogue = $central->send('services', 'GET', 'catalogo', ['tipo' => 'empresa'])['data'] ?? [];
        } catch (\Throwable $e) {
            $error = $e instanceof HongaRequestException ? $e->getMessage() : 'A central está indisponível. Tenta novamente.';
        }

        return view('integracoes.ligacao-logigate', compact('empresa', 'integration', 'catalogue', 'error'));
    }

    public function store(Request $request, LigarEmpresaAoLogigate $link)
    {
        $empresa = TenantContext::empresa($request->user());
        abort_unless($empresa, 403);
        Gate::authorize('manageIntegrations', $empresa);
        $existing = EmpresaIntegracao::where('empresa_id', $empresa->id)->where('provedor', 'hongayetu_facturacao')->first();
        $hasRequest = data_get($existing?->config, 'ligacao_pedido');
        $details = $hasRequest ? [] : $request->validate([
            'telefone' => ['required', 'regex:/^[29][0-9]{8}$/'], 'categoria_id' => ['required', 'integer', 'min:1'],
            'provincia_id' => ['required', 'integer', 'min:1'], 'sector_actuacao' => ['required', 'string', 'max:255'],
        ]);
        try {
            $integration = $link->execute($empresa, $request->user(), $details, $request->boolean('renovar'));

            return back()->with('status', data_get($integration->config, 'ligacao_estado') === 'activa' ? 'Empresa ligada ao Logigate.' : 'Pedido de ligação: '.data_get($integration->config, 'ligacao_estado', 'pendente').'.');
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['central' => $e instanceof HongaRequestException ? $e->getMessage() : 'Não foi possível ligar a empresa. Os dados locais foram preservados; podes repetir a operação.']);
        }
    }
}
