<?php

// Router for a temporary, loopback-bound PHP server behind the demo HTTPS tunnel.
// The administrative application is not routed through this entry point.
declare(strict_types=1);

use App\Models\PortalAccessNotification;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

$project = dirname(__DIR__);
require $project.'/vendor/autoload.php';
$runtime = json_decode((string) @file_get_contents($project.'/storage/app/runtime/meta-review-https.json'), true);
if (! is_array($runtime) || ($runtime['expires_at'] ?? 0) < time()
    || ! preg_match('~^https://[a-z0-9-]+\.trycloudflare\.com$~D', $runtime['url'] ?? '')) {
    http_response_code(503);
    exit('Demonstração indisponível.');
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? '';
$webhook = $path === '/api/webhooks/whatsapp' && in_array($method, ['GET', 'POST'], true);
$health = $path === '/demo-health' && $method === 'GET';
$setup = preg_match('~^/portal-cliente/Definir-Senha/([a-f0-9-]{36})$~D', (string) $path, $match) && in_array($method, ['GET', 'POST'], true);
$static = $method === 'GET' && in_array($path, ['/css/website/cliente-portal.css', '/js/portal-password-setup.js'], true);
if (! $webhook && ! $health && ! $setup && ! $static) {
    http_response_code(404);
    exit('Not found');
}

if ($static) {
    header('Content-Type: '.(str_ends_with($path, '.css') ? 'text/css' : 'application/javascript').'; charset=UTF-8');
    header('Cache-Control: no-store');
    readfile($project.'/public'.$path);
    exit;
}

$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = '443';
$_SERVER['HTTP_HOST'] = parse_url($runtime['url'], PHP_URL_HOST);
$_SERVER['REQUEST_SCHEME'] = 'https';
try {
    $app = require $project.'/bootstrap/app.php';
    $request = Request::capture();
    $app->instance('request', $request);
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    config(['app.debug' => false, 'app.url' => $runtime['url'], 'portal-access.public_url' => $runtime['url']]);
    URL::forceRootUrl($runtime['url']);
    URL::forceScheme('https');
    $database = config('database.connections.'.config('database.default').'.database');
    $company = (int) ($runtime['empresa_id'] ?? 0);
    $customer = (int) ($runtime['customer_id'] ?? 0);
    if (! app()->environment(['local', 'testing', 'development']) || $database !== 'logigate_testing'
        || ! DB::table('empresas')->where('id', $company)->where('NIF', 'DEMO-META-2026')->exists()
        || ! DB::table('customers')->where('id', $customer)->where('empresa_id', $company)->where('CustomerID', 'DEMO-META-IMPORTADOR')->exists()) {
        http_response_code(503);
        exit('Ambiente de demonstração inválido.');
    }
    if ($health) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'ok', 'database' => $database, 'empresa_id' => $company, 'customer_id' => $customer]);
        exit;
    }
    if ($setup && ! PortalAccessNotification::whereKey($match[1])->where('empresa_id', $company)->where('customer_id', $customer)->exists()) {
        http_response_code(404);
        exit('Not found');
    }
    $response = $kernel->handle($request);
    @file_put_contents($project.'/storage/app/runtime/meta-review-events.jsonl', json_encode([
        'at' => gmdate('c'), 'kind' => $webhook ? 'webhook' : 'portal_setup', 'method' => $method,
        'status' => $response->getStatusCode(), 'empresa_id' => $company,
        'mobile' => $setup && preg_match('/Android|iPhone|Mobile/i', $request->userAgent() ?? '') === 1,
    ]).PHP_EOL, FILE_APPEND | LOCK_EX);
    $response->send();
    $kernel->terminate($request, $response);
} catch (Throwable $exception) {
    @file_put_contents($project.'/storage/app/runtime/meta-review-gateway-error.json', json_encode([
        'type' => get_class($exception), 'file' => basename($exception->getFile()), 'line' => $exception->getLine(),
    ]));
    http_response_code(503);
    echo 'Demonstração temporariamente indisponível.';
}
