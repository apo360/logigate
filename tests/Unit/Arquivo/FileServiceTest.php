<?php

namespace Tests\Unit\Arquivo;

use App\Services\FileService;
use Aws\Result;
use Aws\S3\S3Client;
use GuzzleHttp\Promise\Create;
use Illuminate\Config\Repository;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class FileServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $app = new Application(dirname(__DIR__, 3));
        $app->instance('config', new Repository(['filesystems' => ['disks' => ['s3' => [
            'driver' => 's3', 'key' => 'test-key', 'secret' => 'test-secret', 'token' => 'session-token',
            'region' => 'us-east-1', 'bucket' => 'test-bucket', 'endpoint' => 'https://s3.example.test',
            'use_path_style_endpoint' => true,
        ]]]]));
        $app->instance('filesystem', new FilesystemManager($app));
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        Mockery::close();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Application::setInstance(null);
        parent::tearDown();
    }

    private function client(array $results, array &$commands): S3Client
    {
        return new S3Client([
            'version' => 'latest', 'region' => 'us-east-1',
            'credentials' => ['key' => 'test', 'secret' => 'test'],
            'handler' => function ($command) use (&$results, &$commands) {
                $commands[] = $command->toArray();

                return Create::promiseFor(new Result(array_shift($results) ?? []));
            },
        ]);
    }

    public function test_listing_reads_all_pages_and_hides_folder_markers(): void
    {
        $commands = [];
        $client = $this->client([
            ['IsTruncated' => true, 'NextContinuationToken' => 'next', 'CommonPrefixes' => [['Prefix' => 'empresa/7/files/docs/']],
                'Contents' => [['Key' => 'empresa/7/files/', 'Size' => 0], ['Key' => 'empresa/7/files/a.txt', 'Size' => 1, 'LastModified' => 'today']]],
            ['IsTruncated' => false, 'Contents' => [['Key' => 'empresa/7/files/b.txt', 'Size' => 2, 'LastModified' => 'today']]],
        ], $commands);

        $items = (new FileService($client))->listItems(7);

        self::assertSame(['docs', 'a.txt', 'b.txt'], array_column($items, 'name'));
        self::assertCount(2, $commands);
        self::assertSame('next', $commands[1]['ContinuationToken']);
        self::assertSame('empresa/7/files/', $commands[1]['Prefix']);
    }

    public function test_folder_listing_reads_all_pages(): void
    {
        $commands = [];
        $client = $this->client([
            ['IsTruncated' => true, 'NextContinuationToken' => 'next', 'Contents' => [['Key' => 'empresa/7/files/docs/']]],
            ['IsTruncated' => false, 'Contents' => [['Key' => 'empresa/7/files/docs/a.txt']]],
        ], $commands);
        self::assertCount(1, (new FileService($client))->listFolderContents(7, 'docs'));
        self::assertCount(2, $commands);
    }

    public function test_client_uses_laravel_configuration_including_session_token_and_endpoint(): void
    {
        $client = Storage::disk('s3')->getClient();
        $method = new \ReflectionMethod(FileService::class, 'client');
        self::assertSame($client, $method->invoke(new FileService));
        self::assertSame('session-token', $client->getCredentials()->wait()->getSecurityToken());
        self::assertSame('https://s3.example.test', (string) $client->getEndpoint());
    }

    public function test_move_to_same_key_does_not_copy_or_delete(): void
    {
        $disk = Mockery::mock();
        $disk->shouldNotReceive('copy');
        $disk->shouldNotReceive('delete');
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);
        (new FileService)->bulkAction(7, ['empresa/7/files/docs/a.txt'], 'move', 'docs');
    }

    public function test_failed_copy_preserves_source(): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('exists')->once()->with('empresa/7/files/docs/a.txt')->andReturn(false);
        $disk->shouldReceive('copy')->once()->with('empresa/7/files/a.txt', 'empresa/7/files/docs/a.txt')->andReturn(false);
        $disk->shouldNotReceive('delete');
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);
        $this->expectException(\RuntimeException::class);
        (new FileService)->bulkAction(7, ['a.txt'], 'move', 'docs');
    }

    public function test_successful_move_copies_before_deleting(): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('exists')->once()->with('empresa/7/files/docs/a.txt')->andReturn(false);
        $disk->shouldReceive('copy')->once()->with('empresa/7/files/a.txt', 'empresa/7/files/docs/a.txt')->ordered()->andReturn(true);
        $disk->shouldReceive('delete')->once()->with('empresa/7/files/a.txt')->ordered()->andReturn(true);
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);
        (new FileService)->bulkAction(7, ['a.txt'], 'move', 'docs');
    }

    public function test_foreign_key_rejects_entire_batch_before_mutation(): void
    {
        Storage::shouldReceive('disk')->never();
        $this->expectException(HttpException::class);
        (new FileService)->bulkAction(7, ['a.txt', 'empresa/8/files/b.txt'], 'delete');
    }

    public function test_folder_name_cannot_traverse_prefix(): void
    {
        $this->expectException(HttpException::class);
        (new FileService)->createFolder(7, '../outside', 'docs');
    }

    public function test_unknown_bulk_action_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new FileService)->bulkAction(7, ['a.txt'], 'unknown', 'docs');
    }

    public function test_existing_destination_is_preserved(): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('exists')->once()->with('empresa/7/files/docs/a.txt')->andReturn(true);
        $disk->shouldNotReceive('copy');
        $disk->shouldNotReceive('delete');
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);
        $this->expectException(\RuntimeException::class);
        (new FileService)->bulkAction(7, ['a.txt'], 'move', 'docs');
    }

    public function test_colliding_names_reject_batch_before_copying(): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('exists')->once()->with('empresa/7/files/docs/a.txt')->andReturn(false);
        $disk->shouldNotReceive('copy');
        $disk->shouldNotReceive('delete');
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);
        $this->expectException(\RuntimeException::class);
        (new FileService)->bulkAction(7, ['one/a.txt', 'two/a.txt'], 'move', 'docs');
    }
}
