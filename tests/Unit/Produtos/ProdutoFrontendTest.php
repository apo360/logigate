<?php

namespace Tests\Unit\Produtos;

use App\Domains\Produtos\Repositories\EloquentProdutoRepository;
use App\Livewire\Produtos\Form;
use App\Livewire\Produtos\Show;
use App\Livewire\Tables\ServicosTable;
use App\Models\Empresa;
use App\Models\ProductPrice;
use App\Models\Produto;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** Only SQLite memory is used; never refresh or migrate the configured business database. */
class ProdutoFrontendTest extends TestCase
{
    private bool $allowed = true;

    private Empresa $empresa;

    public function createApplication()
    {
        $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
        $app->afterBootstrapping(LoadConfiguration::class, function ($app): void {
            $compiled = sys_get_temp_dir().'/logigate-product-ui-tests-'.getmypid();
            if (! is_dir($compiled)) {
                mkdir($compiled, 0777, true);
            }
            $app['config']->set([
                'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
                'cache.default' => 'array', 'session.driver' => 'array', 'queue.default' => 'sync',
                'audit.enabled' => false, 'logging.default' => 'null',
                'view.compiled' => $compiled,
                'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite', DB::connection()->getDriverName());
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        Http::preventStrayRequests();
        Log::spy();
        $this->schema();
        $user = User::withoutEvents(fn () => User::forceCreate(['id' => 1, 'name' => 'Test User', 'email' => 'ui@example.test', 'password' => 'unused']));
        $this->empresa = Empresa::withoutEvents(fn () => Empresa::forceCreate(['id' => 1, 'Empresa' => 'UI Company']));
        Empresa::withoutEvents(fn () => Empresa::forceCreate(['id' => 2, 'Empresa' => 'Foreign Company']));
        DB::table('empresa_users')->insert(['user_id' => 1, 'empresa_id' => 1]);
        $this->actingAs($user)->withSession(['empresa_id' => 1]);
        Gate::before(fn () => $this->allowed);
    }

    private function schema(): void
    {
        Schema::create('users', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
            $t->string('email');
            $t->string('password');
            $t->timestamps();
        });
        Schema::create('empresas', function (Blueprint $t): void {
            $t->id();
            $t->string('Empresa');
            $t->timestamps();
        });
        Schema::create('empresa_users', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('empresa_id');
            $t->string('conta')->nullable();
            $t->string('role')->nullable();
            $t->timestamps();
        });
        (require dirname(__DIR__, 3).'/database/migrations/2024_06_06_042304_create_permission_tables.php')->up();
        foreach (['2024_07_27_165714_create_produtos_table.php', '2024_07_27_191313_create_product_prices_table.php', '2025_11_23_124916_create_product_historie_table.php', '2025_11_23_104238_create_product_price_logs_table.php'] as $file) {
            (require dirname(__DIR__, 3).'/database/migrations/'.$file)->up();
        }
        Schema::table('produtos', function (Blueprint $t): void {
            $t->timestamp('discontinued_at')->nullable();
        });
        Schema::table('product_prices', function (Blueprint $t): void {
            $t->float('dedutivel_iva')->default(0);
            $t->boolean('ativo')->default(true);
            $t->string('motivo_alteracao')->nullable();
            $t->unsignedBigInteger('alterado_por')->nullable();
            $t->string('origem')->nullable();
        });
        Schema::create('product_types', function (Blueprint $t): void {
            $t->id();
            $t->string('code');
            $t->string('name');
        });
        Schema::create('product_groups', function (Blueprint $t): void {
            $t->id();
            $t->string('descricao');
        });
        Schema::create('tax_tables', function (Blueprint $t): void {
            $t->id();
            $t->string('TaxType');
            $t->string('TaxCode');
            $t->string('Description');
            $t->decimal('TaxPercentage');
        });
        Schema::create('product_exemption_reasons', function (Blueprint $t): void {
            $t->id();
            $t->string('code');
            $t->string('name');
        });
        Schema::create('sales_line', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('productID');
        });
        (require dirname(__DIR__, 3).'/database/migrations/2026_11_30_000001_create_external_product_mappings_table.php')->up();
        DB::table('product_types')->insert([['code' => 'S', 'name' => 'Serviço'], ['code' => 'P', 'name' => 'Produto']]);
        DB::table('product_groups')->insert(['id' => 1, 'descricao' => 'Operação']);
        DB::table('tax_tables')->insert(['id' => 1, 'TaxType' => 'IVA', 'TaxCode' => 'NOR', 'Description' => 'Taxa normal', 'TaxPercentage' => 14]);
    }

    private function product(string $name, int $empresa = 1, string $type = 'S', int $status = 1): Produto
    {
        return Produto::withoutEvents(fn () => Produto::create([
            'empresa_id' => $empresa, 'ProductType' => $type, 'ProductCode' => 'CODE-'.uniqid(),
            'ProductDescription' => $name, 'ProductNumberCode' => '123456', 'ProductGroup' => '1', 'status' => $status,
        ]));
    }

    public function test_listing_search_filters_and_company_isolation(): void
    {
        $this->product('Despacho Marítimo');
        $this->product('Carga aérea', 1, 'P', 0);
        $this->product('Segredo estrangeiro', 2);
        Livewire::test(ServicosTable::class)->assertSee('Despacho Marítimo')->assertSee('Carga aérea')->assertDontSee('Segredo estrangeiro')
            ->set('search', 'Despacho')->assertSee('Despacho Marítimo')->assertDontSee('Carga aérea')
            ->call('clearFilters')->set('status', '0')->assertSee('Carga aérea')->assertDontSee('Despacho Marítimo')
            ->set('productType', 'S')->assertSee('Nenhum artigo corresponde à pesquisa');
    }

    public function test_tax_filter_uses_percentage_and_sort_uses_persisted_price(): void
    {
        foreach (['Caro' => 228, 'Barato' => 114] as $name => $price) {
            $produto = $this->product($name);
            ProductPrice::withoutEvents(fn () => ProductPrice::create(['fk_product' => $produto->id, 'unidade' => 'UN', 'custo' => 0, 'venda' => $price, 'venda_sem_iva' => $price / 1.14, 'lucro' => $price, 'taxID' => '1', 'imposto' => 14, 'reasonID' => 0, 'taxAmount' => 0]));
        }
        $result = (new EloquentProdutoRepository)->paginateForEmpresa($this->empresa, ['taxa' => '14', 'sortField' => 'price.venda', 'sortDirection' => 'asc']);
        self::assertSame(['Barato', 'Caro'], $result->pluck('ProductDescription')->all());
        self::assertSame(0, (new EloquentProdutoRepository)->paginateForEmpresa($this->empresa, ['taxa' => '0'])->total());
    }

    public function test_create_validates_and_persists_with_correct_vat_and_no_category(): void
    {
        Livewire::test(Form::class)->call('save')->assertHasErrors(['form.ProductCode', 'form.ProductDescription', 'form.taxID', 'form.venda']);
        Livewire::test(Form::class)->set('form.ProductCode', 'SRV-NEW')->set('form.ProductDescription', 'Novo despacho')
            ->set('form.venda', '1140')->set('form.taxID', '1')->call('save')->assertHasNoErrors()->assertRedirect();
        $produto = Produto::where('ProductCode', 'SRV-NEW')->firstOrFail();
        self::assertSame(1, (int) $produto->empresa_id);
        self::assertSame('', $produto->ProductGroup);
        self::assertEquals(1000, $produto->price->venda_sem_iva);
        self::assertEquals(140, $produto->price->taxAmount);
    }

    public function test_duplicate_code_is_rejected_within_company(): void
    {
        $produto = $this->product('Existente');
        Livewire::test(Form::class)->set('form.ProductCode', $produto->ProductCode)->call('save')->assertHasErrors(['form.ProductCode' => 'unique']);
    }

    public function test_show_handles_product_without_price_and_denies_foreign_product(): void
    {
        $produto = $this->product('Sem preço');
        Livewire::test(Show::class, ['produtoId' => $produto->id])->assertSee('Sem preço')->assertSee('ainda não está configurado');
        $foreign = $this->product('Estrangeiro', 2);
        $this->expectException(ModelNotFoundException::class);
        Livewire::test(Show::class, ['produtoId' => $foreign->id]);
    }

    public function test_component_requires_permission_and_rejects_stale_company_snapshot(): void
    {
        $this->allowed = false;
        Livewire::test(Form::class)->assertForbidden();
        $this->allowed = true;
        $component = Livewire::test(ServicosTable::class);
        session()->put('empresa_id', 2);
        $component->call('clearFilters')->assertForbidden();
    }

    public function test_show_price_form_validates_before_writing(): void
    {
        $produto = $this->product('Detalhes');
        Livewire::test(Show::class, ['produtoId' => $produto->id])->call('openPriceForm')->assertSet('showPriceForm', true)
            ->set('newPrice', '-1')->call('savePrice')->assertHasErrors(['newPrice', 'priceReason']);
    }

    public function test_edit_updates_metadata_and_price_dialog_persists_history(): void
    {
        $produto = $this->product('Artigo inicial');
        ProductPrice::create(['fk_product' => $produto->id, 'unidade' => 'UN', 'custo' => 0, 'venda' => 1140, 'venda_sem_iva' => 1000, 'lucro' => 1140, 'taxID' => '1', 'imposto' => 14, 'reasonID' => 0, 'taxAmount' => 140]);
        Livewire::test(Form::class, ['produtoId' => $produto->id])->set('form.ProductDescription', 'Artigo actualizado')->call('save')->assertHasNoErrors()->assertRedirect();
        self::assertSame('Artigo actualizado', $produto->fresh()->ProductDescription);
        Livewire::test(Show::class, ['produtoId' => $produto->id])->call('openPriceForm')->set('newPrice', '1254')->set('priceReason', 'Revisão anual')->call('savePrice')->assertHasNoErrors()->assertSet('showPriceForm', false)->assertSee('Revisão anual');
        self::assertEquals(1100, $produto->fresh()->price->venda_sem_iva);
    }

    public function test_render_preview_artifacts_when_requested(): void
    {
        if (! getenv('PRODUCT_UI_PREVIEWS')) {
            self::assertTrue(true);

            return;
        }
        $produto = $this->product('Despacho aduaneiro de importação');
        $this->product('Consultoria e classificação pautal');
        $this->product('Gestão documental', 1, 'P', 0);
        ProductPrice::create(['fk_product' => $produto->id, 'unidade' => 'UN', 'custo' => 2000, 'venda' => 11400, 'venda_sem_iva' => 10000, 'lucro' => 9400, 'taxID' => '1', 'imposto' => 14, 'reasonID' => 0, 'taxAmount' => 1400]);
        $components = [
            'catalogue' => Livewire::test(ServicosTable::class),
            'create' => Livewire::test(Form::class)->set('form.ProductDescription', 'Despacho aduaneiro de importação')->set('form.venda', '11400')->set('form.taxID', '1'),
            'show' => Livewire::test(Show::class, ['produtoId' => $produto->id]),
        ];
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $css = 'http://127.0.0.1:8000/build/'.$manifest['resources/css/app.css']['file'];
        $directory = getenv('PRODUCT_UI_PREVIEWS');
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        foreach ($components as $name => $component) {
            $html = '<!doctype html><html lang="pt-AO"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="'.$css.'"><style>body{margin:0;padding:30px;background:#f5f7fb;font-family:Arial,sans-serif}@media(max-width:600px){body{padding:16px}}</style></head><body>'.$component->html().'</body></html>';
            file_put_contents($directory.'/'.$name.'.html', $html);
        }
        self::assertFileExists($directory.'/create.html');
    }
}
