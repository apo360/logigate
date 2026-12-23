<?php

namespace App\Http\Controllers;

use App\Actions\Subscriptions\ActivateSubscriptionAction;
use App\Application\Honga\LigarEmpresaAoLogigate;
use App\Domains\Empresa\Actions\CriarEmpresaAction;
use App\Domains\Empresa\Data\EmpresaData;
use App\Infrastructure\Honga\HongaProjectClient;
use App\Infrastructure\Honga\HongaRequestException;
use App\Models\Plano;
use App\Models\Subscricao;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CompletarRegistoHongaController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->honga_user_id && $request->session()->has('honga_session_id'), 403);
        if ($request->user()->empresas()->exists()) {
            return redirect()->route('empresa-context.index');
        }

        $catalogue = [];
        $centralError = null;
        if (config('honga.services_url')) {
            try {
                $catalogue = app(HongaProjectClient::class)->send('services', 'GET', 'catalogo', ['tipo' => 'empresa'])['data'] ?? [];
            } catch (\Throwable $error) {
                $centralError = $error instanceof HongaRequestException ? $error->getMessage() : 'A central está indisponível. Tenta novamente dentro de instantes.';
            }
        }

        return view('auth.completar-honga', compact('catalogue', 'centralError'));
    }

    public function store(Request $request, CriarEmpresaAction $create)
    {
        $data = $request->validate([
            'empresa' => ['required', 'string', 'max:255', 'unique:empresas,Empresa'],
            'nif' => ['required', 'string', 'max:20', 'regex:/^(?:[0-9]{10}|[0-9]{9}[a-zA-Z]{2}[0-9]{3})$/', 'unique:empresas,NIF'],
            'endereco' => ['required', 'string', 'max:255'],
            'telefone' => [config('honga.services_url') ? 'required' : 'nullable', 'regex:/^[29][0-9]{8}$/'],
            'categoria_id' => [config('honga.services_url') ? 'required' : 'nullable', 'integer', 'min:1'],
            'provincia_id' => [config('honga.services_url') ? 'required' : 'nullable', 'integer', 'min:1'],
            'sector_actuacao' => [config('honga.services_url') ? 'required' : 'nullable', 'string', 'max:255'],
        ]);
        $empresa = DB::transaction(function () use ($request, $create, $data) {
            $empresa = $create->executeForHongaUser(EmpresaData::from([
                'Empresa' => $data['empresa'], 'NIF' => $data['nif'],
                'Designacao' => 'Despachante Oficial', 'Endereco_completo' => $data['endereco'],
                'Email' => $request->user()->email, 'Contacto_movel' => $data['telefone'] ?? null, 'ActividadeComercial' => $data['sector_actuacao'] ?? null,
            ]), $request->user());
            TenantContext::setEmpresa($request->user(), $empresa);
            $plano = Plano::where('is_free', true)->where('status', 'activo')->orderBy('id')->first();
            if ($plano) {
                $subscription = Subscricao::create([
                    'empresa_id' => $empresa->id, 'plano_id' => $plano->id,
                    'modalidade_pagamento' => 'monthly', 'valor_pago' => 0,
                    'status' => Subscricao::STATUS_PENDENTE, 'data_subscricao' => now(),
                    'created_by' => $request->user()->id,
                ]);
                app(ActivateSubscriptionAction::class)->execute($subscription);
            }

            return $empresa;
        });
        if (config('honga.services_url')) {
            try {
                app(LigarEmpresaAoLogigate::class)->execute($empresa, $request->user(), $data);
            } catch (\Throwable $error) {
                return redirect()->route('honga.ligacao')->withErrors(['central' => $error instanceof HongaRequestException ? $error->getMessage() : 'A empresa foi guardada. Repete a ligação à central nesta página.']);
            }

            return redirect()->route('honga.ligacao');
        }

        return redirect()->route('dashboard');
    }
}
