<?php

namespace Tests\Feature\Arquivo;

use App\Application\Arquivo\Actions\UploadDocumentoAction;
use App\Application\Arquivo\Actions\UploadDocumentoClientePortalAction;
use App\Application\Arquivo\DTOs\UploadDocumentoDTO;
use App\Application\Arquivo\Repositories\DocumentoRepositoryInterface;
use App\Application\Arquivo\Services\EmpresaLogoUrlService;
use App\Application\Arquivo\Services\FileStorageService;
use App\Domains\Arquivo\Enums\DocumentoCategoriaEnum;
use App\Domains\Arquivo\Enums\DocumentoContextoEnum;
use App\Domains\Empresa\Actions\AtualizarLogotipoEmpresaAction;
use App\Domains\Empresa\Repositories\EmpresaRepositoryInterface;
use App\Livewire\Empresa\EmpresaLogo;
use App\Models\ClientePortal;
use App\Models\DocumentoArquivo;
use App\Services\FileService;
use App\Support\CompanyRbac;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\Feature\Processo\ProcessoTestFixtures;
use Tests\TestCase;

class S3FailureRecoveryTest extends TestCase
{
    use DatabaseTransactions;
    use ProcessoTestFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame('logigate_testing', DB::connection()->getDatabaseName());
        config(['filesystems.disks.s3' => [
            'driver' => 's3', 'key' => 'test', 'secret' => 'test', 'region' => 'us-east-1', 'bucket' => 'test-bucket', 'url' => 'https://s3.test',
        ]]);
        Storage::fake('s3');
        Storage::disk('s3')->buildTemporaryUrlsUsing(fn ($path) => 'https://s3.test/'.$path.'?signed=temporary');
    }

    private function actor(): array
    {
        [$user, $empresa] = $this->createTenant('S3-REC-'.uniqid());
        CompanyRbac::within((int) $empresa->id, function () use ($user, $empresa): void {
            $role = Role::query()->create(['name' => 'Administrador', 'guard_name' => 'web', 'empresa_id' => $empresa->id]);
            $user->assignRole($role);
        });
        $this->grantTenantPermissions($user, ['documents.create', 'empresas.update']);
        $this->signInTenant($user);

        return [$user, $empresa];
    }

    private function failMetadataSave(): void
    {
        $repository = app(DocumentoRepositoryInterface::class);
        $mock = Mockery::mock(DocumentoRepositoryInterface::class);
        $mock->shouldReceive('create')->once()->andReturnUsing(function ($data) use ($repository) {
            $repository->create($data);
            throw new \RuntimeException('metadata save failed');
        });
        $this->app->instance(DocumentoRepositoryInterface::class, $mock);
    }

    public function test_database_failure_rolls_back_metadata_and_removes_uploaded_object(): void
    {
        [$user, $empresa] = $this->actor();
        $before = DocumentoArquivo::count();
        $this->failMetadataSave();
        try {
            app(UploadDocumentoAction::class)->execute(new UploadDocumentoDTO(
                file: UploadedFile::fake()->createWithContent('test.txt', 'test'),
                contexto: DocumentoContextoEnum::EMPRESA, categoria: DocumentoCategoriaEnum::DOCUMENTOS,
                entidadeId: $empresa->id, uploadedBy: $user->id,
            ));
            self::fail('Expected metadata failure');
        } catch (\RuntimeException $exception) {
            self::assertSame('metadata save failed', $exception->getMessage());
        }
        self::assertSame($before, DocumentoArquivo::count());
        self::assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_portal_database_failure_also_cleans_uploaded_object(): void
    {
        [$user, $empresa] = $this->actor();
        $customer = $this->createCustomer($empresa, $user, 'S3P'.substr(uniqid(), -6));
        $portal = ClientePortal::create([
            'customer_id' => $customer->id, 'empresa_id' => $empresa->id, 'is_active' => true,
            'username' => 's3-'.uniqid(), 'password' => 'test-password',
        ]);
        $before = DocumentoArquivo::count();
        $this->failMetadataSave();
        try {
            app(UploadDocumentoClientePortalAction::class)->execute($portal,
                UploadedFile::fake()->createWithContent('test.txt', 'test'), DocumentoCategoriaEnum::DOCUMENTOS);
            self::fail('Expected metadata failure');
        } catch (\RuntimeException $exception) {
            self::assertSame('metadata save failed', $exception->getMessage());
        }
        self::assertSame($before, DocumentoArquivo::count());
        self::assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_failed_logo_upload_keeps_previous_logo_and_shows_safe_error(): void
    {
        [$user, $empresa] = $this->actor();
        $oldPath = 'empresa/'.$empresa->id.'/logotipos/old.png';
        Storage::disk('s3')->put($oldPath, 'old-logo');
        $empresa->forceFill(['Logotipo' => 'https://s3.test/'.$oldPath])->save();
        $storage = Mockery::mock(FileStorageService::class)->makePartial();
        $storage->shouldReceive('put')->once()->andThrow(new \RuntimeException('secret AWS request details'));
        $this->app->instance(FileStorageService::class, $storage);

        Livewire::test(EmpresaLogo::class, ['empresa' => $empresa])
            ->set('logotipo', UploadedFile::fake()->image('new.png'))
            ->call('save')->assertStatus(200)->assertSee('Não foi possível enviar o documento.')->assertDontSee('secret AWS request details');

        self::assertSame('https://s3.test/'.$oldPath, $empresa->fresh()->Logotipo);
        Storage::disk('s3')->assertExists($oldPath);
    }

    public function test_failed_logo_database_update_preserves_old_logo_and_removes_new_one(): void
    {
        [$user, $empresa] = $this->actor();
        $oldPath = 'empresa/'.$empresa->id.'/logotipos/old.png';
        Storage::disk('s3')->put($oldPath, 'old-logo');
        $empresa->forceFill(['Logotipo' => 'https://s3.test/'.$oldPath])->save();
        $repository = app(EmpresaRepositoryInterface::class);
        $mock = Mockery::mock(EmpresaRepositoryInterface::class);
        $mock->shouldReceive('update')->once()->andReturnUsing(function ($empresa, $attributes) use ($repository) {
            $repository->update($empresa, $attributes);
            throw new \RuntimeException('logo save failed');
        });
        $this->app->instance(EmpresaRepositoryInterface::class, $mock);

        try {
            app(AtualizarLogotipoEmpresaAction::class)->execute($user, $empresa, UploadedFile::fake()->image('new.png'));
            self::fail('Expected logo metadata failure');
        } catch (\RuntimeException $exception) {
            self::assertSame('logo save failed', $exception->getMessage());
        }
        self::assertSame('https://s3.test/'.$oldPath, $empresa->fresh()->Logotipo);
        self::assertSame([$oldPath], Storage::disk('s3')->allFiles());
    }

    public function test_private_logo_uses_temporary_url_and_rejects_foreign_or_traversal_paths(): void
    {
        [, $empresa] = $this->actor();
        $path = 'empresa/'.$empresa->id.'/logotipos/old.png';
        $empresa->Logotipo = 'https://s3.test/'.$path;
        $service = app(EmpresaLogoUrlService::class);
        self::assertSame('https://s3.test/'.$path.'?signed=temporary', $service->url($empresa));
        foreach (['https://foreign.test/'.$path, 'https://s3.test/empresa/999999/logotipos/logo.png',
            'https://s3.test/'.$path.'/../other.png'] as $url) {
            $empresa->Logotipo = $url;
            self::assertNull($service->path($empresa));
        }
    }

    public function test_legacy_bulk_requires_manage_permission_before_storage_access(): void
    {
        $this->actor();
        $service = Mockery::mock(FileService::class);
        $service->shouldNotReceive('bulkAction');
        $this->app->instance(FileService::class, $service);
        $this->post(route('arquivos.bulkActions'), ['files' => ['a.txt'], 'action' => 'delete'])->assertForbidden();
    }

    public function test_bulk_storage_failure_does_not_expose_technical_details(): void
    {
        [$user] = $this->actor();
        $this->grantTenantPermissions($user, ['arquivo.manage']);
        $service = Mockery::mock(FileService::class);
        $service->shouldReceive('bulkAction')->once()->andThrow(new \RuntimeException('secret AWS request details'));
        $this->app->instance(FileService::class, $service);
        $this->from('/arquivos')->post(route('arquivos.bulkActions'), ['files' => ['a.txt'], 'action' => 'delete'])
            ->assertRedirect('/arquivos')->assertSessionHas('error', 'Não foi possível concluir a operação. Verifique os ficheiros e tente novamente.');
    }

    public function test_cleanup_failure_preserves_original_error_and_records_orphan_key(): void
    {
        [$user, $empresa] = $this->actor();
        $this->failMetadataSave();
        $storage = Mockery::mock(FileStorageService::class)->makePartial();
        $storage->shouldReceive('delete')->once()->andThrow(new \RuntimeException('cleanup failed'));
        $this->app->instance(FileStorageService::class, $storage);
        Log::shouldReceive('error')->once()->with('ARQUIVO_UPLOAD_CLEANUP_FAILED',
            Mockery::on(fn ($data) => $data['empresa_id'] === $empresa->id && isset($data['storage_key']) && ! isset($data['message'])));
        try {
            app(UploadDocumentoAction::class)->execute(new UploadDocumentoDTO(
                file: UploadedFile::fake()->createWithContent('test.txt', 'test'),
                contexto: DocumentoContextoEnum::EMPRESA, categoria: DocumentoCategoriaEnum::DOCUMENTOS,
                entidadeId: $empresa->id, uploadedBy: $user->id,
            ));
            self::fail('Expected metadata failure');
        } catch (\RuntimeException $exception) {
            self::assertSame('metadata save failed', $exception->getMessage());
        }
        self::assertCount(1, Storage::disk('s3')->allFiles());
    }

    public function test_old_logo_cleanup_failure_keeps_successfully_saved_new_logo(): void
    {
        [$user, $empresa] = $this->actor();
        $oldPath = 'empresa/'.$empresa->id.'/logotipos/old.png';
        Storage::disk('s3')->put($oldPath, 'old-logo');
        $empresa->forceFill(['Logotipo' => 'https://s3.test/'.$oldPath])->save();
        $storage = Mockery::mock(FileStorageService::class)->makePartial();
        $storage->shouldReceive('delete')->once()->andThrow(new \RuntimeException('cleanup failed'));
        $this->app->instance(FileStorageService::class, $storage);
        Log::shouldReceive('warning')->once()->with('EMPRESA_LOGO_CLEANUP_FAILED', Mockery::type('array'));

        $updated = app(AtualizarLogotipoEmpresaAction::class)->execute($user, $empresa, UploadedFile::fake()->image('new.png'));
        self::assertNotSame('https://s3.test/'.$oldPath, $updated->fresh()->Logotipo);
        self::assertCount(2, Storage::disk('s3')->allFiles());
        Storage::disk('s3')->assertExists($oldPath);
    }

    public function test_invalid_upload_returns_422_without_writing_an_object(): void
    {
        $this->actor();
        $this->withHeader('Accept', 'application/json')->post(route('arquivos.store'), [
            'files' => [UploadedFile::fake()->createWithContent('blocked.php', '<?php echo 1;')],
        ])->assertUnprocessable()->assertJsonPath('error', 'Extensão de documento bloqueada por segurança.');
        self::assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_legacy_upload_without_capability_returns_403(): void
    {
        [$user] = $this->actor();
        $user->revokePermissionTo('documents.create');
        $this->post(route('arquivos.store'), [
            'files' => [UploadedFile::fake()->createWithContent('document.txt', 'test')],
        ])->assertForbidden();
        self::assertSame([], Storage::disk('s3')->allFiles());
    }
}
