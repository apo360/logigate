<?php

namespace App\Application\Arquivo\Services;

use App\Domains\Arquivo\Exceptions\AcessoDocumentoNegadoException;
use App\Domains\Arquivo\Exceptions\UploadDocumentoInvalidoException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ArquivoUploadError
{
    public static function message(\Throwable $exception): string
    {
        if ($exception instanceof AuthorizationException || $exception instanceof HttpExceptionInterface) {
            throw $exception;
        }
        if ($exception instanceof AcessoDocumentoNegadoException) {
            throw new AuthorizationException('Sem permissão para enviar documentos nesta empresa.');
        }
        if ($exception instanceof UploadDocumentoInvalidoException) {
            return $exception->getMessage();
        }
        if ($exception instanceof ValidationException) {
            return $exception->validator->errors()->first();
        }

        Log::warning('ARQUIVO_UPLOAD_FAILED', ['exception' => $exception::class]);

        return 'Não foi possível enviar o documento. Tente novamente; se o problema persistir, contacte o administrador.';
    }
}
