<?php

use App\Models\User;
use App\Notifications\CompanyInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function invitationCompany(User $user, string $role = 'owner'): int
{
    $company = DB::table('companies')->insertGetId(['name' => 'Empresa', 'status' => 'active', 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('company_user')->insert(['company_id' => $company, 'user_id' => $user->id, 'role' => $role, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $plan = DB::table('plans')->insertGetId(['name' => 'Plan', 'code' => 'plan-'.$company, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('subscriptions')->insert(['company_id' => $company, 'plan_id' => $plan, 'created_by' => $user->id, 'status' => 'trialing', 'price' => 0, 'trial_starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29), 'created_at' => now(), 'updated_at' => now()]);
    return $company;
}

test('an invitation can be accepted once by the verified recipient without changing other memberships', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $recipient = User::factory()->create();
    $company = invitationCompany($owner);
    $other = invitationCompany($recipient);
    $this->actingAs($owner)->withSession(['active_company_id' => $company])
        ->post(route('companies.invitations.store'), ['email' => strtoupper($recipient->email), 'role' => 'viewer'])->assertRedirect();
    Notification::assertSentOnDemand(CompanyInvitation::class);
    $invitation = DB::table('company_invitations')->where('company_id', $company)->first();
    $this->assertDatabaseMissing('company_user', ['company_id' => $company, 'user_id' => $recipient->id]);
    $this->actingAs($recipient)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('invitations', 1)->where('invitations.0.role', 'viewer'));
    $this->post(route('invitations.accept', $invitation->id))->assertRedirect(route('dashboard'));
    $this->post(route('invitations.accept', $invitation->id))->assertRedirect(route('dashboard'));
    $this->assertDatabaseCount('company_user', 3);
    $this->assertDatabaseHas('company_user', ['company_id' => $company, 'user_id' => $recipient->id, 'role' => 'viewer']);
    $this->assertDatabaseHas('company_user', ['company_id' => $other, 'user_id' => $recipient->id, 'role' => 'owner']);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('companies', 2)->has('invitations', 0));
});

test('only owners and admins can invite and owner role cannot be assigned', function (string $role, bool $allowed) {
    Notification::fake();
    $user = User::factory()->create();
    $company = invitationCompany($user, $role);
    $this->actingAs($user)->withSession(['active_company_id' => $company]);
    $response = $this->post(route('companies.invitations.store'), ['email' => 'invite@example.com', 'role' => 'operator']);
    $allowed ? $response->assertRedirect() : $response->assertForbidden();
    if ($allowed) {
        $this->post(route('companies.invitations.store'), ['email' => 'other@example.com', 'role' => 'owner'])->assertSessionHasErrors('role');
    }
})->with([['owner', true], ['admin', true], ['manager', false], ['operator', false], ['viewer', false]]);

test('another user, an unverified user and an expired invitation cannot join', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $recipient = User::factory()->unverified()->create();
    $other = User::factory()->create();
    $company = invitationCompany($owner);
    $this->actingAs($owner)->withSession(['active_company_id' => $company])->post(route('companies.invitations.store'), ['email' => $recipient->email, 'role' => 'admin']);
    $id = DB::table('company_invitations')->value('id');
    $this->actingAs($other)->post(route('invitations.accept', $id))->assertNotFound();
    $this->actingAs($recipient)->post(route('invitations.accept', $id))->assertRedirect(route('verification.notice'));
    $recipient->markEmailAsVerified();
    $this->travel(8)->days();
    $this->actingAs($recipient)->post(route('invitations.accept', $id))->assertStatus(410);
    $this->assertDatabaseMissing('company_user', ['company_id' => $company, 'user_id' => $recipient->id]);
});
