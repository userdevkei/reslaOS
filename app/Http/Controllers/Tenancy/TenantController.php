<?php

namespace App\Http\Controllers\Tenancy;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDomain;
use App\Tenancy\TenantManager;
use App\Tenancy\TenantProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Administration → Tenants. Exists only on the landlord's site (tenants.manage is denied everywhere else). */
class TenantController extends Controller
{
    // Route middleware can:tenants.manage — that permission is denied on every site except the landlord's (TenantManager::groupEnabled).
    public function __construct(private TenantProvisioner $provisioner, private TenantManager $tenancy) {}

    public function index(): View
    {
        return view('tenants.index', ['tenants' => Tenant::with('domains')->orderByDesc('is_landlord')->orderBy('name')->get(), 'modules' => config('tenancy.modules')]);
    }

    public function create(): View
    {
        return view('tenants.create', ['modules' => $this->optionalModules()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'slug' => ['required', 'string', 'max:40', 'regex:/^[a-zA-Z0-9_\- ]+$/'],
            'domains' => ['required', 'string', 'max:1000'], 'modules' => ['nullable', 'array'], 'modules.*' => [Rule::in(array_keys($this->optionalModules()))],
            'admin_first_name' => ['required', 'string', 'max:60'], 'admin_middle_name' => ['nullable', 'string', 'max:60'], 'admin_last_name' => ['required', 'string', 'max:60'],
            'admin_email' => ['required', 'email', 'max:190'], 'admin_password' => ['nullable', 'string', Password::defaults()],
        ], ['slug.regex' => 'Letters, digits, spaces, - and _ only.']);
        $d['domains'] = preg_split('/[\s,;]+/', $d['domains'], -1, PREG_SPLIT_NO_EMPTY);
        $d['modules'] = $d['modules'] ?? [];
        $tenant = $this->provisioner->create($d, $request->user());
        audit('tenancy.tenant_created', "Tenant {$tenant->name} created ({$tenant->database})", null, [], ['tenant' => $tenant->slug, 'domains' => $d['domains'], 'modules' => $tenant->modules]);

        $problems = $this->provisioner->sendWelcome($tenant);

        return redirect()->route('tenants.edit', $tenant)
            ->with('status', "{$tenant->name} is ready at " . $tenant->primaryDomain() . '. ' . ($problems ? '' : "Welcome and set-password emails sent to {$tenant->admin_email}. ")
                . "Point the domain's DNS to this server and add it to the web server / SSL certificate.")
            ->with($problems ? 'error' : 'none', implode(' ', $problems));
    }

    public function edit(Tenant $tenant): View
    {
        return view('tenants.edit', ['tenant' => $tenant->load(['domains', 'events']), 'modules' => $this->optionalModules(),
            'company' => $this->provisioner->company($tenant), 'admin' => $this->provisioner->admin($tenant)]);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:150'], 'modules' => ['nullable', 'array'], 'modules.*' => [Rule::in(array_keys($this->optionalModules()))],
            'org' => ['nullable', 'array'], 'org.legal_name' => ['nullable', 'string', 'max:150'], 'org.trading_name' => ['nullable', 'string', 'max:150'],
            'org.registration_no' => ['nullable', 'string', 'max:50'], 'org.kra_pin' => ['nullable', 'string', 'max:11', 'regex:/^[A-Za-z][0-9]{9}[A-Za-z]$/'],
            'org.email' => ['nullable', 'email', 'max:150'], 'org.phone' => ['nullable', 'string', 'max:20'], 'org.website' => ['nullable', 'string', 'max:150'],
            'org.po_box' => ['nullable', 'string', 'max:60'], 'org.address' => ['nullable', 'string', 'max:500'], 'org.city' => ['nullable', 'string', 'max:80'], 'org.country' => ['nullable', 'string', 'max:80']],
            ['org.kra_pin.regex' => 'KRA PIN format: a letter, 9 digits, a letter (e.g. P051234567X).']);
        $this->provisioner->update($tenant, $d, $request->user());
        if (isset($d['org']) && in_array($tenant->status, ['active', 'suspended'], true)) {
            $org = $d['org'];
            if (isset($org['kra_pin'])) {
                $org['kra_pin'] = strtoupper($org['kra_pin']);
            }
            $this->provisioner->updateCompany($tenant, $org, $request->user());
        }
        audit('tenancy.tenant_updated', "Tenant {$tenant->name}: modules " . implode(', ', $tenant->moduleKeys()), null, [], ['tenant' => $tenant->slug]);

        return back()->with('status', "{$tenant->name} saved. Users there see the change on their next page.");
    }

    /** The tenant's administrator: name and email (the login). The database is never changed here. */
    public function updateAdmin(Request $request, Tenant $tenant): RedirectResponse
    {
        $d = $request->validate(['admin_first_name' => ['required', 'string', 'max:60'], 'admin_middle_name' => ['nullable', 'string', 'max:60'],
            'admin_last_name' => ['required', 'string', 'max:60'], 'admin_email' => ['required', 'email', 'max:190'], 'send_reset' => ['nullable', 'boolean']]);
        $emailChanged = $this->provisioner->updateAdmin($tenant, $d, $request->user());
        audit('tenancy.admin_updated', "Tenant {$tenant->name}: administrator details updated", null, [], ['tenant' => $tenant->slug, 'email_changed' => $emailChanged]);
        $msg = 'Administrator saved.' . ($emailChanged ? " They now sign in with {$tenant->admin_email}." : '');
        if ($request->boolean('send_reset') || $emailChanged) {
            $err = $this->provisioner->sendPasswordReset($tenant->refresh());
            $msg .= $err ? '' : " Set-password email sent to {$tenant->admin_email}.";
            if ($err) {
                return back()->with('status', $msg)->with('error', $err);
            }
        }

        return back()->with('status', $msg);
    }

    public function sendReset(Request $request, Tenant $tenant): RedirectResponse
    {
        $err = $this->provisioner->sendPasswordReset($tenant);
        $tenant->log('password_reset_sent', ['email' => $tenant->admin_email], $request->user()->name . ' <' . $request->user()->email . '>');

        return back()->with($err ? 'error' : 'status', $err ?: "Password reset email sent to {$tenant->admin_email}.");
    }

    public function sendWelcome(Request $request, Tenant $tenant): RedirectResponse
    {
        $problems = $this->provisioner->sendWelcome($tenant);
        $tenant->log('welcome_sent', ['email' => $tenant->admin_email], $request->user()->name . ' <' . $request->user()->email . '>');

        return back()->with($problems ? 'error' : 'status', $problems ? implode(' ', $problems) : "Welcome and set-password emails sent to {$tenant->admin_email}.");
    }

    public function addDomain(Request $request, Tenant $tenant): RedirectResponse
    {
        $d = $request->validate(['domain' => ['required', 'string', 'max:190'], 'primary' => ['nullable', 'boolean']]);
        $this->provisioner->addDomain($tenant, $d['domain'], $request->boolean('primary'), $request->user());

        return back()->with('status', 'Domain added. Point its DNS to this server and include it in the SSL certificate.');
    }

    public function removeDomain(Request $request, Tenant $tenant, TenantDomain $domain): RedirectResponse
    {
        $this->provisioner->removeDomain($tenant, $domain, $request->user());

        return back()->with('status', "{$domain->domain} removed.");
    }

    public function suspend(Request $request, Tenant $tenant): RedirectResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->provisioner->suspend($tenant, $d['reason'], $request->user());
        audit('tenancy.tenant_suspended', "Tenant {$tenant->name} suspended: {$d['reason']}", null, [], ['tenant' => $tenant->slug]);

        return back()->with('status', "{$tenant->name} suspended: its site shows \"temporarily unavailable\" and its scheduled jobs stop. Data is untouched.");
    }

    public function activate(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->provisioner->activate($tenant, $request->user());
        audit('tenancy.tenant_activated', "Tenant {$tenant->name} reactivated", null, [], ['tenant' => $tenant->slug]);

        return back()->with('status', "{$tenant->name} is active again.");
    }

    public function retry(Request $request, Tenant $tenant): RedirectResponse
    {
        $d = $request->validate(['admin_first_name' => ['required', 'string', 'max:60'], 'admin_middle_name' => ['nullable', 'string', 'max:60'], 'admin_last_name' => ['required', 'string', 'max:60'],
            'admin_email' => ['required', 'email', 'max:190'], 'admin_password' => ['nullable', 'string', Password::defaults()]]);
        $new = $this->provisioner->retry($tenant, $d, $request->user());
        $problems = $this->provisioner->sendWelcome($new);

        return redirect()->route('tenants.edit', $new)->with('status', "{$new->name} is ready.")->with($problems ? 'error' : 'none', implode(' ', $problems));
    }

    private function optionalModules(): array
    {
        return array_filter(config('tenancy.modules'), fn ($m) => empty($m['always']));
    }
}
