<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PortalAccessNotification extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['token_hash', 'credential_version', 'otp_hash', 'setup_grant_hash'];

    protected $casts = ['attempt' => 'integer', 'expires_at' => 'datetime', 'consumed_at' => 'datetime', 'attempted_at' => 'datetime', 'accepted_at' => 'datetime', 'whatsapp_status_timestamp' => 'integer',
        'otp_generation' => 'integer', 'otp_failures' => 'integer', 'otp_verified_at' => 'datetime', 'setup_grant_expires_at' => 'datetime'];

    public function message(): string
    {
        if ($this->consumed_at) {
            return 'O importador já definiu a senha. As credenciais estão gravadas.';
        }
        if ($this->auth_method === 'otp' && $this->status !== 'superseded') {
            if ($this->otp_verified_at && $this->setup_grant_expires_at?->isFuture()) {
                return 'Código validado. O importador pode definir a senha na mesma sessão durante 10 minutos.';
            }
            if (! $this->expires_at->isFuture() || $this->otp_failures >= 5 || $this->otp_verified_at) {
                return 'O código ou a autorização expirou, ou o limite de tentativas foi atingido. Solicite um novo código pelo botão WhatsApp, sem redefinir as credenciais. Se o resultado do envio for incerto, confirme-o antes de reenviar.';
            }
        }

        return match ($this->status) {
            'queued' => 'Operação gravada. WhatsApp em fila.',
            'sending' => 'Operação gravada. Envio WhatsApp em processamento.',
            'accepted' => match ($this->whatsapp_delivery_status) {
                'read' => 'Operação gravada. A Meta confirmou a leitura da mensagem WhatsApp.',
                'delivered' => 'Operação gravada. A Meta confirmou a entrega da mensagem WhatsApp.',
                'failed' => 'Operação gravada. A Meta informou falha na entrega da mensagem WhatsApp.',
                'sent' => 'Operação gravada. Mensagem enviada pelo WhatsApp; entrega ainda não confirmada.',
                default => 'Operação gravada. Mensagem aceite pela Meta; entrega ainda não confirmada.',
            },
            'missing_number' => 'Operação gravada, mas falta um número WhatsApp válido na ficha do importador. Corrija o contacto e repita o envio.',
            'unknown' => 'Operação gravada. Resultado WhatsApp incerto; não haverá reenvio automático. Verifique a mensagem na Meta antes de qualquer novo envio.',
            'superseded' => 'Este link foi substituído por uma operação mais recente.',
            default => match ($this->failure_code) {
                'configuration' => 'Operação gravada. Configure a integração Meta e o modelo OTP aprovado; depois repita o envio.',
                'queue' => 'Operação gravada, mas não foi possível colocar o WhatsApp em fila. Verifique a fila e repita o envio.',
                'expired' => 'O link expirou. Pode gerar um novo link pelo botão WhatsApp, sem redefinir as credenciais.',
                'insecure_url' => 'Operação gravada. Configure APP_URL com HTTPS antes de enviar o link ao importador.',
                default => 'Operação gravada. O envio WhatsApp falhou; pode repeti-lo sem redefinir as credenciais.',
            },
        };
    }
}
