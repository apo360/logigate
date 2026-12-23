<?php

namespace Tests\Unit\Reports;

use App\Application\PautaAduaneira\Actions\CalcularTaxasPautaAction;
use App\Application\PautaAduaneira\Services\CalculoPautaService;
use App\Application\PautaAduaneira\Services\ProcessoTributacaoService;
use App\Application\Processo\Actions\EmitirNotaDespesaProcessoAction;
use App\Application\Processo\Actions\GerarExtratoMercadoriaProcessoAction;
use App\Application\Processo\Actions\GerarRequisicaoProcessoAction;
use App\Application\Processo\Services\EmolumentoTarifaTotalsService;
use App\Application\Processo\Services\ProcessoJasperService;
use App\Application\Processo\Services\ProcessoTenantAccessService;
use App\Domains\Customers\Services\CustomerAccountStatementService;
use App\Domains\PautaAduaneira\Repositories\PautaAduaneiraRepositoryInterface;
use App\Models\Customer;
use App\Models\EmolumentoTarifa;
use App\Models\Empresa;
use App\Models\Mercadoria;
use App\Models\PautaAduaneira;
use App\Models\Processo;
use App\Models\User;
use App\Services\LicenciamentoReportService;
use App\Services\ValorPorExtenso;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Config\Repository;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ProcessoReportActionsTest extends TestCase
{
    private Manager $database;

    private User $user;

    private Processo $processo;

    private ProcessoJasperService $jasper;

    protected function setUp(): void
    {
        parent::setUp();
        $app = new Application(dirname(__DIR__, 3));
        $app->instance('config', new Repository);
        $app->instance('validator', new Factory(new Translator(new ArrayLoader, 'pt')));
        $app->singleton(\Livewire\Mechanisms\DataStore::class);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        $this->database = new Manager($app);
        $this->database->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $this->database->setAsGlobal();
        $this->database->bootEloquent();
        $app->instance('db', $this->database->getDatabaseManager());
        $app->instance('db.schema', $this->database->schema());
        foreach (['empresas', 'empresa_users', 'conta_correntes', 'empresa_banco'] as $table) {
            $this->database->schema()->create($table, function (Blueprint $blueprint) use ($table): void {
                $blueprint->increments('id');
                if ($table !== 'empresas') {
                    $blueprint->integer('empresa_id');
                }
                if ($table === 'empresa_users') {
                    $blueprint->integer('user_id');
                }
                if ($table === 'conta_correntes') {
                    $blueprint->integer('cliente_id');
                    $blueprint->decimal('valor');
                    $blueprint->string('tipo');
                }
                if ($table === 'empresa_banco') {
                    $blueprint->string('code_banco');
                    $blueprint->string('iban');
                    $blueprint->string('conta');
                }
            });
        }
        $this->database->table('empresas')->insert(['id' => 1]);
        $this->database->table('empresa_users')->insert(['empresa_id' => 1, 'user_id' => 1]);
        $this->database->table('conta_correntes')->insert([
            ['empresa_id' => 1, 'cliente_id' => 2, 'valor' => 100, 'tipo' => 'debito'],
            ['empresa_id' => 9, 'cliente_id' => 2, 'valor' => 999, 'tipo' => 'debito'],
        ]);
        $this->user = (new User)->forceFill(['id' => 1, 'name' => 'Operador']);
        Auth::swap(new class($this->user)
        {
            public function __construct(private User $actor) {}

            public function user(): User
            {
                return $this->actor;
            }

            public function id(): int
            {
                return (int) $this->actor->id;
            }
        });
        $session = new Store('reports-test', new ArraySessionHandler(120));
        $session->put('empresa_id', 1);
        $app->instance('session', $session);
        Gate::swap(new class
        {
            public function forUser(User $user): self
            {
                return $this;
            }

            public function authorize(string $ability, Processo $processo): void {}
        });
        $empresa = (new Empresa)->forceFill(['id' => 1, 'Empresa' => 'Empresa A']);
        $empresa->setRelation('provincia', null);
        $this->processo = (new Processo)->forceFill([
            'id' => 3, 'empresa_id' => 1, 'customer_id' => 2, 'NrProcesso' => 'PR/3',
            'Cambio' => 2, 'fob_total' => 400, 'frete' => 40, 'seguro' => 20,
        ]);
        $this->processo->setRelation('empresa', $empresa);
        $this->processo->setRelation('cliente', (new Customer)->forceFill(['id' => 2, 'empresa_id' => 1, 'CompanyName' => 'Cliente A']));
        $this->processo->setRelation('emolumentoTarifa', new EmolumentoTarifa(['direitos' => 50, 'multas' => 5]));
        $this->jasper = new class extends ProcessoJasperService
        {
            public array $payloads = [];

            public bool $fail = false;

            public function generatePdf(string $template, string $outputDirectory, string $outputName, array $params = []): string
            {
                $this->payloads[] = $params;
                if ($this->fail) {
                    throw new RuntimeException('engine failure');
                }

                return '/unused/report.pdf';
            }
        };
    }

    protected function tearDown(): void
    {
        Mockery::close();
        $this->database->getConnection()->disconnect();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        parent::tearDown();
    }

    public function test_repeated_requisitions_read_the_tenant_balance_without_posting_movements(): void
    {
        $action = $this->requisicao();
        $action->execute($this->user, $this->processo);
        $action->execute($this->user, $this->processo);
        self::assertSame(2, $this->database->table('conta_correntes')->count());
        foreach ($this->jasper->payloads as $payload) {
            self::assertSame(100.0, $payload['saldo']);
            self::assertSame($payload['saldo'], $payload['saldoActual']);
            self::assertSame('55.00', $payload['guia_fiscal']);
        }
    }

    public function test_note_uses_fob_and_includes_all_expenses_once_for_multiple_goods(): void
    {
        foreach (['paisOrigem', 'paisDestino', 'transporte'] as $relation) {
            $this->processo->setRelation($relation, null);
        }
        $this->processo->setRelation('mercadorias', new Collection([
            new Mercadoria(['Descricao' => 'Mercadoria A']),
            new Mercadoria(['Descricao' => 'Mercadoria B']),
        ]));
        $this->processo->emolumentoTarifa->juros_mora = 2;
        $this->processo->emolumentoTarifa->orgaos_ofiais = 3;
        $this->processo->cif = 460;
        $action = new EmitirNotaDespesaProcessoAction(new ProcessoTenantAccessService, $this->jasper, new EmolumentoTarifaTotalsService);
        $action->execute($this->user, $this->processo);
        $payload = $this->jasper->payloads[0];
        self::assertEquals(400, $payload['Fob_total']);
        self::assertSame(60.0, $payload['guia_fiscal']);
        self::assertCount(2, $payload['_items']);
    }

    public function test_failed_requisition_does_not_post_a_movement(): void
    {
        $this->jasper->fail = true;
        try {
            $this->requisicao()->execute($this->user, $this->processo, 20);
            self::fail('Expected engine failure.');
        } catch (RuntimeException $exception) {
            self::assertSame('engine failure', $exception->getMessage());
            self::assertSame(2, $this->database->table('conta_correntes')->count());
        }
    }

    public function test_another_tenants_process_is_rejected_before_rendering(): void
    {
        $this->processo->empresa_id = 9;
        try {
            $this->requisicao()->execute($this->user, $this->processo);
            self::fail('Expected tenant rejection.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->getStatusCode());
            self::assertSame([], $this->jasper->payloads);
        }
    }

    public function test_print_permission_is_required_before_rendering(): void
    {
        Gate::swap(new class
        {
            public function forUser(User $user): self
            {
                return $this;
            }

            public function authorize(string $ability, Processo $processo): void
            {
                throw new AuthorizationException;
            }
        });
        $this->expectException(AuthorizationException::class);
        try {
            $this->requisicao()->execute($this->user, $this->processo);
        } finally {
            self::assertSame([], $this->jasper->payloads);
        }
    }

    public function test_requisition_rejects_a_customer_from_another_company(): void
    {
        $this->processo->cliente->empresa_id = 9;
        $this->expectException(HttpException::class);
        try {
            $this->requisicao()->execute($this->user, $this->processo);
        } finally {
            self::assertSame([], $this->jasper->payloads);
        }
    }

    public function test_amount_rounding_to_zero_is_rejected_without_a_movement(): void
    {
        $this->expectException(ValidationException::class);
        try {
            $this->requisicao()->execute($this->user, $this->processo, 0.001);
        } finally {
            self::assertSame([], $this->jasper->payloads);
            self::assertSame(2, $this->database->table('conta_correntes')->count());
        }
    }

    public function test_extrato_uses_application_tax_calculations_per_item(): void
    {
        $pauta = new PautaAduaneira(['rg' => 2.5, 'iva' => 14, 'ieq' => 1]);
        $repository = Mockery::mock(PautaAduaneiraRepositoryInterface::class);
        $repository->shouldReceive('findOrFail')->with(1)->twice()->andReturn($pauta);
        $items = [];
        foreach ([100, 300] as $index => $fob) {
            $item = (new Mercadoria)->forceFill(['id' => $index + 1, 'Fk_Importacao' => 3, 'pauta_aduaneira_id' => 1, 'Quantidade' => 1, 'preco_total' => $fob]);
            $item->setRelation('pautaAduaneira', $pauta);
            $items[] = $item;
        }
        $this->processo->setRelation('mercadorias', new Collection($items));
        $service = new ProcessoTributacaoService(new CalcularTaxasPautaAction(new CalculoPautaService($repository)));
        $action = new GerarExtratoMercadoriaProcessoAction(new ProcessoTenantAccessService, $this->jasper, $service);
        $action->execute($this->user, $this->processo);
        $payload = $this->jasper->payloads[0];
        self::assertSame(920.0, $payload['ValorAduaneiro']);
        self::assertSame([230.0, 690.0], array_column($payload['_items'], 'VA'));
        self::assertSame([5.75, 17.25], array_column($payload['_items'], 'Direito'));
        self::assertSame([33.33, 99.98], array_column($payload['_items'], 'IVA'));
        self::assertSame(40.0, array_sum(array_column($payload['_items'], 'Frete_mercadoria')));
    }

    private function requisicao(): GerarRequisicaoProcessoAction
    {
        return new GerarRequisicaoProcessoAction(new ProcessoTenantAccessService, $this->jasper, new EmolumentoTarifaTotalsService, new CustomerAccountStatementService, new ValorPorExtenso);
    }

    public function test_livewire_carta_diversa_downloads_the_existing_requisition_report(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'carta-report-');
        file_put_contents($path, '%PDF-1.4');
        try {
            $response = new \Symfony\Component\HttpFoundation\BinaryFileResponse($path);
            $factory = Mockery::mock(\Illuminate\Contracts\Routing\ResponseFactory::class);
            $factory->shouldReceive('download')->once()->with('/unused/report.pdf', 'requisicao_PR-3.pdf', ['Content-Type' => 'application/pdf'])->andReturn($response);
            app()->instance(\Illuminate\Contracts\Routing\ResponseFactory::class, $factory);
            $component = new \App\Livewire\Processo\ProcessoShow;
            $component->processo = $this->processo;

            self::assertSame($response, $component->gerarCartaDiversa($this->requisicao()));
            $events = \Livewire\store($component)->get('dispatched');
            self::assertSame('success', $events[0]->serialize()['params']['type']);
            self::assertSame('55.00', $this->jasper->payloads[0]['guia_fiscal']);
            self::assertSame(2, $this->database->table('conta_correntes')->count());
        } finally {
            unlink($path);
        }
    }

    public function test_livewire_carta_diversa_preserves_print_authorization(): void
    {
        Gate::swap(new class
        {
            public function forUser(User $user): self { return $this; }
            public function authorize(string $ability, Processo $processo): void { throw new AuthorizationException; }
        });
        $component = new \App\Livewire\Processo\ProcessoShow;
        $component->processo = $this->processo;
        $this->expectException(AuthorizationException::class);
        try {
            $component->gerarCartaDiversa($this->requisicao());
        } finally {
            self::assertSame([], $this->jasper->payloads);
        }
    }

    public function test_livewire_carta_diversa_reports_generation_errors(): void
    {
        $logger = Mockery::mock(\Psr\Log\LoggerInterface::class);
        $logger->shouldReceive('warning')->once();
        \Illuminate\Support\Facades\Log::swap($logger);
        $this->jasper->fail = true;
        $component = new \App\Livewire\Processo\ProcessoShow;
        $component->processo = $this->processo;

        self::assertNull($component->gerarCartaDiversa($this->requisicao()));
        $events = \Livewire\store($component)->get('dispatched');
        self::assertSame('error', $events[0]->serialize()['params']['type']);
        self::assertSame(2, $this->database->table('conta_correntes')->count());
    }

    public function test_licenciamento_filters_include_the_last_day_and_exclude_other_tenants(): void
    {
        $this->database->schema()->create('licenciamentos', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('empresa_id');
            $table->integer('tipo_declaracao');
            $table->dateTime('created_at');
        });
        $this->database->table('licenciamentos')->insert([
            ['empresa_id' => 1, 'tipo_declaracao' => 11, 'created_at' => '2026-01-31 23:59:59'],
            ['empresa_id' => 1, 'tipo_declaracao' => 21, 'created_at' => '2026-01-01 00:00:00'],
            ['empresa_id' => 1, 'tipo_declaracao' => 11, 'created_at' => '2026-02-01 00:00:00'],
            ['empresa_id' => 9, 'tipo_declaracao' => 11, 'created_at' => '2026-01-31 23:59:59'],
        ]);
        $result = (new LicenciamentoReportService)->forType('tipo', 1, '2026-01-01', '2026-01-31');
        self::assertCount(2, $result);
        self::assertEquals(2, $result->sum('Quantidade_Total'));
        self::assertEquals([50, 50], $result->pluck('Percentual')->all());
    }
}
