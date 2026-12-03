<?php

namespace App\Application\Customer\Exceptions;

final class PortalWhatsAppException extends \RuntimeException
{
    public function __construct(public readonly string $failureCode, public readonly bool $uncertain = false)
    {
        parent::__construct('Não foi possível confirmar o envio WhatsApp.');
    }
}
