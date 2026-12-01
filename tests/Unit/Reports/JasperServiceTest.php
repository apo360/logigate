<?php

namespace Tests\Unit\Reports;

use App\Services\JasperService;
use DOMDocument;
use DOMXPath;
use Illuminate\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class JasperServiceTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $app = new Application(dirname(__DIR__, 3));
        $app->instance('config', new Repository(['reports' => ['locale' => 'pt_AO']]));
        $app->instance('files', new Filesystem);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        $this->directory = sys_get_temp_dir().'/logigate-report-test-'.bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        if (str_starts_with($this->directory, sys_get_temp_dir().'/logigate-report-test-')) {
            (new Filesystem)->deleteDirectory($this->directory);
        }
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        parent::tearDown();
    }

    public function test_snapshot_preserves_accents_quotes_and_xml_characters(): void
    {
        $xml = (new JasperService)->xml([
            'Empresa' => 'João & Filhos <"Luanda"> $(echo unsafe)',
            '_items' => [['Descricao' => 'A & B', 'preco_total' => '1234.56']],
        ]);
        $document = new DOMDocument;
        self::assertTrue($document->loadXML($xml));
        $xpath = new DOMXPath($document);
        self::assertSame('João & Filhos <"Luanda"> $(echo unsafe)', $xpath->evaluate('string(/report/header/Empresa)'));
        self::assertSame('1234.56', $xpath->evaluate('string(/report/items/item/preco_total)'));
    }

    public function test_concurrent_generations_have_independent_paths_and_remove_source_data(): void
    {
        $service = $this->fakeEngine();
        $first = $service->render('nota_despesa.jrxml', $this->directory, 'nota', ['Empresa' => 'A']);
        $second = $service->render('nota_despesa.jrxml', $this->directory, 'nota', ['Empresa' => 'B']);
        self::assertNotSame($first, $second);
        self::assertFileExists($first);
        self::assertFileExists($second);
        self::assertFileDoesNotExist(dirname($first).'/data.xml');
        self::assertFileDoesNotExist(dirname($second).'/data.xml');
        self::assertStringNotContainsString('Empresa', implode(' ', $service->arguments));
        self::assertNotContains('-u', $service->arguments);
        self::assertNotContains('-p', $service->arguments);
    }

    public function test_engine_failure_removes_the_private_snapshot(): void
    {
        $service = $this->fakeEngine(true);
        try {
            $service->render('Requisicao.jrxml', $this->directory, 'requisicao', []);
            self::fail('Expected an engine failure.');
        } catch (RuntimeException $exception) {
            self::assertSame('engine failure', $exception->getMessage());
            self::assertSame([], glob($this->directory.'/*/data.xml'));
        }
    }

    public function test_demo_templates_cannot_be_issued(): void
    {
        $this->expectException(RuntimeException::class);
        (new JasperService)->render('facturas_geral.jrxml', $this->directory, 'factura', []);
    }

    public function test_empty_notes_still_have_one_record(): void
    {
        $document = new DOMDocument;
        $document->loadXML((new JasperService)->xml(['_items' => []]));
        self::assertSame(1, (new DOMXPath($document))->query('/report/items/item')->length);
    }

    private function fakeEngine(bool $fail = false): JasperService
    {
        return new class($fail) extends JasperService
        {
            public array $arguments = [];

            public function __construct(private bool $fail) {}

            protected function run(array $arguments): void
            {
                $this->arguments = $arguments;
                if ($this->fail) {
                    throw new RuntimeException('engine failure');
                }
                file_put_contents($arguments[array_search('-o', $arguments, true) + 1].'.pdf', '%PDF-test');
            }
        };
    }
}
