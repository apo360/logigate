<?php

use App\Services\JasperService;
use Illuminate\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;

// Synthetic data only. Does not boot the application or connect to any database.
$options = getopt('', ['autoload:', 'binary:']);
if (isset($options['autoload'])) {
    putenv('REPORT_TEST_AUTOLOAD='.$options['autoload']);
}
require __DIR__.'/bootstrap.php';

$root = dirname(__DIR__, 2);
$app = new Application($root);
$config = require $root.'/config/reports.php';
if (isset($options['binary'])) {
    $config['jasperstarter'] = $options['binary'];
}
$app->instance('config', new Repository(['reports' => $config]));
$app->instance('files', new Filesystem);
Facade::setFacadeApplication($app);
$service = new JasperService;

foreach (['nota_despesa.jrxml', 'extrato_mercadoria.jrxml', 'Requisicao.jrxml'] as $template) {
    $document = new DOMDocument;
    $document->load($root.'/reports/'.$template, LIBXML_NONET);
    $xpath = new DOMXPath($document);
    $xpath->registerNamespace('j', 'http://jasperreports.sourceforge.net/jasperreports');
    $header = [];
    foreach ($xpath->query('/j:jasperReport/j:field') as $field) {
        $description = $xpath->evaluate('string(j:fieldDescription)', $field);
        if (str_contains($description, 'header/')) {
            $header[$field->getAttribute('name')] = $field->getAttribute('class') === 'java.lang.String' ? 'Teste & Companhia' : 1;
        }
    }
    $header = array_merge($header, [
        'Empresa' => 'Empresa de Teste', 'Cliente' => 'Cliente de Teste', 'CompanyName' => 'Cliente de Teste',
        'NrProcesso' => 'TESTE/2026', 'Moeda' => 'USD', 'Cambio' => 2, 'guia_fiscal' => '20.00',
        'DataCambio' => '30/11/2026', 'DataAbertura' => '30/11/2026', 'DataChegada' => '',
        'logotipo' => '', 'Logotipo' => '', 'descricao' => 'Vinte kwanzas',
        '_banks' => [['code_banco' => 'BANCO TESTE', 'iban' => 'AO06 TESTE', 'conta' => 'TESTE', 'empresa_id' => 1]],
    ]);
    foreach ([0, 1, 25] as $count) {
        $data = $header;
        $data['ValorAduaneiro'] = number_format(224.10 * $count, 2, '.', '');
        $data['cif'] = $template === 'extrato_mercadoria.jrxml' ? number_format(112.05 * $count, 2, '.', '') : '10.00';
        $data['_items'] = [];
        for ($index = 0; $index < $count; $index++) {
            $data['_items'][] = [
                'Descricao' => str_repeat('Mercadoria de teste com descrição longa e acentos. ', 5),
                'NCM_HS' => '0101', 'NCM_HS_Numero' => 1, 'Quantidade' => 2, 'Qualificacao' => 'Caixas', 'Peso' => 1.5,
                'codigo_aduaneiro' => '01010000', 'preco_unitario' => '50.25', 'preco_total' => '100.50',
                'Frete_mercadoria' => '10.05', 'Seguro_mercadoria' => '1.50', 'VA' => '224.10',
                'Rg' => '2.5', 'Direito' => '5.60', 'IEQ' => '2.24', 'IVA' => '32.47', 'Fk_Importacao' => 1,
            ];
        }
        $path = $service->render($template, storage_path('app/testing/reports-smoke'), pathinfo($template, PATHINFO_FILENAME).'-'.$count, $data);
        echo $path, PHP_EOL;
    }
}
