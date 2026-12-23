<?php

namespace App\Console\Commands;

use App\Application\Honga\CobrarPlanoPelaCentral;
use App\Application\Honga\LigarEmpresaAoLogigate;
use App\Models\EmpresaIntegracao;
use App\Models\PagamentoOnline;
use Illuminate\Console\Command;

final class ReconciliarCentral extends Command
{
    protected $signature = 'subscricoes:reconciliar';

    protected $description = 'Confirma pagamentos e pedidos de ligação pendentes na central.';

    public function handle(): int
    {
        $failed = 0;
        $checked = 0;
        if (config('honga.billing_url')) {
            PagamentoOnline::whereNotNull('honga_factura_id')->whereIn('status', ['pending', 'processing', 'expired'])
                ->chunkById(100, function ($rows) use (&$failed, &$checked) {
                    foreach ($rows as $row) {
                        try {
                            app(CobrarPlanoPelaCentral::class)->reconcile($row);
                            $checked++;
                        } catch (\Throwable $e) {
                            $failed++;
                        }
                    }
                });
        }
        if (config('honga.services_url')) {
            EmpresaIntegracao::where('provedor', 'hongayetu_facturacao')->where('config->ligacao_estado', 'pendente')
                ->chunkById(100, function ($rows) use (&$failed, &$checked) {
                    foreach ($rows as $row) {
                        try {
                            app(LigarEmpresaAoLogigate::class)->verificar($row);
                            $checked++;
                        } catch (\Throwable $e) {
                            $failed++;
                        }
                    }
                });
        }
        $this->info("Verificados: {$checked}; por repetir: {$failed}.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
