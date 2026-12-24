<?php

namespace Tests\Feature\Arquivo;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class S3DiagnosticCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.disks.s3' => [
            'driver' => 's3', 'key' => 'test', 'secret' => 'test', 'region' => 'us-east-1', 'bucket' => 'test-bucket',
        ]]);
        Http::preventStrayRequests();
    }

    public function test_default_diagnostic_only_lists_and_never_writes(): void
    {
        $client = Mockery::mock();
        $client->shouldReceive('listObjectsV2')->once()->withArgs(fn ($args) => $args['Bucket'] === 'test-bucket' && $args['MaxKeys'] === 1 && str_starts_with($args['Prefix'], 'logigate/diagnosticos/'));
        $disk = Mockery::mock();
        $disk->shouldReceive('getClient')->once()->andReturn($client);
        $disk->shouldNotReceive('put');
        $disk->shouldNotReceive('delete');
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);
        $this->artisan('arquivo:diagnosticar-s3')->expectsOutput('Listagem S3: OK')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_write_diagnostic_checks_integrity_download_and_cleans_only_its_keys(): void
    {
        $payload = null;
        $source = null;
        $client = Mockery::mock();
        $client->shouldReceive('listObjectsV2')->once();
        $disk = Mockery::mock();
        $disk->shouldReceive('getClient')->once()->andReturn($client);
        $disk->shouldReceive('put')->once()->withArgs(function ($key, $body, $options) use (&$payload, &$source) {
            $source = $key;
            $payload = $body;

            return str_starts_with($key, 'logigate/diagnosticos/') && $options['visibility'] === 'private';
        })->andReturn(true);
        $disk->shouldReceive('get')->twice()->andReturnUsing(function () use (&$payload) {
            return $payload;
        });
        $disk->shouldReceive('copy')->once()->andReturn(true);
        $disk->shouldReceive('temporaryUrl')->once()->andReturn('https://s3.example.test/diagnostic');
        $disk->shouldReceive('delete')->twice()->withArgs(function ($key) use (&$source) {
            return dirname($key) === dirname($source);
        })->andReturn(true);
        $disk->shouldReceive('exists')->twice()->andReturn(false);
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);
        Http::fake(function () use (&$payload) {
            return Http::response($payload);
        });

        $this->artisan('arquivo:diagnosticar-s3 --write')
            ->expectsOutput('Download por URL temporária: OK')
            ->expectsOutput('Limpeza dos objectos de diagnóstico: OK')->assertSuccessful();
        Http::assertSentCount(1);
    }
}
