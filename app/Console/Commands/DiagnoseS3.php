<?php

namespace App\Console\Commands;

use App\Application\Arquivo\Services\ArquivoStorageService;
use Aws\Exception\AwsException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DiagnoseS3 extends Command
{
    protected $signature = 'arquivo:diagnosticar-s3 {--write : Testar escrita, leitura, cópia, URL temporária e limpeza num prefixo único}';

    protected $description = 'Verificar armazenamento compatível com S3 (AWS/R2) sem alterar documentos existentes';

    public function handle(ArquivoStorageService $storage): int
    {
        if (! $storage->isConfigured()) {
            $this->error('S3 não configurado. Defina chave, segredo, região e bucket.');

            return self::FAILURE;
        }

        $keys = [];
        $failed = false;
        try {
            $disk = Storage::disk('s3');
            $prefix = 'logigate/diagnosticos/'.Str::uuid().'/';
            // A list request validates access even when this unique prefix is empty.
            $disk->getClient()->listObjectsV2(['Bucket' => $storage->bucket(), 'Prefix' => $prefix, 'MaxKeys' => 1]);
            $this->info('Listagem S3: OK');

            if ($this->option('write')) {
                $payload = 'Logigate S3 smoke test '.Str::uuid();
                $keys[] = $source = $prefix.'original.txt';
                if (! $disk->put($source, $payload, ['visibility' => 'private', 'ContentType' => 'text/plain'])) {
                    throw new \RuntimeException('write');
                }
                $this->info('Escrita privada: OK');
                if ($disk->get($source) !== $payload) {
                    throw new \RuntimeException('read');
                }
                $this->info('Leitura e integridade: OK');
                $keys[] = $copy = $prefix.'copy.txt';
                if (! $disk->copy($source, $copy) || $disk->get($copy) !== $payload) {
                    throw new \RuntimeException('copy');
                }
                $this->info('Cópia e integridade: OK');
                $url = $disk->temporaryUrl($source, now()->addMinutes(2));
                if (Http::timeout(20)->get($url)->throw()->body() !== $payload) {
                    throw new \RuntimeException('temporary-download');
                }
                $this->info('Download por URL temporária: OK');
            }
        } catch (\Throwable $exception) {
            $failed = true;
            $code = $exception instanceof AwsException ? $exception->getAwsErrorCode() : null;
            $this->error('Diagnóstico S3 falhou ('.($code ?: class_basename($exception)).'). Verifique credenciais, permissões, região e certificados CA.');
        } finally {
            foreach ($keys as $key) {
                try {
                    if (! $disk->delete($key) || $disk->exists($key)) {
                        throw new \RuntimeException('cleanup');
                    }
                } catch (\Throwable) {
                    $failed = true;
                    $this->error('Não foi possível limpar o objecto de diagnóstico: '.$key);
                }
            }
            if ($keys !== [] && ! $failed) {
                $this->info('Limpeza dos objectos de diagnóstico: OK');
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
