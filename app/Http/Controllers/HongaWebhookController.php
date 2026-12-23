<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessarAvisoHonga;
use App\Models\HongaWebhook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class HongaWebhookController extends Controller
{
    public function conta(Request $request)
    {
        return $this->receive($request, 'conta', 'X-Honga-Signature');
    }

    public function pagamento(Request $request)
    {
        return $this->receive($request, 'pagamento', 'X-PayYetu-Signature');
    }

    private function receive(Request $request, string $channel, string $header)
    {
        $secret = (string) config('honga.webhook_secret');
        $body = $request->getContent();
        $signature = (string) $request->header($header);
        abort_unless($secret !== '' && preg_match('/^[a-f0-9]{64}$/D', $signature)
            && hash_equals(hash_hmac('sha256', $body, $secret), $signature), 401, 'Assinatura inválida.');

        try {
            $payload = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            abort(400, 'JSON inválido.');
        }
        abort_unless(is_array($payload) && ! array_is_list($payload), 422, 'Aviso inválido.');
        // The signature covers the body, not the routing or delivery headers.
        $event = $payload['event'] ?? null;
        if ($event === null && $channel === 'conta') {
            // Older account notices omit "event". Infer their kind from signed fields
            // instead of letting an unsigned header turn logout into account deletion.
            $event = isset($payload['pedido']) ? match ($payload['estado'] ?? null) {
                'activa' => 'logigate.ligacao_aceite',
                'recusada' => 'logigate.ligacao_recusada',
                'expirada' => 'logigate.pedido_expirado',
                default => null,
            } : (isset($payload['client_session_id']) ? 'user.logout' : null);
        }
        abort_unless(is_string($event) && strlen($event) <= 100 && $event !== '', 422, 'Evento inválido.');
        if ($channel === 'conta') {
            abort_unless(is_string($payload['event_id'] ?? null) && strlen($payload['event_id']) <= 64
                && $payload['event_id'] !== '', 422, 'Identificador do aviso inválido.');
        }
        // Payment retries may use another delivery identifier: deduplicate the signed body.
        $id = $channel === 'conta' ? $payload['event_id'] : hash('sha256', $body);
        DB::table('honga_webhooks')->insertOrIgnore([
            'channel' => $channel, 'event' => $event, 'event_id' => $id,
            'payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $delivery = HongaWebhook::where('channel', $channel)->where('event_id', $id)->firstOrFail();
        if (! $delivery->processed_at) {
            ProcessarAvisoHonga::dispatch($delivery->id)->afterResponse();
        }

        return response()->json(['estado' => 'ok'], 202);
    }
}
