<?php

namespace Tests\Feature\Honga;

use App\Livewire\Forms\ClienteQuickForm;
use App\Models\Empresa;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class QuickCustomerModalTest extends TestCase
{
    use DatabaseTransactions;

    public function test_opening_modal_preserves_the_locked_company_snapshot(): void
    {
        $this->assertSame(getenv('V1_TEST_DATABASE') ?: 'logigate_testing', config('database.connections.mysql.database'));
        $user = User::create(['name' => 'Modal test', 'email' => Str::uuid().'@example.test', 'password' => 'password']);
        $empresa = Empresa::create(['Empresa' => 'Modal '.Str::uuid(), 'NIF' => (string) random_int(1000000000, 9999999999), 'Endereco_completo' => 'Luanda']);
        $user->empresas()->attach($empresa->id);
        $this->actingAs($user);
        TenantContext::setEmpresa($user, $empresa);
        Livewire::test(ClienteQuickForm::class)->assertSet('activeEmpresaSnapshot', $empresa->id)->call('open')
            ->assertSet('activeEmpresaSnapshot', $empresa->id)->set('CompanyName', 'Fictício')->call('close')->assertSet('showModal', false);
    }

    public function test_company_switch_still_rejects_a_stale_modal(): void
    {
        $user = User::create(['name' => 'Modal test', 'email' => Str::uuid().'@example.test', 'password' => 'password']);
        $first = Empresa::create(['Empresa' => 'Modal '.Str::uuid(), 'NIF' => (string) random_int(1000000000, 9999999999), 'Endereco_completo' => 'Luanda']);
        $second = Empresa::create(['Empresa' => 'Modal '.Str::uuid(), 'NIF' => (string) random_int(1000000000, 9999999999), 'Endereco_completo' => 'Luanda']);
        $user->empresas()->attach([$first->id, $second->id]);
        $this->actingAs($user);
        TenantContext::setEmpresa($user, $first);
        $modal = Livewire::test(ClienteQuickForm::class)->call('open');
        TenantContext::setEmpresa($user, $second);
        $modal->call('close')->assertForbidden();
    }
}
