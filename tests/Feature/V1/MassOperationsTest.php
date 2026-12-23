<?php

namespace Tests\Feature\V1;

use App\Application\Arquivo\Services\FileStorageService;
use App\Application\Licenciamento\Actions\ConstituirProcessoAction;
use App\Application\Mercadoria\Actions\CriarMercadoriaAction;
use App\Application\Mercadoria\DTOs\MercadoriaData;
use App\Domains\Arquivo\ValueObjects\S3Path;
use App\Imports\CustomersImport;
use App\Models\PautaAduaneira;
use App\Support\TenantContext;
use Tests\Feature\Licenciamento\LicenciamentoTestSupport;
use Tests\Feature\Processo\ProcessoTestFixtures;
use Tests\Support\IsolatedDatabaseTestCase;

class MassOperationsTest extends IsolatedDatabaseTestCase
{
    use ProcessoTestFixtures, LicenciamentoTestSupport;

    private function company(string $suffix): array
    {
        self::assertNotFalse(getenv('V1_TEST_DATABASE'), 'Executar apenas no clone descartável.');
        [$actor, $company] = $this->createTenant($suffix);
        $this->actingAs($actor);
        TenantContext::setEmpresa($actor, $company);
        $this->grantTenantPermissions($actor, ['customers.create', 'mercadorias.create', 'licenciamentos.update', 'processos.create']);
        return [$actor, $company];
    }

    public function test_imports_1000_customers_across_five_companies_and_rejects_invalid_and_foreign_rows(): void
    {
        $firstNif = null;
        foreach (range(1, 5) as $tenant) {
            [$actor, $company] = $this->company('BULK-CLIENT-'.$tenant);
            $rows = [];
            foreach (range(1, 200) as $index) {
                $nif = (string) (9500000000 + $tenant * 1000 + $index);
                $rows[] = ['customertaxid' => $nif, 'companyname' => 'Cliente fictício lote '.$tenant.'-'.$index,
                    'customertype' => 'Empresa', 'telephone' => '923456789', 'tipocliente' => 'importador'];
                if ($firstNif === null) { $firstNif = $nif; }
            }
            foreach (range(1, 10) as $index) {
                $rows[] = ['customertaxid' => '1', 'companyname' => 'Inválido '.$index, 'telephone' => '1'];
            }
            $import = new CustomersImport($company, $actor);
            $import->collection(collect($rows));
            $result = $import->result->toArray();
            self::assertSame(200, $result['accepted'], json_encode($result));
            self::assertSame(10, $result['rejected']);
            self::assertSame(200, $company->customers()->count());
            if ($tenant > 1) {
                $foreign = new CustomersImport($company, $actor);
                $foreign->collection(collect([['customertaxid' => $firstNif, 'companyname' => 'Tentativa de associação indevida',
                    'customertype' => 'Empresa', 'telephone' => '923456789', 'tipocliente' => 'importador']]));
                self::assertSame(0, $foreign->result->toArray()['accepted']);
                self::assertSame(1, $foreign->result->toArray()['rejected']);
                self::assertSame(200, $company->customers()->count());
            }
        }
    }

    public function test_converts_100_licenses_with_300_goods_without_duplicate_processes(): void
    {
        $this->app->bind(FileStorageService::class, fn () => new class extends FileStorageService {
            public function createDirectory(S3Path $path): void {}
        });
        PautaAduaneira::firstOrCreate(['codigo' => '0203.11.00'], ['descricao' => 'Mercadoria fictícia', 'uq' => 'kg',
            'rg' => 0, 'sadc' => 0, 'ua' => 0, 'iva' => 0, 'ieq' => 0, 'requisitos' => '0', 'observacao' => '0']);
        \Illuminate\Support\Facades\DB::table('regiao_aduaneiras')->insertOrIgnore(['codigo' => '11', 'abrev' => 'IM', 'descricao' => 'Importação de teste em lote']);
        $processIds = [];
        foreach (range(1, 5) as $tenant) {
            [$actor, $company] = $this->company('BULK-LIC-'.$tenant);
            foreach (range(1, 20) as $index) {
                $license = $this->createLicenciamentoFor($company, $actor, 'BULK-'.$tenant.'-'.$index);
                foreach (range(1, 3) as $line) {
                    app(CriarMercadoriaAction::class)->execute(MercadoriaData::fromLivewire([
                        'codigo_aduaneiro' => '0203.11.00', 'descricao' => 'Linha '.$line, 'unidade' => 'Kg',
                        'quantidade' => 1, 'peso' => 2, 'preco_unitario' => 100,
                    ], 'licenciamento', $license->id));
                }
                $license->update(['txt_gerado' => true, 'porto_origem' => 'LAD', 'codigo_banco' => '0040']);
                $process = app(ConstituirProcessoAction::class)->execute($license->fresh());
                $repeated = app(ConstituirProcessoAction::class)->execute($license->fresh());
                self::assertSame($process->id, $repeated->id);
                self::assertSame((int) $company->id, (int) $process->empresa_id);
                self::assertSame(3, $license->mercadorias()->where('Fk_Importacao', $process->id)->count());
                self::assertSame(300.0, $process->totaisMercadorias()['fob']);
                self::assertSame(6.0, $process->totaisMercadorias()['peso']);
                $processIds[] = $process->id;
            }
        }
        self::assertCount(100, array_unique($processIds));
    }
}
