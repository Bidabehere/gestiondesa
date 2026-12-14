<?php

namespace App\Http\Controllers;

use App\Notifications\CompanyInvitation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CompanyContextController extends Controller
{
    private function memberships(Request $request)
    {
        return DB::table('company_user')
            ->join('companies', 'companies.id', '=', 'company_user.company_id')
            ->where('company_user.user_id', $request->user()->id)
            ->where('company_user.is_active', true)
            ->whereNull('companies.deleted_at')
            ->select('companies.id', 'companies.name', 'companies.status', 'company_user.role')
            ->orderBy('companies.name')
            ->get();
    }

    public function active(Request $request)
    {
        $memberships = $this->memberships($request);
        $active = $memberships->firstWhere('id', (int) $request->session()->get('active_company_id'));
        if (! $active && $memberships->count() === 1) {
            $active = $memberships->first();
            $request->session()->put('active_company_id', $active->id);
        } elseif (! $active) {
            $request->session()->forget('active_company_id');
        }

        return $active;
    }

    private function canOperate(object $company): bool
    {
        return $company->status === 'active' && DB::table('subscriptions')
            ->where('company_id', $company->id)
            ->where(function ($query) {
                $query->where(function ($q) {
                    $q->where('status', 'active')->where('current_period_starts_at', '<=', now())->where('current_period_ends_at', '>', now());
                })->orWhere(function ($q) {
                    $q->where('status', 'trialing')->where('trial_starts_at', '<=', now())->where('trial_ends_at', '>', now());
                });
            })->exists();
    }

    public function dashboard(Request $request)
    {
        $companies = $this->memberships($request);
        $active = $this->active($request);
        $canManage = $active && in_array($active->role, ['owner', 'admin'], true) && $this->canOperate($active);

        return Inertia::render('dashboard', [
            'companies' => $companies,
            'activeCompany' => $active,
            'canManage' => (bool) $canManage,
            'invitations' => DB::table('company_invitations')
                ->join('companies', 'companies.id', '=', 'company_invitations.company_id')
                ->where('company_invitations.email', Str::lower($request->user()->email))
                ->whereNull('company_invitations.accepted_at')
                ->where('company_invitations.expires_at', '>', now())
                ->whereNull('companies.deleted_at')
                ->select('company_invitations.id', 'company_invitations.role', 'companies.name')
                ->get(),
        ]);
    }

    public function invite(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(['admin', 'manager', 'operator', 'viewer'])],
        ]);
        $email = Str::lower($data['email']);
        $company = DB::transaction(function () use ($request, $data, $email) {
            $id = (int) $request->session()->get('active_company_id');
            $company = DB::table('companies')->where('id', $id)->whereNull('deleted_at')->lockForUpdate()->first();
            $membership = DB::table('company_user')->where('company_id', $id)->where('user_id', $request->user()->id)->where('is_active', true)->lockForUpdate()->first();
            abort_unless($company && $membership && in_array($membership->role, ['owner', 'admin'], true) && $this->canOperate($company), 403);
            $existingMember = DB::table('company_user')->join('users', 'users.id', '=', 'company_user.user_id')
                ->where('company_user.company_id', $id)->whereRaw('LOWER(users.email) = ?', [$email])->exists();
            if ($existingMember) {
                throw ValidationException::withMessages(['email' => 'Esa cuenta ya tiene una membresía en la empresa.']);
            }
            DB::table('company_invitations')->updateOrInsert(
                ['company_id' => $id, 'email' => $email],
                ['invited_by' => $request->user()->id, 'role' => $data['role'], 'expires_at' => now()->addDays(7), 'accepted_at' => null, 'created_at' => now(), 'updated_at' => now()],
            );
            return $company;
        });
        Notification::route('mail', $email)->notify(new CompanyInvitation($company->name, $data['role']));

        return back()->with('status', 'invitation-sent');
    }

    public function acceptInvitation(Request $request, int $invitation)
    {
        DB::transaction(function () use ($request, $invitation) {
            $initial = DB::table('company_invitations')->where('id', $invitation)->first();
            abort_unless($initial && hash_equals($initial->email, Str::lower($request->user()->email)), 404);
            $company = DB::table('companies')->where('id', $initial->company_id)->whereNull('deleted_at')->lockForUpdate()->first();
            $record = DB::table('company_invitations')->where('id', $invitation)->lockForUpdate()->first();
            abort_unless($record && hash_equals($record->email, Str::lower($request->user()->email)), 404);
            if ($record->accepted_at) {
                return;
            }
            abort_if(now()->gte($record->expires_at), 410);
            abort_unless($company && $this->canOperate($company), 403);
            $membership = DB::table('company_user')->where('company_id', $company->id)->where('user_id', $request->user()->id)->lockForUpdate()->first();
            if ($membership && ! $membership->is_active) {
                throw ValidationException::withMessages(['invitation' => 'Tu membresía está inactiva. Contactá a la empresa.']);
            }
            if (! $membership) {
                DB::table('company_user')->insert([
                    'company_id' => $company->id, 'user_id' => $request->user()->id,
                    'role' => $record->role, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('company_invitations')->where('id', $record->id)->update(['accepted_at' => now(), 'updated_at' => now()]);
        });

        return redirect()->route('dashboard')->with('status', 'invitation-accepted');
    }

    public function select(Request $request)
    {
        $data = $request->validate(['company_id' => ['required', 'integer']]);
        abort_unless($this->memberships($request)->contains('id', (int) $data['company_id']), 403);
        $request->session()->put('active_company_id', (int) $data['company_id']);

        return redirect()->route('dashboard');
    }

    public function create(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $id = DB::transaction(function () use ($request, $data) {
            $id = DB::table('companies')->insertGetId([
                'name' => $data['name'], 'created_by' => $request->user()->id,
                'status' => 'pending', 'country' => 'AR', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('company_user')->insert([
                'company_id' => $id, 'user_id' => $request->user()->id,
                'role' => 'owner', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            return $id;
        });
        $request->session()->put('active_company_id', $id);

        return redirect()->route('dashboard');
    }

    public function rename(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        DB::transaction(function () use ($request, $data) {
            $id = (int) $request->session()->get('active_company_id');
            $company = DB::table('companies')->where('id', $id)->whereNull('deleted_at')->lockForUpdate()->first();
            $membership = DB::table('company_user')->where('company_id', $id)->where('user_id', $request->user()->id)->where('is_active', true)->lockForUpdate()->first();
            abort_unless($company && $membership && in_array($membership->role, ['owner', 'admin'], true), 403);
            abort_unless($this->canOperate($company), 403);
            DB::table('companies')->where('id', $id)->update(['name' => $data['name'], 'updated_at' => now()]);
        });

        return redirect()->route('dashboard');
    }

    public function platform(Request $request)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        return Inertia::render('platform', [
            'companies' => DB::table('companies')->whereNull('deleted_at')->select('id', 'name', 'status')->orderBy('name')->get(),
            'subscriptions' => DB::table('subscriptions')->join('companies', 'companies.id', '=', 'subscriptions.company_id')
                ->whereNull('companies.deleted_at')->select('subscriptions.id', 'companies.name', 'subscriptions.status', 'subscriptions.trial_ends_at', 'subscriptions.current_period_ends_at')->get(),
        ]);
    }
}
