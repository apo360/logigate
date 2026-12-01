<?php

namespace Tests\Unit\Reports;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class TemplateContractTest extends TestCase
{
    public function test_active_templates_have_declared_fields_and_no_database_queries(): void
    {
        foreach (['nota_despesa', 'extrato_mercadoria', 'Requisicao'] as $name) {
            $source = file_get_contents(dirname(__DIR__, 3).'/reports/'.$name.'.jrxml');
            $document = new DOMDocument;
            self::assertTrue($document->loadXML($source, LIBXML_NONET), $name);
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('j', 'http://jasperreports.sourceforge.net/jasperreports');
            foreach ($xpath->query('/j:jasperReport | /j:jasperReport/j:subDataset') as $scope) {
                $names = [];
                foreach ($xpath->query('j:field', $scope) as $field) {
                    $names[] = $field->getAttribute('name');
                    self::assertSame(1, $xpath->query('j:fieldDescription', $field)->length);
                }
                self::assertSame($names, array_values(array_unique($names)), $name);
            }
            $fields = [];
            foreach ($xpath->query('//j:field') as $field) {
                $fields[] = $field->getAttribute('name');
            }
            preg_match_all('/\$F\{([^}]+)\}/', $source, $references);
            self::assertSame([], array_values(array_diff($references[1], $fields)), $name);
            self::assertDoesNotMatchRegularExpression('/SELECT|\$P!|REPORT_CONNECTION/i', $source);
        }
    }

    public function test_active_templates_validate_against_the_installed_jasper_schema(): void
    {
        $autoload = getenv('REPORT_TEST_AUTOLOAD') ?: dirname(__DIR__, 3).'/vendor/autoload.php';
        $jars = glob(dirname($autoload).'/geekcom/phpjasper/bin/jasperstarter/lib/jasperreports-[0-9]*.jar');
        if (! $jars || ! class_exists(ZipArchive::class)) {
            self::markTestSkipped('JasperReports JAR and ZipArchive are required for schema validation.');
        }
        $archive = new ZipArchive;
        self::assertTrue($archive->open($jars[0]));
        $schemas = [];
        for ($index = 0; $index < $archive->numFiles; $index++) {
            $name = $archive->getNameIndex($index);
            if (str_ends_with($name, '.xsd')) {
                $schemas[basename($name)] = $archive->getFromIndex($index);
            }
        }
        $archive->close();
        $previous = libxml_use_internal_errors(true);
        libxml_set_external_entity_loader(static function ($public, $system) use ($schemas) {
            if (! isset($schemas[basename($system)])) {
                return null;
            }
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, $schemas[basename($system)]);
            rewind($stream);

            return $stream;
        });
        try {
            $schema = '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"><xs:import namespace="http://jasperreports.sourceforge.net/jasperreports" schemaLocation="jasperreport.xsd"/><xs:import namespace="http://jasperreports.sourceforge.net/jasperreports/components" schemaLocation="components.xsd"/></xs:schema>';
            foreach (['nota_despesa', 'extrato_mercadoria', 'Requisicao'] as $name) {
                $document = new DOMDocument;
                $document->loadXML(file_get_contents(dirname(__DIR__, 3).'/reports/'.$name.'.jrxml'));
                $valid = $document->schemaValidateSource($schema);
                $errors = array_map(fn ($error) => trim($error->message), libxml_get_errors());
                libxml_clear_errors();
                self::assertTrue($valid, $name.': '.implode('; ', $errors));
            }
        } finally {
            libxml_set_external_entity_loader(null);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
