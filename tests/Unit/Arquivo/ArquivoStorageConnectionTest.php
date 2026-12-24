<?php

namespace Tests\Unit\Arquivo;

use App\Application\Arquivo\DTOs\StorageStatusDTO;
use App\Application\Arquivo\Services\ArquivoStorageService;
use App\Domains\Arquivo\ValueObjects\S3Path;
use App\Models\Empresa;
use Aws\Command;
use Aws\S3\Exception\S3Exception;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Config\Repository;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Foundation\Application;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ArquivoStorageConnectionTest extends TestCase
{
    private ArquivoStorageService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $app = new Application(dirname(__DIR__, 3));
        $app->instance('config', new Repository(['filesystems' => ['disks' => ['s3' => [
            'driver' => 's3', 'key' => 'test-key', 'secret' => 'test-secret',
            'region' => 'eu-west-1', 'bucket' => 'test-bucket',
        ]]]]));
        $app->instance('filesystem', new FilesystemManager($app));
        $app->instance('log', new LogManager($app));
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        $this->service = new class extends ArquivoStorageService
        {
            public function empresaRootPath(Empresa $empresa): S3Path
            {
                return new S3Path('logigate/empresas/test-company/');
            }
        };
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Application::setInstance(null);
        parent::tearDown();
    }

    public static function roots(): array
    {
        return [[true], [false]];
    }

    #[DataProvider('roots')]
    public function test_checks_company_prefix_without_requiring_a_root_object(bool $exists): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('directoryExists')->once()->with('logigate/empresas/test-company/')->andReturn($exists);
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);

        $status = $this->service->checkConnection(new Empresa);

        self::assertTrue($status->connected);
        self::assertSame($exists, $status->rootExists);
    }

    public function test_without_company_still_performs_a_connection_check(): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('directoryExists')->once()->with('')->andThrow(new \RuntimeException('Network unavailable'));
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);
        Log::shouldReceive('warning')->once();

        self::assertFalse($this->service->checkConnection()->connected);
    }

    public function test_missing_configuration_does_not_contact_s3(): void
    {
        app('config')->set('filesystems.disks.s3.key', '');
        Storage::shouldReceive('disk')->never();

        $status = $this->service->checkConnection(new Empresa);

        self::assertFalse($status->configured);
        self::assertFalse($status->connected);
    }

    public static function failures(): array
    {
        return [
            ['InvalidAccessKeyId', 'não é reconhecida'],
            ['SignatureDoesNotMatch', 'inválidas ou expiraram'],
            ['AccessDenied', 'permissões de listagem'],
            ['NoSuchBucket', 'não existe'],
            ['PermanentRedirect', 'região ou o endpoint'],
        ];
    }

    #[DataProvider('failures')]
    public function test_explains_underlying_aws_error_without_exposing_raw_exception(string $code, string $message): void
    {
        $cause = new S3Exception('sensitive-request-details', new Command('ListObjectsV2'), ['code' => $code]);
        $status = $this->failWith(new \RuntimeException('Unable to check existence', 0, $cause));

        self::assertFalse($status->connected);
        self::assertFalse($status->rootExists);
        self::assertStringContainsString($message, $status->message);
        self::assertStringNotContainsString('sensitive-request-details', $status->message);
    }

    public function test_explains_tls_certificate_failure(): void
    {
        $cause = new RequestException('TLS failed', new Request('GET', 'https://example.test'), null, null, ['errno' => 60]);
        $status = $this->failWith(new \RuntimeException('Unable to check existence', 0, $cause));

        self::assertFalse($status->connected);
        self::assertStringContainsString('certificados CA', $status->message);
    }

    private function failWith(\Throwable $exception): StorageStatusDTO
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('directoryExists')->once()->with('logigate/empresas/test-company/')->andThrow($exception);
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);
        Log::shouldReceive('warning')->once();

        return $this->service->checkConnection(new Empresa);
    }

    public function test_upload_sends_private_content_and_closes_stream(): void
    {
        $stream = null;
        $disk = Mockery::mock();
        $disk->shouldReceive('put')->once()->withArgs(function ($path, $resource, $options) use (&$stream) {
            $stream = $resource;
            self::assertSame('company/file.txt', $path);
            self::assertSame('private', $options['visibility']);
            self::assertSame('text/plain', $options['ContentType']);
            self::assertSame('private document', stream_get_contents($resource));

            return true;
        })->andReturn(true);
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);
        $this->service->put(new S3Path('company/file.txt'), UploadedFile::fake()->createWithContent('file.txt', 'private document'));
        self::assertFalse(is_resource($stream));
    }
}
