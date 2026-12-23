<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))

    // ROTAS PRINCIPAIS
    ->withRouting(
        web: [
            __DIR__ . '/../routes/entrada.php',
            __DIR__ . '/../routes/web.php',       // Rotas normais
            __DIR__ . '/../routes/portal.php',    // Rotas do portal do cliente
            __DIR__ . '/../routes/master.php',    // Rotas admin SEPARADAS
            __DIR__ . '/../routes/customers.php', // Rotas clientes
            __DIR__ . '/../routes/test.php',      // Rotas de teste
        ],

        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
    )

    // MIDDLEWARES
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [\App\Http\Middleware\ValidarSessaoHonga::class, \App\Http\Middleware\SetCompanyPermissionTeam::class, \App\Http\Middleware\EnsureModuleEntitlement::class]);
        $middleware->validateCsrfTokens(except: ['honga-auth/webhook', 'webhooks/honga-yetu']);
        $middleware->prependToPriorityList(
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\SetCompanyPermissionTeam::class,
        );

        $middleware->alias([
            'empresa.active' => \App\Http\Middleware\EnsureActiveEmpresa::class,
            'auth' => \App\Http\Middleware\Authenticate::class,
            'admin.master'   => \App\Http\Middleware\AdminMasterMiddleware::class,
            'customer.auth'  => \App\Http\Middleware\CustomerAuthMiddleware::class,
            'cliente.portal.active' => \App\Http\Middleware\ClientePortalEnsureActive::class,
            'check.subscription' => \App\Http\Middleware\CheckSubscription::class,
            'facturacao.hongayetu.active' => \App\Http\Middleware\EnsureFacturacaoHongayetuActiva::class,
        ]);

        /**
         * IMPORTANTE:
         * NÃO adicionamos nada global
         * que force autenticação nas rotas admin.
         */
    })

    // EXCEÇÕES
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['code', 'token']);
        //
    })

    ->create();
