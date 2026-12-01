<?php

namespace App\Services;

use DOMDocument;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class JasperService
{
    private const TEMPLATES = ['nota_despesa.jrxml', 'extrato_mercadoria.jrxml', 'Requisicao.jrxml'];

    public function render(string $template, string $directory, string $name, array $data): string
    {
        if (! in_array($template, self::TEMPLATES, true)) {
            throw new RuntimeException('Este relatório não está disponível para emissão.');
        }
        $input = base_path('reports/'.$template);
        if (! is_file($input)) {
            throw new RuntimeException('Template do relatório não encontrado.');
        }
        // Isolate every invocation, including requests for the same process.
        $directory .= '/'.Str::uuid();
        File::ensureDirectoryExists($directory, 0700, true);
        $output = $directory.'/'.preg_replace('/[^A-Za-z0-9_-]/', '-', $name);
        $source = $directory.'/data.xml';
        $stagedTemplate = $directory.'/template.jrxml';
        $completed = false;
        try {
            if (! File::copy($input, $stagedTemplate) || file_put_contents($source, $this->xml($data), LOCK_EX) === false) {
                throw new RuntimeException('Não foi possível preparar os dados do relatório.');
            }
            $this->run([
                '--locale', 'en_US', 'process', $stagedTemplate,
                '-o', $output, '-f', 'pdf', '-t', 'xml',
                '--data-file', $source, '--xml-xpath', $template === 'nota_despesa.jrxml' ? '/report/items/item' : '/report',
            ]);
            if (! is_file($output.'.pdf') || filesize($output.'.pdf') === 0) {
                throw new RuntimeException('O relatório não foi gerado.');
            }
            $completed = true;

            return $output.'.pdf';
        } finally {
            File::delete([$source, $stagedTemplate, $directory.'/template.jasper']);
            if (! $completed) {
                File::delete($output.'.pdf');
                @rmdir($directory);
            }
        }
    }

    public function xml(array $data): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $root = $document->appendChild($document->createElement('report'));
        $header = $root->appendChild($document->createElement('header'));
        foreach ($data as $key => $value) {
            if (! str_starts_with($key, '_')) {
                $element = $header->appendChild($document->createElement($key));
                $element->appendChild($document->createTextNode((string) ($value ?? '')));
            }
        }
        foreach (['items' => 'item', 'banks' => 'bank'] as $collection => $singular) {
            $container = $root->appendChild($document->createElement($collection));
            $rows = $data['_'.$collection] ?? [];
            // Empty notes must still print their header and totals.
            if ($collection === 'items' && $rows === []) {
                $rows = [['Descricao' => 'Sem mercadorias']];
            }
            foreach ($rows as $row) {
                $node = $container->appendChild($document->createElement($singular));
                foreach ($row as $key => $value) {
                    $element = $node->appendChild($document->createElement($key));
                    $element->appendChild($document->createTextNode((string) ($value ?? '')));
                }
            }
        }

        return $document->saveXML();
    }

    public function compileReport(string $input): void
    {
        $this->run(['compile', $input]);
    }

    protected function run(array $arguments): void
    {
        $binary = config('reports.jasperstarter');
        if (! is_string($binary) || ! is_file($binary)) {
            throw new RuntimeException('O motor de relatórios não está configurado.');
        }
        // Never interpolate customer data into a shell command.
        $process = new Process([$binary, ...$arguments], null, null, null, (float) config('reports.timeout', 120));
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('Não foi possível gerar o relatório. Verifique o motor de relatórios.');
        }
    }
}
