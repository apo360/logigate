<?php

namespace App\Http\Controllers;

use App\Application\Integracoes\Actions\HandleWhatsAppWebhookAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use JsonException;

class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $query = $request->query();
        // PHP normalizes the dots in Meta's real query string to underscores.
        $mode = $query['hub.mode'] ?? $query['hub_mode'] ?? null;
        $token = $query['hub.verify_token'] ?? $query['hub_verify_token'] ?? null;
        $challenge = $query['hub.challenge'] ?? $query['hub_challenge'] ?? null;
        $expected = config('services.whatsapp.webhook_verify_token');
        if ($mode !== 'subscribe' || ! is_string($expected) || $expected === '' || ! is_string($token) || ! hash_equals($expected, $token)) {
            return response('Forbidden', 403)->header('Content-Type', 'text/plain; charset=UTF-8');
        }
        if (! is_string($challenge) || $challenge === '') {
            return response('Invalid challenge', 400)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        return response($challenge, 200)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function handle(Request $request, HandleWhatsAppWebhookAction $action): JsonResponse
    {
        $raw = $request->getContent();
        $secret = config('services.whatsapp.app_secret');
        $signature = $request->header('X-Hub-Signature-256');
        if (! is_string($secret) || $secret === '' || ! is_string($signature)
            || ! preg_match('/^sha256=[a-f0-9]{64}$/D', $signature)
            || ! hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $signature)) {
            return response()->json(['error' => 'invalid_signature'], 403);
        }
        try {
            $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return response()->json(['error' => 'invalid_json'], 400);
        }
        if (! is_array($payload)) {
            return response()->json(['error' => 'invalid_payload'], 400);
        }
        try {
            if ($action->execute($payload)) {
                return response()->json(['status' => 'retry'], 503)->header('Retry-After', '10');
            }
        } catch (\Throwable) {
            // Do not record the body, signature, App Secret or message contents.
            return response()->json(['error' => 'temporarily_unavailable'], 503)->header('Retry-After', '10');
        }

        return response()->json(['status' => 'ok']);
    }
}
