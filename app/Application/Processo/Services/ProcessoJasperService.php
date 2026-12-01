<?php

namespace App\Application\Processo\Services;

use App\Services\JasperService;

class ProcessoJasperService
{
    public function generatePdf(string $template, string $outputDirectory, string $outputName, array $params = []): string
    {
        return app(JasperService::class)->render($template, $outputDirectory, $outputName, $params);
    }
}
