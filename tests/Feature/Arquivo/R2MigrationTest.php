<?php

namespace Tests\Feature\Arquivo;

use App\Application\Arquivo\Migration\MigrationJournal;
use App\Application\Arquivo\Services\EmpresaLogoUrlService;
use App\Models\Empresa;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use Tests\Support\MigrationS3Store;
use Tests\TestCase;

class R2MigrationTest extends TestCase
{
    private MigrationS3Store $source;

    private MigrationS3Store $destination;

    private string $run;

    private bool $maintenance = false;

    private int $documentId;

    private string $sourceLogo;

    protected function setUp(): void
    {
        parent::setUp();
        // Entirely disposable database; no project database or cloud account is used.
        config(['database.default' => 'migration_test', 'database.connections.migration_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        DB::purge('migration_test');
        Schema::create('documentos_arquivos', function (Blueprint $table): void {
            $table->id();
            $table->string('storage_disk');
            $table->string('bucket')->nullable();
            $table->string('storage_key');
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('sha256_hash')->nullable();
            $table->string('status');
            $table->timestamp('deleted_at')->nullable();
            $table->unsignedBigInteger('empresa_id');
        });
        Schema::create('empresas', function (Blueprint $table): void {
            $table->id();
            $table->string('Logotipo')->nullable();
        });
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('foto')->nullable();
        });
        $this->source = new MigrationS3Store;
        $this->destination = new MigrationS3Store;
        $this->source->add('empresa/1/files/documento com espaço.txt', 'migration content');
        $this->source->add('logigate/empresas/test/documentos/empresa/logotipos/logo.png', 'logo content');
        $this->source->add('pasta vazia/', '');
        $source = ['driver' => 's3', 'key' => 'source-test-key', 'secret' => 'source-test-secret', 'region' => 'us-east-1',
            'bucket' => 'migration-source-test', 'visibility' => 'private', 'throw' => true, 'handler' => $this->source->handler()];
        $destination = ['driver' => 's3', 'key' => 'target-test-key', 'secret' => 'target-test-secret', 'region' => 'auto',
            'bucket' => 'migration-target-test', 'endpoint' => 'https://account.r2.cloudflarestorage.com',
            'visibility' => 'private', 'throw' => true, 'handler' => $this->destination->handler()];
        config(['storage_migration.source' => $source, 'storage_migration.destination' => $destination, 'filesystems.disks.s3' => $source]);
        $this->sourceLogo = Storage::build($source)->getClient()->getObjectUrl($source['bucket'], 'logigate/empresas/test/documentos/empresa/logotipos/logo.png');
        $this->documentId = DB::table('documentos_arquivos')->insertGetId([
            'storage_disk' => 's3', 'bucket' => $source['bucket'], 'storage_key' => 'empresa/1/files/documento com espaço.txt',
            'size_bytes' => strlen('migration content'), 'sha256_hash' => hash('sha256', 'migration content'),
            'status' => 'activo', 'empresa_id' => 1, 'deleted_at' => '2026-12-20 00:00:00',
        ]);
        DB::table('empresas')->insert(['id' => 1, 'Logotipo' => $this->sourceLogo]);
        $mode = Mockery::mock(MaintenanceMode::class);
        $mode->shouldReceive('active')->andReturnUsing(fn () => $this->maintenance);
        $this->app->instance(MaintenanceMode::class, $mode);
        $this->run = 'test-'.Str::uuid();
    }

    protected function tearDown(): void
    {
        $path = storage_path('app/private/r2-migration/'.$this->run.'.sqlite');
        foreach ([$path, $path.'-journal', $path.'.report.jsonl'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    private function phase(?string $phase = null, int $exit = 0): void
    {
        $arguments = ['--run' => $this->run];
        if ($phase) {
            $arguments['--'.$phase] = true;
        }
        $this->withoutMockingConsoleOutput();
        $actual = Artisan::call('arquivo:migrar-r2', $arguments);
        self::assertSame($exit, $actual, Artisan::output());
    }

    private function journal(): MigrationJournal
    {
        return new MigrationJournal(storage_path('app/private/r2-migration/'.$this->run.'.sqlite'));
    }

    private function copied(): void
    {
        $this->phase();
        $this->maintenance = true;
        $this->phase('execute');
    }

    private function activateTarget(): void
    {
        config(['filesystems.disks.s3' => config('storage_migration.destination')]);
    }

    public function test_default_simulation_inventories_all_pages_and_backs_up_references_without_writes(): void
    {
        $before = DB::table('documentos_arquivos')->first();
        $this->phase();
        self::assertSame('planned', $this->journal()->get('status'));
        self::assertSame(3, $this->journal()->count());
        self::assertCount(2, $this->journal()->references());
        self::assertEquals($before, DB::table('documentos_arquivos')->first());
        self::assertSame([], $this->destination->objects);
        self::assertSame(['ListObjectsV2'], array_values(array_unique(array_column($this->source->operations, 'name'))));
        $bytes = file_get_contents(storage_path('app/private/r2-migration/'.$this->run.'.sqlite'));
        self::assertStringNotContainsString('source-test-secret', $bytes);
        self::assertStringNotContainsString('target-test-secret', $bytes);
    }

    public function test_copy_preserves_exact_keys_empty_markers_content_and_metadata_without_updating_database(): void
    {
        $this->copied();
        self::assertSame('copied', $this->journal()->get('status'));
        foreach ($this->source->objects as $key => $object) {
            self::assertSame($object, $this->destination->objects[$key]);
        }
        self::assertSame('migration-source-test', DB::table('documentos_arquivos')->value('bucket'));
        self::assertSame($this->sourceLogo, DB::table('empresas')->value('Logotipo'));
        self::assertNotContains('DeleteObject', array_column($this->source->operations, 'name'));
    }

    public function test_copy_requires_maintenance(): void
    {
        $this->phase();
        $this->phase('execute', 1);
        self::assertSame([], $this->destination->objects);
    }

    public function test_interrupted_copy_resumes_without_reuploading_verified_objects(): void
    {
        $this->phase();
        $this->maintenance = true;
        $this->destination->failKey = 'logigate/empresas/test/documentos/empresa/logotipos/logo.png';
        $this->phase('execute', 1);
        self::assertSame('copying', $this->journal()->get('status'));
        $first = 'empresa/1/files/documento com espaço.txt';
        self::assertSame(1, $this->destination->puts($first));
        $this->destination->failKey = null;
        $this->phase('execute');
        self::assertSame(1, $this->destination->puts($first));
        self::assertSame('copied', $this->journal()->get('status'));
    }

    public function test_conflicting_destination_is_never_overwritten(): void
    {
        $key = 'empresa/1/files/documento com espaço.txt';
        $this->destination->add($key, 'other content');
        $this->phase();
        $this->maintenance = true;
        $this->phase('execute', 1);
        self::assertSame('other content', $this->destination->objects[$key]['body']);
        self::assertSame(0, $this->destination->puts($key));
    }

    public function test_changed_source_inventory_blocks_copy(): void
    {
        $this->phase();
        $this->maintenance = true;
        $this->source->add('new.txt', 'new');
        $this->phase('execute', 1);
        self::assertSame([], $this->destination->objects);
    }

    public function test_cutover_updates_only_bucket_and_source_urls_including_retained_documents_and_can_be_reversed(): void
    {
        $before = (array) DB::table('documentos_arquivos')->first();
        DB::table('customers')->insert(['id' => 1, 'foto' => 'https://unrelated.test/photo.png']);
        $this->copied();
        $this->activateTarget();
        $this->phase('update-database');
        $after = (array) DB::table('documentos_arquivos')->first();
        self::assertSame(array_replace($before, ['bucket' => 'migration-target-test']), $after);
        self::assertStringContainsString('migration-target-test.account.r2.cloudflarestorage.com/', DB::table('empresas')->value('Logotipo'));
        self::assertSame('https://unrelated.test/photo.png', DB::table('customers')->value('foto'));
        $this->phase('update-database');
        self::assertSame('applied', $this->journal()->get('status'));
        config(['filesystems.disks.s3' => config('storage_migration.source')]);
        $this->phase('rollback-database');
        self::assertSame($before, (array) DB::table('documentos_arquivos')->first());
        self::assertSame($this->sourceLogo, DB::table('empresas')->value('Logotipo'));
        self::assertSame('rolled_back', $this->journal()->get('status'));
        self::assertCount(3, $this->destination->objects);
    }

    public function test_corrupted_target_after_copy_blocks_all_reference_updates(): void
    {
        $this->copied();
        $this->activateTarget();
        $this->destination->add('empresa/1/files/documento com espaço.txt', 'corrupted');
        $this->phase('update-database', 1);
        self::assertSame('migration-source-test', DB::table('documentos_arquivos')->value('bucket'));
        self::assertSame($this->sourceLogo, DB::table('empresas')->value('Logotipo'));
    }

    public function test_database_conflict_does_not_partially_change_other_references(): void
    {
        $this->copied();
        $this->activateTarget();
        DB::table('empresas')->where('id', 1)->update(['Logotipo' => 'https://new.test/logo.png']);
        $this->phase('update-database', 1);
        self::assertSame('migration-source-test', DB::table('documentos_arquivos')->value('bucket'));
        self::assertSame('https://new.test/logo.png', DB::table('empresas')->value('Logotipo'));
    }

    public function test_missing_source_document_blocks_plan_and_does_not_transfer(): void
    {
        unset($this->source->objects['empresa/1/files/documento com espaço.txt']);
        $this->phase(null, 1);
        self::assertSame([], $this->destination->objects);
    }

    public function test_wrong_active_disk_and_early_database_updates_are_blocked(): void
    {
        $this->phase();
        $this->maintenance = true;
        $this->activateTarget();
        $this->phase('update-database', 1);
        $this->phase('execute');
        config(['filesystems.disks.s3' => config('storage_migration.source')]);
        $this->phase('update-database', 1);
        self::assertSame('migration-source-test', DB::table('documentos_arquivos')->value('bucket'));
    }

    public function test_large_object_uses_conditional_multipart_and_preserves_metadata(): void
    {
        $content = str_repeat('z', 17 * 1024 * 1024);
        $this->source->add('grande.bin', $content, ['ContentType' => 'application/octet-stream', 'CacheControl' => 'private, max-age=0']);
        $this->copied();
        self::assertSame(hash('sha256', $content), hash_file('sha256', stream_get_meta_data($this->destination->objects['grande.bin']['body'])['uri']));
        self::assertSame('application/octet-stream', $this->destination->objects['grande.bin']['ContentType']);
        self::assertSame('private, max-age=0', $this->destination->objects['grande.bin']['CacheControl']);
        self::assertContains('CompleteMultipartUpload', array_column($this->destination->operations, 'name'));
        self::assertSame([], $this->destination->uploads);
    }

    public function test_failed_multipart_is_aborted_without_removing_any_objects(): void
    {
        $this->source->add('grande.bin', str_repeat('z', 17 * 1024 * 1024));
        $this->phase();
        $this->maintenance = true;
        $this->destination->failMultipartCompletion = true;
        $this->phase('execute', 1);
        self::assertSame([], $this->destination->uploads);
        self::assertArrayNotHasKey('grande.bin', $this->destination->objects);
        self::assertContains('AbortMultipartUpload', array_column($this->destination->operations, 'name'));
        self::assertNotContains('DeleteObject', array_column($this->destination->operations, 'name'));
    }

    public function test_new_r2_reference_after_cutover_blocks_rollback(): void
    {
        $this->copied();
        $this->activateTarget();
        $this->phase('update-database');
        DB::table('documentos_arquivos')->insert([
            'storage_disk' => 's3', 'bucket' => 'migration-target-test', 'storage_key' => 'new-r2-only.txt',
            'size_bytes' => 3, 'sha256_hash' => hash('sha256', 'new'), 'status' => 'activo', 'empresa_id' => 1,
        ]);
        config(['filesystems.disks.s3' => config('storage_migration.source')]);
        $this->phase('rollback-database', 1);
        self::assertSame('migration-target-test', DB::table('documentos_arquivos')->where('id', $this->documentId)->value('bucket'));
    }

    public function test_expected_document_hash_mismatch_blocks_completion(): void
    {
        DB::table('documentos_arquivos')->update(['sha256_hash' => str_repeat('0', 64)]);
        $this->phase();
        $this->maintenance = true;
        $this->phase('execute', 1);
        self::assertSame('copying', $this->journal()->get('status'));
        self::assertSame('migration-source-test', DB::table('documentos_arquivos')->value('bucket'));
    }

    public function test_matching_source_urls_are_rewritten_but_relative_paths_are_preserved(): void
    {
        DB::table('customers')->insert(['id' => 1, 'foto' => 'https://migration-source-test.s3.amazonaws.com/empresa/1/files/documento%20com%20espa%C3%A7o.txt']);
        DB::table('customers')->insert(['id' => 2, 'foto' => 'local/photo.png']);
        $this->copied();
        $this->activateTarget();
        $this->phase('update-database');
        self::assertStringContainsString('migration-target-test.account.r2.cloudflarestorage.com/', DB::table('customers')->where('id', 1)->value('foto'));
        self::assertSame('local/photo.png', DB::table('customers')->where('id', 2)->value('foto'));
    }

    public function test_manifest_from_other_bucket_or_database_cannot_be_reused(): void
    {
        $this->phase();
        $this->maintenance = true;
        config(['storage_migration.destination.bucket' => 'different-bucket']);
        $this->phase('execute', 1);
        self::assertSame([], $this->destination->objects);
    }

    public function test_post_commit_checkpoint_interruption_is_recoverable(): void
    {
        $this->copied();
        $this->activateTarget();
        $this->phase('update-database');
        $this->journal()->set('status', 'applying');
        $this->phase('update-database');
        self::assertSame('applied', $this->journal()->get('status'));
    }

    public function test_database_failure_rolls_back_all_reference_writes(): void
    {
        $this->copied();
        $this->activateTarget();
        DB::listen(function ($event): void {
            if (str_starts_with(strtolower($event->sql), 'update "empresas"')) {
                throw new \RuntimeException('simulated database failure after update');
            }
        });
        $this->phase('update-database', 1);
        self::assertSame('migration-source-test', DB::table('documentos_arquivos')->value('bucket'));
        self::assertSame($this->sourceLogo, DB::table('empresas')->value('Logotipo'));
    }

    public function test_signed_or_versioned_database_urls_require_review_before_any_copy(): void
    {
        DB::table('empresas')->update(['Logotipo' => $this->sourceLogo.'?versionId=historic']);
        $this->phase(null, 1);
        self::assertSame([], $this->destination->objects);
    }

    public function test_active_aws_public_url_left_over_from_previous_environment_blocks_cutover(): void
    {
        $this->copied();
        $this->activateTarget();
        config(['filesystems.disks.s3.url' => 'https://old-aws-cdn.test']);
        $this->phase('update-database', 1);
        self::assertSame('migration-source-test', DB::table('documentos_arquivos')->value('bucket'));
    }

    public function test_report_is_available_offline_without_credentials_or_database_reads(): void
    {
        $this->phase();
        config(['storage_migration.source' => [], 'storage_migration.destination' => []]);
        $this->source->operations = [];
        $this->destination->operations = [];
        $this->phase('report');
        self::assertSame([], $this->source->operations);
        self::assertSame([], $this->destination->operations);
        $report = file_get_contents(storage_path('app/private/r2-migration/'.$this->run.'.sqlite.report.jsonl'));
        self::assertStringContainsString('documento com espaço.txt', $report);
        self::assertStringNotContainsString('source-test-secret', $report);
    }

    public function test_same_bucket_name_and_nullable_legacy_bucket_are_supported_and_reversible(): void
    {
        config(['storage_migration.destination.bucket' => 'migration-source-test']);
        DB::table('documentos_arquivos')->update(['bucket' => null]);
        $this->copied();
        $this->activateTarget();
        $this->phase('update-database');
        self::assertSame('migration-source-test', DB::table('documentos_arquivos')->value('bucket'));
        $this->phase('update-database');
        config(['filesystems.disks.s3' => config('storage_migration.source')]);
        $this->phase('rollback-database');
        self::assertNull(DB::table('documentos_arquivos')->value('bucket'));
    }

    public function test_concurrent_execution_is_blocked_before_cloud_requests(): void
    {
        $this->phase();
        $lock = fopen(storage_path('app/private/r2-migration/migration.lock'), 'c+');
        flock($lock, LOCK_EX | LOCK_NB);
        $this->source->operations = [];
        $this->destination->operations = [];
        try {
            $this->phase('execute', 1);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        self::assertSame([], $this->source->operations);
        self::assertSame([], $this->destination->operations);
    }

    public function test_persisted_legacy_logo_keeps_its_key_and_remains_signable_without_becoming_deletable(): void
    {
        $key = 'Logotipos/Antigo com espaço.png';
        $this->source->add($key, 'legacy logo');
        $url = Storage::build(config('storage_migration.source'))->url($key);
        DB::table('empresas')->where('id', 1)->update(['Logotipo' => $url]);
        $this->copied();
        $this->activateTarget();
        $this->phase('update-database');
        Storage::forgetDisk('s3');
        $empresa = Empresa::findOrFail(1);
        $logos = app(EmpresaLogoUrlService::class);
        self::assertNull($logos->path($empresa));
        self::assertSame($key, $logos->path($empresa, true));
        self::assertStringContainsString('X-Amz-Signature=', $logos->url($empresa));
        $empresa->Logotipo = Storage::disk('s3')->url('Logotipos/another-company.png');
        self::assertNull($logos->path($empresa, true));
    }
}
