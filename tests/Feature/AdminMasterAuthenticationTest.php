<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminMasterAuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Route::middleware('web')->post('/qa-admin-pin', [\App\Http\Controllers\Admin\AdminAuthController::class, 'verifyPin']);
        \Illuminate\Support\Facades\Route::get('/qa-admin-home', fn () => 'admin')->name('admin.dashboard');
        app('router')->getRoutes()->refreshNameLookups();
    }

    public function test_admin_pin_is_validated_against_configured_hash(): void
    {
        config([
            'security.admin_master_secret' => Hash::make('654321'),
        ]);

        $response = $this->postJson('/qa-admin-pin', [
            'pin' => '654321',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertTrue(
            (bool) session(config('admin.session_key', 'is_admin_master'))
        );
    }

    public function test_admin_pin_rejects_invalid_secret(): void
    {
        config([
            'security.admin_master_secret' => Hash::make('654321'),
        ]);

        $response = $this->postJson('/qa-admin-pin', [
            'pin' => '111111',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('success', false);
    }
}
