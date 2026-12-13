<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\IpUtils;

class ApiClientController extends Controller
{
    public function index(): View
    {
        return view('api-clients.index', ['clients' => ApiClient::query()->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('api-clients.form', ['client' => new ApiClient(['rate_limit_per_minute' => 60, 'scopes' => []])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $client = new ApiClient($this->validated($request));
        $client->created_by = $request->user()->getKey();
        $plain = $client->issueKey();
        $client->save();

        return redirect()->route('api-clients.edit', $client)->with('new_api_key', $plain)
            ->with('status', "API client {$client->name} created. Copy the key now — it will not be shown again.");
    }

    public function edit(ApiClient $client): View
    {
        return view('api-clients.form', ['client' => $client]);
    }

    public function update(Request $request, ApiClient $client): RedirectResponse
    {
        $client->fill($this->validated($request))->save();

        return redirect()->route('api-clients.edit', $client)->with('status', 'API client saved.');
    }

    public function rotate(ApiClient $client): RedirectResponse
    {
        abort_if($client->revoked_at, 422, 'Revoked clients cannot be rotated.');

        $plain = $client->issueKey();
        $client->save();
        audit('api_client.rotated', "Rotated key of API client {$client->name}", $client);

        return redirect()->route('api-clients.edit', $client)->with('new_api_key', $plain)
            ->with('status', 'New key issued. The old key stopped working immediately.');
    }

    public function revoke(ApiClient $client): RedirectResponse
    {
        $client->forceFill(['revoked_at' => now()])->save();

        return redirect()->route('api-clients.index')->with('status', "API client {$client->name} revoked.");
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'                  => ['required', 'string', 'max:120'],
            'scopes'                => ['required', 'array', 'min:1'],
            'scopes.*'              => [Rule::in(array_keys(config('integrations.api_scopes')))],
            'allowed_ips'           => ['nullable', 'string', 'max:2000'],
            'rate_limit_per_minute' => ['required', 'integer', 'between:1,6000'],
            'expires_at'            => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ], ['scopes.required' => 'Choose at least one scope.']);

        $ips = collect(preg_split('/[\s,]+/', (string) ($data['allowed_ips'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))->values();
        foreach ($ips as $ip) {
            // validate single IP or CIDR by checking it against itself
            if (! IpUtils::checkIp(explode('/', $ip)[0], $ip)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['allowed_ips' => "Invalid IP or CIDR: {$ip}"]);
            }
        }

        return [
            'name'                  => $data['name'],
            'scopes'                => array_values($data['scopes']),
            'allowed_ips'           => $ips->isEmpty() ? null : $ips->all(),
            'rate_limit_per_minute' => (int) $data['rate_limit_per_minute'],
            'expires_at'            => isset($data['expires_at']) ? Carbon::createFromFormat('Y-m-d', $data['expires_at'], setting('preferences.timezone'))->endOfDay()->utc() : null,
        ];
    }
}
