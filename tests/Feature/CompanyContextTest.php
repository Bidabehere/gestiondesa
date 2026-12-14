<?php

use App\Enums\PlatformRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function companyFor(User $user, string $name, string $role = 'admin'): int
{
    $id = DB::table('companies')->insertGetId([
        'name' => $name, 'created_by' => $user->id, 'status' => 'active',
        'country' => 'AR', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('company_user')->insert([
        'company_id' => $id, 'user_id' => $user->id, 'role' => $role, 'is_active' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    return $id;
}

function activateCompany(User $user, int $id): void
{
    $plan = DB::table('plans')->insertGetId([
        'name' => 'Plan', 'code' => 'plan-'.$id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('subscriptions')->insert([
        'company_id' => $id, 'plan_id' => $plan, 'status' => 'active', 'price' => 0,
        'created_by' => $user->id, 'current_period_starts_at' => now()->subDay(),
        'current_period_ends_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('a verified user without memberships sees a welcome and creates an owner membership', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->component('dashboard')->has('companies', 0)->where('activeCompany', null));
    $this->post(route('companies.store'), ['name' => 'Nueva empresa'])->assertRedirect(route('dashboard'));
    $this->assertDatabaseHas('companies', ['name' => 'Nueva empresa', 'created_by' => $user->id, 'status' => 'pending']);
    $this->assertDatabaseHas('company_user', ['user_id' => $user->id, 'role' => 'owner']);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('activeCompany.name', 'Nueva empresa')->where('canManage', false));
});

test('one membership is selected automatically and invalid membership is removed', function () {
    $user = User::factory()->create();
    $id = companyFor($user, 'Empresa única');
    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('activeCompany.id', $id));
    DB::table('company_user')->where('company_id', $id)->update(['is_active' => false]);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('activeCompany', null));
});

test('changing companies enforces membership and write permissions', function () {
    $user = User::factory()->create();
    $a = companyFor($user, 'Empresa A', 'admin');
    $b = companyFor($user, 'Empresa B', 'viewer');
    activateCompany($user, $a);
    activateCompany($user, $b);
    $other = User::factory()->create();
    $foreign = companyFor($other, 'Otra empresa');
    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('companies', 2)->where('activeCompany', null));
    $this->post(route('companies.select'), ['company_id' => $foreign])->assertForbidden();
    $this->post(route('companies.select'), ['company_id' => $a])->assertRedirect();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('activeCompany.name', 'Empresa A')->where('activeCompany.role', 'admin')->where('canManage', true));
    $this->patch(route('companies.rename'), ['name' => 'Empresa A editada'])->assertRedirect();
    $this->post(route('companies.select'), ['company_id' => $b])->assertRedirect();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('activeCompany.name', 'Empresa B')->where('activeCompany.role', 'viewer')->where('canManage', false));
    $this->patch(route('companies.rename'), ['name' => 'No autorizado'])->assertForbidden();
    $this->assertDatabaseHas('companies', ['id' => $b, 'name' => 'Empresa B']);
});

test('management requires an active subscription', function () {
    $user = User::factory()->create();
    $id = companyFor($user, 'Empresa', 'admin');
    $this->actingAs($user)->get(route('dashboard'));
    $this->patch(route('companies.rename'), ['name' => 'Cambio'])->assertForbidden();
    $this->assertDatabaseHas('companies', ['id' => $id, 'name' => 'Empresa']);
});

test('platform administration is restricted to superadmins', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('platform'))->assertForbidden();
    $user->platform_role = PlatformRole::SuperAdmin;
    $user->save();
    $this->get(route('platform'))->assertInertia(fn (Assert $page) => $page->component('platform')->has('companies', 0));
});

test('unverified users cannot create companies', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user)->post(route('companies.store'), ['name' => 'Bloqueada'])->assertRedirect(route('verification.notice'));
    $this->assertDatabaseMissing('companies', ['name' => 'Bloqueada']);
});
