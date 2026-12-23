<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProtectedLogsRouteTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Feature\Processo\ProcessoTestFixtures;

    public function test_logs_route_requires_authenticated_user(): void
    {
        $this->getJson('/api/log-alert')
            ->assertUnauthorized();
    }

    public function test_logs_route_requires_admin_role(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $this->getJson('/api/log-alert')
            ->assertForbidden();
    }

    public function test_company_admin_cannot_read_unscoped_platform_logs(): void
    {
        [$user, $empresa] = $this->createTenant('LOGS');
        $this->signInTenant($user);
        \App\Support\CompanyRbac::within($empresa->id, function () use ($user, $empresa) {
            $role = new Role(['name' => 'Administrador', 'guard_name' => 'web', 'empresa_id' => $empresa->id]);
            $role->save();
            $user->assignRole($role);
        });
        Sanctum::actingAs($user);
        $this->getJson('/api/log-alert')->assertForbidden();
    }
}
