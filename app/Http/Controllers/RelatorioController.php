<?php

namespace App\Http\Controllers;

use App\Services\LicenciamentoReportService;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class RelatorioController extends AuthenticatedController
{
    public function __construct(
        private readonly ReportService $reportService,
        private readonly LicenciamentoReportService $licenciamentoReportService,
    ) {
        parent::__construct();
    }

    public function generateReport($ProcessoID)
    {
        $file = $this->reportService->renderProcessReport((int) $ProcessoID, (int) Auth::id());

        return response()->file($file)->deleteFileAfterSend(true);
    }

    public function SelecionarRelatorio(Request $request)
    {
        return view('relatorios.selecionar');
    }

    public function RelatorioLicenciamento(Request $request, string $tipo)
    {
        abort_unless(in_array($tipo, ['cliente', 'tipo', 'periodo', 'localidade'], true), 404);
        $request->merge([
            'tipo' => $tipo,
            'data_inicio' => $request->input('data_inicio') ?: now()->startOfYear()->toDateString(),
            'data_fim' => $request->input('data_fim') ?: now()->endOfYear()->toDateString(),
        ]);
        $validated = $request->validate([
            'tipo' => ['required', Rule::in(['cliente', 'tipo', 'periodo', 'localidade'])],
            'data_inicio' => ['required', 'date_format:Y-m-d'],
            'data_fim' => ['required', 'date_format:Y-m-d', 'after_or_equal:data_inicio'],
        ]);
        abort_unless($this->empresa, 403);
        $relatorio = $this->licenciamentoReportService->forType(
            $tipo, $this->empresa->id, $validated['data_inicio'], $validated['data_fim']
        );

        return view('relatorios.licenciamento', compact('relatorio', 'tipo'));
    }
}
