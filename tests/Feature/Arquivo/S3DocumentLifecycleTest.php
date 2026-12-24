<?php

namespace Tests\Feature\Arquivo;

use App\Application\Arquivo\Actions\CriarArquivoPastaAction;
use App\Application\Arquivo\Actions\DeleteDocumentoAction;
use App\Application\Arquivo\Actions\GerarUrlAssinadaAction;
use App\Application\Arquivo\Actions\UploadDocumentoAction;
use App\Application\Arquivo\DTOs\UploadDocumentoDTO;
use App\Domains\Arquivo\Enums\DocumentoCategoriaEnum;
use App\Domains\Arquivo\Enums\DocumentoContextoEnum;
use App\Livewire\Arquivo\ArquivoIndex;
use App\Models\DocumentoArquivo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Processo\ProcessoTestFixtures;
use Tests\TestCase;

class S3DocumentLifecycleTest extends TestCase
{
    use DatabaseTransactions;
    use ProcessoTestFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame('logigate_testing', DB::connection()->getDatabaseName());
        config(['filesystems.disks.s3' => [
            'driver' => 's3', 'key' => 'test', 'secret' => 'test', 'region' => 'us-east-1', 'bucket' => 'test-bucket',
        ]]);
        Storage::fake('s3');
        Storage::disk('s3')->buildTemporaryUrlsUsing(fn ($path, $expires) => 'https://s3.example.test/'.$path.'?expires='.$expires->timestamp);
    }

    public function test_document_lifecycle_folder_upload_download_and_retained_deletion(): void
    {
        [$user, $empresa] = $this->createTenant('S3-LIFE-'.uniqid());
        $this->grantTenantPermissions($user, ['documents.create', 'documents.view', 'documents.download', 'documents.delete', 'arquivo.view']);
        $this->signInTenant($user);
        $folder = app(CriarArquivoPastaAction::class)->execute($empresa, $user, 'Contratos');
        $file = UploadedFile::fake()->createWithContent('contrato.txt', 'Contrato de teste S3');
        $document = app(UploadDocumentoAction::class)->execute(new UploadDocumentoDTO(
            file: $file, contexto: DocumentoContextoEnum::EMPRESA, categoria: DocumentoCategoriaEnum::DOCUMENTOS,
            entidadeId: $empresa->id, uploadedBy: $user->id, folderId: $folder->id,
        ));

        Storage::disk('s3')->assertExists($document->storage_key);
        self::assertSame('Contrato de teste S3', Storage::disk('s3')->get($document->storage_key));
        self::assertSame($folder->id, $document->folder_id);
        self::assertSame(hash('sha256', 'Contrato de teste S3'), $document->sha256_hash);
        self::assertStringContainsString('/contratos/documentos/', $document->storage_key);
        $url = app(GerarUrlAssinadaAction::class)->execute($document->id, $user);
        self::assertStringContainsString('https://s3.example.test/', $url);
        $this->get(route('documentos-arquivo.download', $document))->assertRedirect($url);
        Livewire::test(ArquivoIndex::class)->assertSee('contrato.txt');

        app(DeleteDocumentoAction::class)->execute($document->id, $user);
        $this->assertSoftDeleted('documentos_arquivos', ['id' => $document->id]);
        self::assertNotNull(DocumentoArquivo::withTrashed()->findOrFail($document->id)->retention_until);
        Storage::disk('s3')->assertExists($document->storage_key);
    }

    public function test_failed_upload_does_not_create_document_metadata(): void
    {
        [$user, $empresa] = $this->createTenant('S3-FAIL-'.uniqid());
        $this->grantTenantPermissions($user, ['documents.create']);
        $this->signInTenant($user);
        $before = DocumentoArquivo::count();
        $disk = \Mockery::mock();
        $disk->shouldReceive('put')->once()->andReturn(false);
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);
        try {
            app(UploadDocumentoAction::class)->execute(new UploadDocumentoDTO(
                file: UploadedFile::fake()->createWithContent('test.txt', 'test'),
                contexto: DocumentoContextoEnum::EMPRESA, categoria: DocumentoCategoriaEnum::DOCUMENTOS,
                entidadeId: $empresa->id, uploadedBy: $user->id,
            ));
            self::fail('Expected upload failure');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('Falha ao gravar', $exception->getMessage());
        }
        self::assertSame($before, DocumentoArquivo::count());
    }

    public function test_ui_upload_and_download_use_local_staging_and_attachment(): void
    {
        config(['filesystems.default' => 's3']);
        self::assertFalse(\Livewire\Features\SupportFileUploads\FileUploadConfiguration::isUsingS3());
        [$user, $empresa] = $this->createTenant('S3-UI-'.uniqid());
        $this->grantTenantPermissions($user, ['documents.create', 'documents.view', 'documents.download', 'documents.delete', 'arquivo.view']);
        $this->signInTenant($user);

        Livewire::test(ArquivoIndex::class)
            ->assertSeeHtml('wire:submit.prevent="uploadDocumentos"')
            ->set('files', [UploadedFile::fake()->createWithContent('prova.txt', 'Conteudo da prova')])
            ->call('uploadDocumentos')
            ->assertHasNoErrors()
            ->assertSee('prova.txt')
            ->assertSee('Abrir');

        $document = DocumentoArquivo::where('empresa_id', $empresa->id)->where('nome_original', 'prova.txt')->sole();
        self::assertSame('Conteudo da prova', Storage::disk('s3')->get($document->storage_key));

        $signedOptions = null;
        Storage::disk('s3')->buildTemporaryUrlsUsing(function ($path, $expires, $options) use (&$signedOptions) {
            $signedOptions = $options;
            return 'https://s3.example.test/'.$path;
        });
        $this->get(route('documentos-arquivo.preview', $document))->assertRedirect();
        self::assertSame([], $signedOptions);
        $this->get(route('documentos-arquivo.download', $document))->assertRedirect();
        self::assertStringStartsWith('attachment;', $signedOptions['ResponseContentDisposition']);
        self::assertStringContainsString('prova.txt', $signedOptions['ResponseContentDisposition']);
    }
}
