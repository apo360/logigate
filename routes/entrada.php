<?php

use App\Http\Controllers\CompletarRegistoHongaController;
use App\Http\Controllers\HongaAuthController;
use App\Http\Controllers\HongaWebhookController;
use App\Http\Controllers\LigacaoLogigateController;
use Illuminate\Support\Facades\Route;

Route::get('/honga-auth/redirect', [HongaAuthController::class, 'redirect'])->middleware('guest')->name('honga.redirect');
Route::get('/honga-auth/callback', [HongaAuthController::class, 'callback'])->middleware('guest')->name('honga.callback');
Route::get('/honga-auth/logout-silent', [HongaAuthController::class, 'silentLogout'])->name('honga.logout-silent');
Route::post('/honga-auth/webhook', [HongaWebhookController::class, 'conta'])->name('honga.webhook');
Route::post('/webhooks/honga-yetu', [HongaWebhookController::class, 'pagamento'])->name('honga.pagamento.webhook');
Route::middleware('auth')->group(function () {
    Route::get('/completar-registo', [CompletarRegistoHongaController::class, 'index'])->name('honga.registo');
    Route::post('/completar-registo', [CompletarRegistoHongaController::class, 'store'])->name('honga.registo.store');
});

Route::middleware(['auth', 'empresa.active'])->group(function () {
    Route::get('/integracoes/ligacao-logigate', [LigacaoLogigateController::class, 'index'])->name('honga.ligacao');
    Route::post('/integracoes/ligacao-logigate', [LigacaoLogigateController::class, 'store'])->name('honga.ligacao.store');
});
