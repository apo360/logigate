<?php

namespace App\Console\Commands;

use App\Models\ActivatedModule;
use App\Models\Customer;
use App\Models\Empresa;
use App\Models\Plano;
use App\Models\Subscricao;
use App\Models\User;
use App\Services\EffectiveModuleResolver;
use App\Services\ModuloAtivacaoService;
use App\Support\CompanyRbac;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PrepareWhatsAppReviewDemo extends Command
{
    protected $signature = 'whatsapp:prepare-review {administrator : Email de um administrador local existente}';

    protected $description = 'Prepara empresa e importador fictícios para a demonstração Meta, sem enviar mensagens nem gerar senhas';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing', 'development'])) {
            $this->error('Este comando só pode ser usado num ambiente local ou de teste.');

            return self::FAILURE;
        }
        $user = User::where('email', $this->argument('administrator'))->first();
        if (! $user) {
            $this->error('Administrador não encontrado. Não foi criada nenhuma conta de utilizador.');

            return self::FAILURE;
        }
        $moduleId = app(EffectiveModuleResolver::class)->moduleId('clientes');
        if (! $moduleId) {
            $this->error('O módulo de clientes não foi encontrado de forma unívoca. Configure-o antes de preparar a demonstração.');

            return self::FAILURE;
        }
        [$empresa, $customer] = DB::transaction(function () use ($user, $moduleId) {
            $empresa = Empresa::firstOrCreate(['NIF' => 'DEMO-META-2026'], [
                'CodFactura' => 'DEMO-META', 'CodProcesso' => 'DEMO-META', 'Empresa' => 'Despachante Demonstração Meta',
                'ActividadeComercial' => 'Servicos', 'Designacao' => 'Outro', 'Cedula' => 'DEMO-META-2026',
                'Endereco_completo' => 'Endereço fictício para demonstração', 'Provincia' => 'Luanda', 'Cidade' => 'Luanda',
                'Email' => 'despachante.demo@example.com', 'Contacto_movel' => '', 'Contacto_fixo' => '', 'Sigla' => 'DEMO-META', 'ativo' => 1,
            ]);
            $empresa->users()->syncWithoutDetaching([$user->id]);
            $permissions = ['empresas.update', 'customers.view', 'customers.create', 'customers.update', 'customers.manage_portal_credentials'];
            foreach ($permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }
            CompanyRbac::within($empresa->id, fn () => $user->givePermissionTo($permissions));
            $customer = (new Customer)->newQueryWithoutScopes()->firstOrCreate([
                'empresa_id' => $empresa->id, 'CustomerID' => 'DEMO-META-IMPORTADOR',
            ], [
                'AccountID' => 'DEMO-META', 'CustomerTaxID' => 'DEMO-META-IMPORTADOR',
                'CompanyName' => 'Importador Fictício — Demonstração Meta', 'Telephone' => '',
                'Email' => 'importador.demo@example.com', 'SelfBillingIndicator' => 0, 'CustomerType' => 'Empresa', 'user_id' => $user->id,
            ]);
            $empresa->customers()->syncWithoutDetaching([$customer->id]);
            $plan = Plano::firstOrCreate(['codigo' => 'DEMO-META-LOCAL'], [
                'nome' => 'Demonstração Meta — apenas teste local', 'descricao' => 'Preparação técnica local sem cobrança.',
                'status' => 'inactivo', 'is_free' => true, 'preco_mensal' => 0, 'preco_trimestral' => 0,
                'preco_semestral' => 0, 'preco_anual' => 0,
            ]);
            $subscription = (new Subscricao)->newQueryWithoutScopes()->firstOrCreate([
                'empresa_id' => $empresa->id, 'referencia_pagamento' => 'DEMO-META-LOCAL',
            ], [
                'plano_id' => $plan->id, 'tipo_plano' => 'Gratuito', 'modalidade_pagamento' => 'monthly',
                'valor_pago' => 0, 'status' => 'ativa', 'data_subscricao' => now(), 'data_inicio' => now(),
                'data_expiracao' => now()->addDay(), 'activated_at' => now(), 'renovacao_automatica' => false,
                'commercial_snapshot' => ['module_ids' => [$moduleId], 'demo_only' => true],
            ]);
            // Rerunning this local command renews only its expired, free demo entitlement.
            if ($subscription->isExpirada()
                && in_array($subscription->status, [Subscricao::STATUS_ATIVA, Subscricao::STATUS_EXPIRADA], true)
                && (int) $subscription->plano_id === (int) $plan->id
                && data_get($subscription->commercial_snapshot, 'demo_only') === true
                && (float) $subscription->valor_pago === 0.0) {
                $subscription->forceFill([
                    'status' => Subscricao::STATUS_ATIVA, 'data_inicio' => now(),
                    'data_expiracao' => now()->addDay(), 'activated_at' => now(),
                    'renovacao_automatica' => false,
                ])->save();
                ActivatedModule::query()->where('empresa_id', $empresa->id)
                    ->where('subscricao_id', $subscription->id)->where('module_id', $moduleId)->where('active', true)
                    ->update(['activation_date' => $subscription->data_inicio, 'data_expiracao' => $subscription->data_expiracao]);
            }
            app(ModuloAtivacaoService::class)->ativarModulos($subscription);

            return [$empresa, $customer];
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->info('Dados fictícios preparados; nenhum acesso ou envio foi gerado.');
        $this->line('Empresa: '.$empresa->Empresa.' (ID '.$empresa->id.')');
        $this->line('Importador: '.$customer->CompanyName.' (ID '.$customer->id.')');
        $this->line('Seleccione esta empresa em /empresa-contexto e abra /integracoes ou /customers/'.$customer->id.'.');
        $this->line('O telefone fica vazio na criação. Preencha apenas o destinatário verificado e autorizado antes do ensaio real.');
        $this->line('O módulo de clientes foi provisionado apenas nesta empresa fictícia, por um dia, sem cobrança nem renovação automática.');

        return self::SUCCESS;
    }
}
