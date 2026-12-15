<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class ClientePortalCredentialsMail extends Mailable
{
    public function __construct(public string $companyName, public string $username, public string $activationUrl, public bool $usesOtp = false) {}

    public function build(): static
    {
        return $this->subject('Credenciais de acesso ao Portal do Cliente')->view('emails.cliente-portal-credentials');
    }
}
