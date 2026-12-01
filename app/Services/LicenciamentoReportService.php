<?php

namespace App\Services;

use App\Models\Licenciamento;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class LicenciamentoReportService
{
    public function forType(string $tipo, int $empresaId, string $dataInicio, string $dataFim)
    {
        $query = Licenciamento::query()
            ->where('licenciamentos.empresa_id', $empresaId)
            ->where('licenciamentos.created_at', '>=', CarbonImmutable::parse($dataInicio)->startOfDay())
            ->where('licenciamentos.created_at', '<', CarbonImmutable::parse($dataFim)->addDay()->startOfDay());
        $total = (clone $query)->count();
        $result = match ($tipo) {
            'cliente' => $query->leftJoin('customers', function ($join) use ($empresaId) {
                $join->on('licenciamentos.cliente_id', '=', 'customers.id')->where('customers.empresa_id', $empresaId);
            })->select([
                'customers.CompanyName AS Cliente',
                'licenciamentos.tipo_declaracao AS Tipo_de_Licenciamento',
                DB::raw('MAX(licenciamentos.created_at) AS `Última Emissão`'),
                DB::raw('COUNT(licenciamentos.id) AS Total'),
            ])->groupBy('customers.CompanyName', 'licenciamentos.tipo_declaracao')->orderBy('customers.CompanyName')->get(),
            'tipo' => $query->select([
                'tipo_declaracao AS Tipo_de_Licenciamento', DB::raw('COUNT(*) AS Quantidade_Total'),
            ])->groupBy('tipo_declaracao')->orderByDesc('Quantidade_Total')->get(),
            'periodo' => $query->select([
                DB::raw("DATE_FORMAT(licenciamentos.created_at, '%Y-%m') AS Mes_Ano"),
                'tipo_declaracao AS Tipo_de_Licenciamento', DB::raw('COUNT(*) AS Total_Licenciamentos'),
            ])->groupBy(DB::raw("DATE_FORMAT(licenciamentos.created_at, '%Y-%m')"), 'tipo_declaracao')
                ->orderBy('Mes_Ano')->orderBy('tipo_declaracao')->get(),
            'localidade' => $query->select([
                DB::raw("CONCAT(pais_origem, IF(porto_origem IS NOT NULL, CONCAT(' - ', porto_origem), '')) AS Localidade"),
                DB::raw("CASE WHEN tipo_declaracao = 11 THEN 'Importação' WHEN tipo_declaracao = 21 THEN 'Exportação' ELSE 'Outro' END AS Tipo_de_Licenciamento"),
                DB::raw('COUNT(*) AS Quantidade'),
            ])->groupBy('pais_origem', 'porto_origem', 'tipo_declaracao')
                ->orderBy('pais_origem')->orderBy('porto_origem')->orderBy('tipo_declaracao')->get(),
            default => null,
        };
        if ($result !== null && in_array($tipo, ['tipo', 'localidade'], true)) {
            foreach ($result as $item) {
                $quantidade = $tipo === 'tipo' ? $item->Quantidade_Total : $item->Quantidade;
                $item->setAttribute('Percentual', $total ? round($quantidade * 100 / $total, 2) : 0);
            }
        }

        return $result;
    }
}
