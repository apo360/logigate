<?php

namespace App\Application\Arquivo\Services;

use App\Application\Arquivo\Repositories\DocumentoRepositoryInterface;
use App\Domains\Arquivo\ValueObjects\S3Path;
use App\Models\DocumentoArquivo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class DocumentoUploadService
{
    public function __construct(
        private FileStorageService $storage,
        private DocumentoRepositoryInterface $documentos,
    ) {}

    public function store(S3Path $path, UploadedFile $file, array $attributes): DocumentoArquivo
    {
        $this->storage->put($path, $file);

        try {
            return DB::transaction(fn () => $this->documentos->create($attributes));
        } catch (\Throwable $exception) {
            try {
                $this->storage->delete($path);
            } catch (\Throwable $cleanupException) {
                Log::error('ARQUIVO_UPLOAD_CLEANUP_FAILED', [
                    'empresa_id' => $attributes['empresa_id'] ?? null,
                    'storage_key' => $path->value(),
                    'exception' => $cleanupException::class,
                ]);
            }

            throw $exception;
        }
    }
}
