<?php

namespace App\Infrastructure\Honga;

final class HongaRequestException extends \RuntimeException
{
    public function __construct(public readonly int $status, public readonly array $response)
    {
        parent::__construct(is_string($response['texto'] ?? null) ? $response['texto'] : 'A central não confirmou a operação.');
    }
}
