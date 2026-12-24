<?php

namespace Tests\Feature\Arquivo;

use App\Application\Arquivo\Services\ArquivoStorageService;
use App\Application\Arquivo\Services\EmpresaLogoUrlService;
use App\Domains\Arquivo\ValueObjects\S3Path;
use App\Infrastructure\Storage\S3CompatibleDiskFactory;
use App\Models\Empresa;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

class R2CompatibilityTest extends TestCase
{
    private array $requests = [];

    private array $objects = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.disks.s3' => [
            'driver' => 's3', 'key' => 'test-key', 'secret' => 'test-secret', 'region' => 'auto',
            'bucket' => 'test-bucket', 'endpoint' => 'https://account.r2.cloudflarestorage.com',
            'visibility' => 'private', 'throw' => true,
            'http_handler' => function (RequestInterface $request) {
                $this->requests[] = $request;
                $key = ltrim(rawurldecode($request->getUri()->getPath()), '/');
                $method = $request->getMethod();
                parse_str($request->getUri()->getQuery(), $query);
                if ($method === 'POST' && array_key_exists('uploads', $query)) {
                    return Create::promiseFor(new Response(200, [], '<InitiateMultipartUploadResult><Bucket>test-bucket</Bucket><Key>large.bin</Key><UploadId>test-upload</UploadId></InitiateMultipartUploadResult>'));
                }
                if (isset($query['list-type'])) {
                    $keys = array_filter(array_keys($this->objects), fn ($name) => str_starts_with($name, $query['prefix'] ?? ''));
                    $contents = '';
                    foreach ($keys as $name) {
                        $contents .= '<Contents><Key>'.htmlspecialchars($name, ENT_XML1).'</Key><Size>'.strlen($this->objects[$name]).'</Size></Contents>';
                    }

                    return Create::promiseFor(new Response(200, [], '<ListBucketResult><KeyCount>'.count($keys).'</KeyCount><IsTruncated>false</IsTruncated>'.$contents.'</ListBucketResult>'));
                }
                if ($request->hasHeader('x-amz-copy-source')) {
                    $source = explode('/', ltrim(rawurldecode($request->getHeaderLine('x-amz-copy-source')), '/'), 2)[1];
                    $this->objects[$key] = $this->objects[$source];

                    return Create::promiseFor(new Response(200, [], '<CopyObjectResult><ETag>"test"</ETag><LastModified>2026-12-24T00:00:00Z</LastModified></CopyObjectResult>'));
                }
                if ($method === 'PUT') {
                    $this->objects[$key] = (string) $request->getBody();

                    return Create::promiseFor(new Response(200, ['ETag' => '"test"']));
                }
                if ($method === 'DELETE') {
                    unset($this->objects[$key]);

                    return Create::promiseFor(new Response(204));
                }
                if (! array_key_exists($key, $this->objects)) {
                    return Create::rejectionFor([
                        'exception' => new \RuntimeException('No such test object'),
                        'response' => new Response(404, [], '<Error><Code>NoSuchKey</Code></Error>'),
                    ]);
                }

                return Create::promiseFor(new Response(200, ['Content-Length' => (string) strlen($this->objects[$key]), 'Content-Type' => 'text/plain'],
                    $method === 'HEAD' ? '' : $this->objects[$key]));
            },
        ]]);
        Storage::forgetDisk('s3');
    }

    public function test_real_sdk_pipeline_upload_read_copy_delete_and_signed_url_work_without_acl_requests(): void
    {
        $storage = app(ArquivoStorageService::class);
        self::assertTrue($storage->isConfigured());
        $storage->put(new S3Path('company/file.txt'), UploadedFile::fake()->createWithContent('file.txt', 'R2 content'));
        self::assertSame('R2 content', Storage::disk('s3')->get('company/file.txt'));
        self::assertTrue(Storage::disk('s3')->copy('company/file.txt', 'company/copy.txt'));
        self::assertSame('R2 content', Storage::disk('s3')->get('company/copy.txt'));
        $storage->createDirectory(new S3Path('company/folder/'));
        self::assertArrayHasKey('company/folder/', $this->objects);
        self::assertTrue(Storage::disk('s3')->directoryExists('company/folder'));

        $url = $storage->temporaryUrl(new S3Path('company/copy.txt'), 10);
        self::assertSame('test-bucket.account.r2.cloudflarestorage.com', parse_url($url, PHP_URL_HOST));
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame('600', $query['X-Amz-Expires']);
        self::assertStringContainsString('/auto/s3/aws4_request', $query['X-Amz-Credential']);
        self::assertArrayHasKey('X-Amz-Signature', $query);

        $storage->delete(new S3Path('company/file.txt'));
        self::assertFalse(Storage::disk('s3')->exists('company/file.txt'));
        foreach ($this->requests as $request) {
            self::assertFalse($request->hasHeader('x-amz-acl'));
            self::assertFalse($request->hasHeader('x-amz-checksum-crc32'));
            self::assertSame('test-bucket.account.r2.cloudflarestorage.com', $request->getUri()->getHost());
            self::assertStringNotContainsString('acl', $request->getUri()->getQuery());
        }
    }

    public function test_public_acl_is_rejected_before_any_network_request(): void
    {
        try {
            Storage::disk('s3')->put('public.txt', 'test', ['visibility' => 'public']);
            self::fail('Expected private-only storage');
        } catch (UnableToWriteFile $exception) {
            self::assertStringContainsString('privados', $exception->getMessage());
        }
        self::assertSame([], $this->requests);
    }

    public function test_multipart_initialization_also_omits_acl(): void
    {
        $client = Storage::disk('s3')->getClient();
        $result = $client->createMultipartUpload(['Bucket' => 'test-bucket', 'Key' => 'large.bin', 'ACL' => 'private']);
        self::assertSame('test-upload', $result['UploadId']);
        self::assertCount(1, $this->requests);
        self::assertFalse($this->requests[0]->hasHeader('x-amz-acl'));
    }

    public function test_normal_aws_endpoint_preserves_standard_private_acl(): void
    {
        config(['filesystems.disks.s3.endpoint' => null, 'filesystems.disks.s3.region' => 'us-east-1']);
        Storage::forgetDisk('s3');
        self::assertTrue(Storage::disk('s3')->put('aws.txt', 'AWS content', ['visibility' => 'private']));
        self::assertSame('private', $this->requests[0]->getHeaderLine('x-amz-acl'));
    }

    public function test_provider_detection_checks_the_hostname_boundary(): void
    {
        self::assertTrue(S3CompatibleDiskFactory::isR2(['endpoint' => 'https://account.eu.r2.cloudflarestorage.com']));
        self::assertFalse(S3CompatibleDiskFactory::isR2(['endpoint' => 'https://account.r2.cloudflarestorage.com.other.test']));
        self::assertFalse(S3CompatibleDiskFactory::isR2(['endpoint' => 'https://example.test/r2.cloudflarestorage.com']));
    }

    public function test_diagnostic_runs_against_the_compatible_disk_and_cleans_its_objects(): void
    {
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            self::assertSame('test-bucket.account.r2.cloudflarestorage.com', parse_url($request->url(), PHP_URL_HOST));
            $key = ltrim(rawurldecode(parse_url($request->url(), PHP_URL_PATH)), '/');

            return Http::response($this->objects[$key]);
        });
        $this->artisan('arquivo:diagnosticar-s3 --write')
            ->expectsOutput('Download por URL temporária: OK')
            ->expectsOutput('Limpeza dos objectos de diagnóstico: OK')->assertSuccessful();
        self::assertSame([], $this->objects);
        Http::assertSentCount(1);
    }

    public function test_private_logo_base_url_does_not_require_an_empty_sdk_object_key(): void
    {
        $empresa = (new Empresa)->forceFill(['id' => 1, 'Sigla' => 'TEST']);
        $key = 'logigate/empresas/test/documentos/empresa/logotipos/logo.png';
        $empresa->Logotipo = Storage::disk('s3')->url($key);
        $service = app(EmpresaLogoUrlService::class);
        self::assertSame($key, $service->path($empresa));
        self::assertStringContainsString('X-Amz-Signature=', $service->url($empresa));
    }
}
