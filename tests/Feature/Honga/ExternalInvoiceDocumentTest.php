<?php

namespace Tests\Feature\Honga;

use App\Livewire\Integracoes\FacturacaoHongayetuEmitirFt;
use App\Models\Customer;
use App\Models\Empresa;
use App\Models\EmpresaIntegracao;
use App\Models\ExternalInvoice;
use App\Models\ExternalProductMapping;
use App\Models\ProductPrice;
use App\Models\Produto;
use App\Models\TaxTable;
use App\Models\User;
use App\Support\CompanyRbac;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExternalInvoiceDocumentTest extends TestCase
{
    use DatabaseTransactions;

    private function setupInvoice(): array
    {
        $this->assertSame(getenv('V1_TEST_DATABASE') ?: 'logigate_testing', config('database.connections.mysql.database'));
        Http::preventStrayRequests();
        config(['hongayetu_facturacao.api_url' => 'https://central.test/logigate/v1']);
        $user = User::create(['name' => 'Invoice test', 'email' => Str::uuid().'@example.test', 'password' => 'password']);
        $empresa = Empresa::create(['Empresa' => 'Invoice '.Str::uuid(), 'NIF' => (string) random_int(1000000000, 9999999999), 'Endereco_completo' => 'Luanda']);
        $user->empresas()->attach($empresa->id);
        $this->actingAs($user);
        TenantContext::setEmpresa($user, $empresa);
        CompanyRbac::within($empresa->id, function () use ($user, $empresa) {
            $role = Role::query()->create(['name' => 'Administrador', 'guard_name' => 'web', 'empresa_id' => $empresa->id]);
            $role->syncPermissions(collect(['invoices.view', 'invoices.update'])->map(fn ($name) => Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'])));
            $user->assignRole($role);
        });
        $integration = EmpresaIntegracao::create(['empresa_id' => $empresa->id, 'tipo' => 'facturacao', 'provedor' => 'hongayetu_facturacao', 'estado' => 'activo', 'config' => []]);
        $integration->setCredentials(['api_token' => 'test-token']);
        $integration->save();
        $customer = Customer::create(['empresa_id' => $empresa->id, 'CustomerID' => Str::random(16), 'CustomerTaxID' => (string) random_int(1000000000, 9999999999), 'CompanyName' => 'Fictício', 'Telephone' => '923456789', 'CustomerType' => 'Empresa', 'SelfBillingIndicator' => 0]);
        $invoice = ExternalInvoice::create(['customer_id' => $customer->id, 'empresa_id' => $empresa->id, 'empresa_integracao_id' => $integration->id, 'provider' => 'hongayetu_facturacao', 'document_type' => 'FT', 'api_tipo' => 1, 'status' => 'issued', 'external_invoice_id' => 700, 'external_invoice_number' => 'FT TEST/1', 'currency' => 'AOA', 'moeda' => 0, 'gross_total' => 1140]);

        return [$user, $empresa, $integration, $invoice];
    }

    public function test_pdf_uses_company_credentials_and_returns_pdf_inline(): void
    {
        [,,,$invoice] = $this->setupInvoice();
        Http::fake(['central.test/logigate/v1/facturacao/facturas/700/pdf*' => Http::response('%PDF-1.4 test', 200, ['Content-Type' => 'application/pdf'])]);
        $this->get(route('integracoes.facturacao-hongayetu.pdf', $invoice->id))->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-1.4', false);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_cancellation_checks_remote_state_and_repeated_submission_does_not_duplicate(): void
    {
        [,,,$invoice] = $this->setupInvoice();
        Http::fake([
            'central.test/logigate/v1/facturacao/facturas/700' => Http::sequence()->push(['estado' => 'ok', 'data' => ['id' => 700, 'estado' => 0]])->push(['estado' => 'ok', 'data' => ['id' => 700, 'estado' => 2]]),
            'central.test/logigate/v1/facturacao/facturas/700/anular' => Http::response(['estado' => 'ok', 'data' => ['id' => 700]]),
        ]);
        $data = ['tipo' => 'RETIFICAÇÃO', 'texto' => 'Prova de anulação'];
        $this->post(route('integracoes.facturacao-hongayetu.anular', $invoice->id), $data)->assertRedirect(route('integracoes.facturacao-hongayetu.facturas'));
        $this->assertSame('cancelled', $invoice->fresh()->status);
        $this->assertNotNull($invoice->fresh()->cancelled_at);
        $this->post(route('integracoes.facturacao-hongayetu.anular', $invoice->id), $data)->assertRedirect();
        Http::assertSentCount(3);
    }

    public function test_another_company_invoice_is_inaccessible(): void
    {
        [,$empresa,,$invoice] = $this->setupInvoice();
        $other = Empresa::create(['Empresa' => 'Other '.Str::uuid(), 'NIF' => (string) random_int(1000000000, 9999999999), 'Endereco_completo' => 'Luanda']);
        $invoice->update(['empresa_id' => $other->id]);
        $this->get(route('integracoes.facturacao-hongayetu.pdf', $invoice->id))->assertNotFound();
        $this->post(route('integracoes.facturacao-hongayetu.anular', $invoice->id), ['tipo' => 'RETIFICAÇÃO', 'texto' => 'test'])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_item_selection_uses_the_integration_mapping_and_net_price(): void
    {
        [$user,$empresa,$integration,$invoice] = $this->setupInvoice();
        $tax = TaxTable::create(['TaxType' => 'IVA', 'TaxCode' => 'NOR', 'TaxCountryRegion' => 'AO', 'Description' => 'Test', 'TaxPercentage' => 14]);
        $product = Produto::create(['empresa_id' => $empresa->id, 'ProductType' => 'S', 'ProductGroup' => '', 'ProductCode' => '123', 'ProductNumberCode' => '123', 'ProductDescription' => 'Test service', 'status' => 1]);
        ProductPrice::create(['fk_product' => $product->id, 'venda' => 1140, 'venda_sem_iva' => 1000, 'custo' => 0, 'taxID' => $tax->id, 'imposto' => 14, 'reasonID' => '0', 'unidade' => 'UN', 'ativo' => 1]);
        ExternalProductMapping::create(['empresa_id' => $empresa->id, 'empresa_integracao_id' => $integration->id, 'produto_id' => $product->id, 'provider' => 'hongayetu_facturacao', 'product_type' => 'S', 'external_product_id' => 901]);
        $component = Livewire::test(FacturacaoHongayetuEmitirFt::class)->call('selectProdutoServico', 0, 'product:'.$product->id)->assertSet('form.linhas.0.external_artigo_id', '901')->assertSet('form.linhas.0.preco', 1000.0);
        // Use the selection action exposed by the catalogue modal.
        $component->call('adicionarClienteNaLista', $invoice->customer_id)->assertSet('form.customer_id', (string) $invoice->customer_id)->assertSet('form.cliente_nome', 'Fictício');
        $options = $component->get('produtosServicos');
        $this->assertSame('901', $options[0]['external_artigo_id']);
        $this->assertSame(1000.0, (float) $options[0]['price']);
        $this->assertSame(14.0, (float) $options[0]['taxa']);
    }
}
