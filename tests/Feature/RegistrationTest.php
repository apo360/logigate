<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Laravel\Jetstream\Jetstream;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_registration_screen_cannot_be_rendered_if_support_is_disabled(): void
    {
        if (Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is enabled.');
        }

        $response = $this->get('/register');

        $response->assertStatus(404);
    }

    public function test_new_users_can_register(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $this->mock(\App\Http\Controllers\ArquivoController::class)->shouldReceive('createMasterFolder')->andReturnNull();
        $plan = \App\Models\Plano::create(['nome' => 'Gratuito QA', 'codigo' => 'qa-free', 'descricao' => 'Plano fictício', 'status' => 'activo', 'is_free' => true, 'preco_mensal' => 0, 'preco_trimestral' => 0, 'preco_semestral' => 0, 'preco_anual' => 0]);
        $this->get('/register?plano='.$plan->id)->assertOk()->assertSee('Gratuito QA');
        $response = $this->post('/register', [
            'empresa' => 'Empresa fictícia registo', 'nif' => '9531226001',
            'plano_id' => $plan->id, 'modalidade_pagamento' => 'monthly',
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }
}
