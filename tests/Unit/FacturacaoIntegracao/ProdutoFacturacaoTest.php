<?php

namespace Tests\Unit\FacturacaoIntegracao;

use App\Application\FacturacaoIntegracao\Actions\SincronizarProdutoFacturacaoAction;
use App\Application\FacturacaoIntegracao\DTOs\SincronizarProdutoFacturacaoDTO;
use App\Application\FacturacaoIntegracao\Mappers\HongayetuProdutoResponseMapper;
use App\Application\FacturacaoIntegracao\Mappers\ProdutoToHongayetuPayloadMapper;
use App\Application\FacturacaoIntegracao\Services\ExternalApiLogService;
use App\Domains\FacturacaoIntegracao\Clients\HongayetuFacturacaoClientInterface;
use App\Domains\FacturacaoIntegracao\Exceptions\FacturacaoIntegracaoException;
use App\Domains\FacturacaoIntegracao\Exceptions\FacturaExternaFalhouException;
use App\Domains\Produtos\Actions\UpdateProdutoAction;
use App\Domains\Produtos\Data\ProdutoFormData;
use App\Domains\Produtos\Enums\ProdutoTipoEnum;
use App\Domains\Produtos\Repositories\ProdutoRepositoryInterface;
use App\Domains\Produtos\Services\ProdutoPriceRules;
use App\Infrastructure\FacturacaoIntegracao\Hongayetu\HttpHongayetuFacturacaoClient;
use App\Models\Empresa;
use App\Models\ExternalApiLog;
use App\Models\ExternalProductMapping;
use App\Models\ProductPrice;
use App\Models\Produto;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\CacheManager;
use Illuminate\Config\Repository;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Real persistence in SQLite memory only; no application .env or external API. */
class ProdutoFacturacaoTest extends TestCase
{
    private Application $app;

    private Capsule $db;

    private HongayetuFacturacaoClientInterface $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = new Application(dirname(__DIR__, 3));
        Application::setInstance($this->app);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        $this->app->instance('config', new Repository([
            'audit' => ['enabled' => false],
            'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']]],
        ]));
        $this->db = new Capsule($this->app);
        $this->db->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true]);
        $this->db->setAsGlobal();
        $this->db->bootEloquent();
        Model::unsetEventDispatcher();
        Model::clearBootedModels();
        $this->app->instance('db', $this->db->getDatabaseManager());
        $this->app->instance('db.schema', $this->db->schema());
        $this->app->instance('cache', new CacheManager($this->app));
        $session = new Store('product-sync-test', new ArraySessionHandler(120));
        $session->start();
        $session->put('empresa_id', 1);
        $this->app->instance('session', $session);
        $user = Mockery::mock(User::class)->makePartial();
        $user->forceFill(['id' => 7]);
        $membership = Mockery::mock(BelongsToMany::class);
        $membership->shouldReceive('where')->with('empresas.id', 1)->andReturnSelf();
        $membership->shouldReceive('exists')->andReturnTrue();
        $user->shouldReceive('empresas')->andReturn($membership);
        $auth = Mockery::mock();
        $auth->shouldReceive('user')->andReturn($user);
        Auth::swap($auth);
        $gate = Mockery::mock();
        $gate->shouldReceive('authorize')->with('update', Mockery::type(Produto::class))->andReturnTrue()->byDefault();
        Gate::swap($gate);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->schema();
        $this->client = Mockery::mock(HongayetuFacturacaoClientInterface::class);
    }

    protected function tearDown(): void
    {
        $this->db->getConnection()->disconnect();
        Model::clearBootedModels();
        Model::unsetConnectionResolver();
        Mockery::close();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Application::setInstance(null);
        parent::tearDown();
    }

    private function schema(): void
    {
        $schema = $this->db->schema();
        foreach (['empresas', 'produtos', 'empresa_integracoes'] as $table) {
            $schema->create($table, function (Blueprint $t) use ($table): void {
                $t->id();
                if ($table !== 'empresas') {
                    $t->unsignedBigInteger('empresa_id');
                }
                if ($table === 'produtos') {
                    $t->string('ProductType');
                    $t->string('ProductDescription');
                    $t->string('ProductCode')->nullable();
                }
                if ($table === 'empresa_integracoes') {
                    $t->string('tipo');
                    $t->string('provedor');
                    $t->string('estado');
                    $t->json('config')->nullable();
                    $t->text('credentials_encrypted')->nullable();
                    $t->softDeletes();
                }
                $t->timestamps();
            });
        }
        $schema->create('product_prices', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('fk_product');
            $t->float('venda');
            $t->float('venda_sem_iva')->nullable();
            $t->unsignedBigInteger('taxID');
            $t->unsignedBigInteger('reasonID')->nullable();
            $t->string('unidade')->nullable();
            $t->timestamps();
        });
        $schema->create('tax_tables', function (Blueprint $t): void {
            $t->id();
            $t->string('TaxCode');
            $t->float('TaxPercentage');
        });
        $schema->create('product_exemption_reasons', function (Blueprint $t): void {
            $t->id();
            $t->string('code');
        });
        $schema->create('external_invoices', function (Blueprint $t): void {
            $t->id();
        });
        (require dirname(__DIR__, 3).'/database/migrations/2026_11_30_000001_create_external_product_mappings_table.php')->up();
        (require dirname(__DIR__, 3).'/database/migrations/2026_07_02_000004_create_external_api_logs_table.php')->up();
        $this->db->table('empresas')->insert(['id' => 1]);
        $this->db->table('produtos')->insert(['id' => 1, 'empresa_id' => 1, 'ProductType' => 'P', 'ProductDescription' => 'Artigo', 'ProductCode' => 'P001']);
        $this->db->table('empresa_integracoes')->insert(['id' => 1, 'empresa_id' => 1, 'tipo' => 'facturacao', 'provedor' => 'hongayetu_facturacao', 'estado' => 'activo']);
    }

    private function dto(ProdutoTipoEnum $tipo = ProdutoTipoEnum::Produto, float $preco = 5000): SincronizarProdutoFacturacaoDTO
    {
        return new SincronizarProdutoFacturacaoDTO(1, 1, 1, 'Artigo', $preco, $tipo, 14, 0, codigo: 'P001', unidadeMedida: 'UN');
    }

    private function action(): SincronizarProdutoFacturacaoAction
    {
        return new SincronizarProdutoFacturacaoAction($this->client, new ProdutoToHongayetuPayloadMapper, new HongayetuProdutoResponseMapper, new ExternalApiLogService);
    }

    public static function types(): array
    {
        return [['P', 'criarProduto', '/facturacao/produtos'], ['S', 'criarServico', '/facturacao/servicos']];
    }

    #[DataProvider('types')]
    public function test_creates_correct_resource_and_reuses_unchanged_mapping(string $type, string $method, string $endpoint): void
    {
        $this->db->table('produtos')->where('id', 1)->update(['ProductType' => $type]);
        $this->client->shouldReceive($method)->once()->andReturn(['estado' => 'ok', 'data' => ['id' => 10, 'nome' => 'Artigo', 'codigo_id' => $type.'010']]);
        $dto = $this->dto(ProdutoTipoEnum::from($type));
        $mapping = $this->action()->execute($dto);
        self::assertSame(10, $mapping->external_product_id);
        self::assertSame($mapping->id, $this->action()->execute($dto)->id);
        self::assertSame(1, ExternalProductMapping::count());
        self::assertSame($endpoint, ExternalApiLog::firstOrFail()->endpoint);
        self::assertTrue(ExternalApiLog::firstOrFail()->success);
    }

    public function test_updates_existing_product_instead_of_creating_another(): void
    {
        $this->client->shouldReceive('criarProduto')->once()->andReturn(['estado' => 'ok', 'data' => ['id' => 10]]);
        $this->client->shouldReceive('actualizarProduto')->once()->with(10, Mockery::on(fn ($p) => $p['preco'] === 6000.0 && ! isset($p['unidade_medida'])), [], [])
            ->andReturn(['estado' => 'ok', 'data' => ['id' => 10]]);
        $id = $this->action()->execute($this->dto())->id;
        self::assertSame($id, $this->action()->execute($this->dto(preco: 6000))->id);
        self::assertSame(1, ExternalProductMapping::count());
        self::assertSame('PUT', ExternalApiLog::orderByDesc('id')->first()->method);
    }

    public function test_rejects_foreign_integration_before_api_call(): void
    {
        $this->db->table('empresa_integracoes')->where('id', 1)->update(['empresa_id' => 2]);
        $this->expectException(ModelNotFoundException::class);
        $this->action()->execute($this->dto());
    }

    public function test_rejects_foreign_product_before_api_call(): void
    {
        $this->db->table('produtos')->where('id', 1)->update(['empresa_id' => 2]);
        $this->expectException(ModelNotFoundException::class);
        $this->action()->execute($this->dto());
    }

    public function test_rejects_missing_active_company_before_api_call(): void
    {
        $this->app->make('session')->forget('empresa_id');
        $this->expectException(HttpException::class);
        $this->action()->execute($this->dto());
    }

    public function test_rejects_inactive_integration_before_api_call(): void
    {
        $this->db->table('empresa_integracoes')->where('id', 1)->update(['estado' => 'inactivo']);
        $this->expectException(ModelNotFoundException::class);
        $this->action()->execute($this->dto());
    }

    public function test_does_not_reuse_mapping_of_another_integration(): void
    {
        $this->client->shouldReceive('criarProduto')->twice()->andReturn(['estado' => 'ok', 'data' => ['id' => 10]]);
        $this->action()->execute($this->dto());
        $this->db->table('empresa_integracoes')->insert(['id' => 2, 'empresa_id' => 1, 'tipo' => 'facturacao', 'provedor' => 'hongayetu_facturacao', 'estado' => 'activo']);
        $dto = new SincronizarProdutoFacturacaoDTO(1, 2, 1, 'Artigo', 5000, ProdutoTipoEnum::Produto, 14, 0);
        self::assertSame(2, (int) $this->action()->execute($dto)->empresa_integracao_id);
        self::assertSame(2, ExternalProductMapping::count());
    }

    public function test_service_update_uses_service_endpoint(): void
    {
        $this->db->table('produtos')->where('id', 1)->update(['ProductType' => 'S']);
        $this->client->shouldReceive('criarServico')->once()->andReturn(['estado' => 'ok', 'data' => ['id' => 10]]);
        $this->client->shouldReceive('actualizarServico')->once()->andReturn(['estado' => 'ok', 'data' => ['id' => 10]]);
        $this->action()->execute($this->dto(ProdutoTipoEnum::Servico));
        $this->action()->execute($this->dto(ProdutoTipoEnum::Servico, 6000));
        self::assertSame('/facturacao/servicos/10', ExternalApiLog::orderByDesc('id')->first()->endpoint);
    }

    public function test_mapped_article_cannot_switch_remote_resource_type(): void
    {
        $this->client->shouldReceive('criarProduto')->once()->andReturn(['estado' => 'ok', 'data' => ['id' => 10]]);
        $this->action()->execute($this->dto());
        $this->db->table('produtos')->where('id', 1)->update(['ProductType' => 'S']);
        $this->expectException(FacturacaoIntegracaoException::class);
        $this->action()->execute($this->dto(ProdutoTipoEnum::Servico));
    }

    public function test_requires_update_permission_before_api_call(): void
    {
        Gate::shouldReceive('authorize')->with('update', Mockery::type(Produto::class))->once()->andThrow(new AuthorizationException);
        $this->expectException(AuthorizationException::class);
        $this->action()->execute($this->dto());
    }

    public function test_failed_response_does_not_create_mapping_and_is_logged(): void
    {
        $this->client->shouldReceive('criarProduto')->once()->andReturn(['estado' => 'ok', 'data' => ['codigo_id' => 'P010']]);
        try {
            $this->action()->execute($this->dto());
            self::fail('Missing ID accepted');
        } catch (FacturaExternaFalhouException) {
            self::assertSame(0, ExternalProductMapping::count());
            self::assertFalse(ExternalApiLog::firstOrFail()->success);
        }
    }

    public function test_http_failure_preserves_previous_mapping_and_logs_failure(): void
    {
        $this->client->shouldReceive('criarProduto')->once()->andReturn(['estado' => 'ok', 'data' => ['id' => 10]]);
        $this->action()->execute($this->dto());
        $this->client->shouldReceive('actualizarProduto')->once()->andThrow(new FacturacaoIntegracaoException('Invalid price', [], 422));
        try {
            $this->action()->execute($this->dto(preco: 6000));
            self::fail('Failure swallowed');
        } catch (FacturacaoIntegracaoException) {
            self::assertEquals(5000, ExternalProductMapping::firstOrFail()->request_payload['preco']);
            self::assertNotNull(ExternalProductMapping::firstOrFail()->last_error);
            self::assertSame(422, ExternalApiLog::orderByDesc('id')->first()->status_code);
        }
    }

    public function test_factory_uses_latest_persisted_price_without_vat_and_never_local_category(): void
    {
        $this->db->table('tax_tables')->insert(['id' => 1, 'TaxCode' => 'NOR', 'TaxPercentage' => 14]);
        foreach ([114, 228] as $price) {
            $this->db->table('product_prices')->insert(['fk_product' => 1, 'taxID' => 1, 'venda' => $price, 'created_at' => '2026-01-01 00:00:00']);
        }
        $dto = SincronizarProdutoFacturacaoDTO::fromProduto(Produto::findOrFail(1), 1);
        self::assertSame(200.0, $dto->preco);
        $payload = (new ProdutoToHongayetuPayloadMapper)->map($dto);
        self::assertSame(14.0, $payload['taxa']);
        self::assertArrayNotHasKey('categoria_id', $payload);
    }

    public function test_rejects_negative_prices(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->dto(preco: -1);
    }

    public function test_does_not_mark_ignored_stock_price_change_as_synced(): void
    {
        $this->client->shouldReceive('criarProduto')->once()->andReturn(['estado' => 'ok', 'data' => ['id' => 10, 'preco' => 5000]]);
        $this->action()->execute($this->dto());
        $this->client->shouldReceive('actualizarProduto')->once()->andReturn(['estado' => 'ok', 'data' => ['id' => 10, 'preco' => 5000]]);
        try {
            $this->action()->execute($this->dto(preco: 6000));
            self::fail('Ignored price update accepted');
        } catch (FacturaExternaFalhouException) {
            self::assertEquals(5000, ExternalProductMapping::firstOrFail()->request_payload['preco']);
            self::assertFalse(ExternalApiLog::orderByDesc('id')->first()->success);
        }
    }

    public function test_price_rules_prefer_current_price_cost_over_stale_relation(): void
    {
        $produto = new Produto;
        $produto->setRelation('price', new ProductPrice(['custo' => 1000]));
        $current = new ProductPrice(['custo' => 100, 'venda' => 1000]);
        self::assertSame(600.0, (new ProdutoPriceRules)->normalizeVenda(500, $produto, $current));
    }

    public function test_different_products_and_services_may_share_remote_numeric_id(): void
    {
        $this->db->table('produtos')->insert(['id' => 2, 'empresa_id' => 1, 'ProductType' => 'S', 'ProductDescription' => 'Serviço']);
        $this->client->shouldReceive('criarProduto')->once()->andReturn(['estado' => 'ok', 'data' => ['id' => 10]]);
        $this->client->shouldReceive('criarServico')->once()->andReturn(['estado' => 'ok', 'data' => ['id' => 10]]);
        $this->action()->execute($this->dto());
        $dto = new SincronizarProdutoFacturacaoDTO(1, 1, 2, 'Serviço', 5000, ProdutoTipoEnum::Servico, 14, 0);
        $this->action()->execute($dto);
        self::assertSame(2, ExternalProductMapping::count());
    }

    public function test_factory_rejects_missing_price_instead_of_sending_zero(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SincronizarProdutoFacturacaoDTO::fromProduto(Produto::findOrFail(1), 1);
    }

    public function test_domain_update_rejects_type_change_for_synced_article(): void
    {
        $this->client->shouldReceive('criarProduto')->once()->andReturn(['estado' => 'ok', 'data' => ['id' => 10]]);
        $this->action()->execute($this->dto());
        $produto = Produto::findOrFail(1);
        $empresa = (new Empresa)->forceFill(['id' => 1]);
        $repository = Mockery::mock(ProdutoRepositoryInterface::class);
        $repository->shouldReceive('findForEmpresa')->with(1, $empresa)->andReturn($produto);
        $action = new UpdateProdutoAction($repository);
        $this->expectException(\RuntimeException::class);
        $action->execute($produto, ProdutoFormData::fromArray(['ProductType' => 'S']), $empresa);
    }

    public function test_response_id_does_not_truncate_fractional_numbers(): void
    {
        self::assertNull((new HongayetuProdutoResponseMapper)->extractExternalProductId(['data' => ['id' => 1.5]]));
    }

    public function test_service_payload_preserves_zero_tax_and_exemption_reason(): void
    {
        $dto = new SincronizarProdutoFacturacaoDTO(1, 1, 1, 'Serviço', 0, ProdutoTipoEnum::Servico, 0, 1, motivo: 'M04');
        $payload = (new ProdutoToHongayetuPayloadMapper)->map($dto);
        self::assertSame(0.0, $payload['preco']);
        self::assertSame(0.0, $payload['taxa']);
        self::assertSame('M04', $payload['motivo']);
        self::assertArrayNotHasKey('unidade_medida', $payload);
    }

    public function test_http_adapter_posts_without_retry_and_updates_both_resources(): void
    {
        config(['hongayetu_facturacao.api_url' => 'https://billing.test', 'hongayetu_facturacao.retry' => 4]);
        Http::fake(['*' => Http::response(['estado' => 'ok', 'data' => ['id' => 10]], 201)]);
        $client = new HttpHongayetuFacturacaoClient;
        $credentials = ['api_token' => 'test-token'];
        $payload = ['nome' => 'Artigo', 'preco' => 5000];
        $client->criarProduto($payload, [], $credentials);
        $client->criarServico($payload, [], $credentials);
        $client->actualizarProduto(10, $payload, [], $credentials);
        $client->actualizarServico(10, $payload, [], $credentials);
        foreach (['produtos', 'servicos'] as $resource) {
            Http::assertSent(fn ($r) => $r->url() === 'https://billing.test/facturacao/'.$resource && $r->method() === 'POST' && $r['preco'] === 5000);
            Http::assertSent(fn ($r) => $r->url() === 'https://billing.test/facturacao/'.$resource.'/10' && $r->method() === 'PUT');
        }
        Http::fake(['*' => Http::response(['message' => 'Failure'], 500)]);
        try {
            $client->criarProduto($payload, [], $credentials);
        } catch (FacturaExternaFalhouException) {
        }
        Http::assertSentCount(1);
    }
}
