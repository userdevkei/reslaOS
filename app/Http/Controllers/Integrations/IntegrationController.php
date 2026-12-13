<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Integrations\IntegrationManager;
use App\Integrations\Support\IntegrationHttp;
use App\Integrations\Support\Result;
use App\Models\IntegrationLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class IntegrationController extends Controller
{
    public function __construct(private IntegrationManager $integrations) {}

    public function index(): View
    {
        return view('integrations.index', ['integrations' => $this->integrations->all()]);
    }

    public function edit(string $integration): View
    {
        $connector = $this->find($integration);

        return view('integrations.edit', [
            'connector' => $connector,
            'logs'      => IntegrationLog::where('integration', $connector->key)->latest('created_at')->limit(30)->get(),
        ]);
    }

    public function update(Request $request, string $integration): RedirectResponse
    {
        $connector = $this->find($integration);
        $drivers   = $connector->definition()['drivers'];

        $request->validate([
            'driver'      => ['required', Rule::in(array_keys($drivers))],
            'environment' => ['nullable', Rule::in(['sandbox', 'live'])],
            'enabled'     => ['nullable', 'boolean'],
        ]);

        $driver = $request->input('driver');
        $fields = $drivers[$driver]['fields'] ?? [];
        $stored = $connector->driverSettings($driver);
        $prefix = "settings.{$driver}.";

        // Validate only the chosen driver's fields. Secrets left blank keep their saved value.
        $rules = [];
        foreach ($fields as $name => $field) {
            $hasSaved = ! empty($field['secret']) && filled($stored[$name] ?? null);
            $required = ! empty($field['required']) && $request->boolean('enabled') && ! $hasSaved;
            $rules[$prefix . $name] = array_merge(
                [$required ? 'required' : 'nullable'],
                match ($field['type'] ?? 'text') {
                    'email'  => ['email', 'max:190'],
                    'number' => ['integer', 'min:1', 'max:65535'],
                    'url'    => ['url', 'max:500'],
                    'select' => [Rule::in(array_keys($field['options'] ?? []))],
                    default  => ['string', 'max:2000'],
                },
            );
        }
        $data = $request->validate($rules, [], collect($fields)->mapWithKeys(fn ($f, $n) => [$prefix . $n => $f['label']])->all());

        $new     = $stored;
        $changed = [];
        foreach ($fields as $name => $field) {
            $value = data_get($data, "settings.{$driver}.{$name}");
            if (! empty($field['secret']) && blank($value)) {
                continue; // keep saved secret
            }
            if (($stored[$name] ?? null) !== $value) {
                $changed[] = $name;
            }
            $new[$name] = $value;
        }

        $before = ['driver' => $connector->driver, 'environment' => $connector->environment, 'enabled' => $connector->enabled];

        $settings          = $connector->settings ?? [];
        $settings[$driver] = $new;

        $connector->fill([
            'driver'      => $driver,
            'environment' => $request->input('environment', $connector->environment) ?: 'sandbox',
            'enabled'     => $request->boolean('enabled'),
        ]);
        $connector->settings   = $settings;
        $connector->updated_by = $request->user()->getKey();
        if ($connector->isDirty(['driver', 'environment']) || $changed !== []) {
            $connector->status = 'unknown';  // credentials changed: previous test result no longer applies
        }
        $connector->save();
        $this->integrations->forget($connector->key);

        if ($connector->key === 'email') {
            $this->integrations->refreshMail();
            Artisan::call('queue:restart'); // queued mail in long-running workers picks up the new settings
        }

        $after = ['driver' => $connector->driver, 'environment' => $connector->environment, 'enabled' => $connector->enabled];
        audit('integration.updated', "Updated {$connector->label()} integration", ['type' => 'integration', 'id' => $connector->key, 'label' => $connector->label()],
            array_diff_assoc($before, $after),
            array_diff_assoc($after, $before) + ($changed ? ['settings_changed' => $changed] : []),
        );

        return redirect()->route('integrations.edit', $connector->key)->with('status', $connector->label() . ' saved.' . ($connector->enabled ? ' Run a connection test next.' : ''));
    }

    public function test(Request $request, string $integration): RedirectResponse
    {
        $connector = $this->find($integration);
        $input     = $request->validate([
            'email'   => ['nullable', 'email'],
            'phone'   => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $result = $connector->key === 'email' ? $this->testEmail($connector, $input['email'] ?? $request->user()->email) : $this->integrations->instantiate($connector)->test($input);
        } catch (Throwable $e) {
            $result = Result::fail($e->getMessage());
        }

        $connector->forceFill([
            'status'          => $result->ok ? 'ok' : 'error',
            'last_checked_at' => now(),
            'last_error'      => $result->ok ? null : mb_substr($result->message, 0, 500),
        ])->save();

        audit('integration.tested', "Tested {$connector->label()}: " . ($result->ok ? 'OK' : 'failed'), ['type' => 'integration', 'id' => $connector->key, 'label' => $connector->label()], meta: ['result' => $result->message]);

        return back()->with($result->ok ? 'status' : 'error', $connector->label() . ' test ' . ($result->ok ? 'passed: ' : 'failed: ') . $result->message);
    }

    public function rotateToken(Request $request, string $integration): RedirectResponse
    {
        $connector = $this->find($integration);
        $connector->webhook_token = Str::random(48);
        $connector->save();

        audit('integration.updated', "Rotated webhook token of {$connector->label()}", ['type' => 'integration', 'id' => $connector->key, 'label' => $connector->label()]);

        return back()->with('status', 'Webhook URLs changed. Update them at the provider now — the old URLs no longer work.');
    }

    public function registerC2b(Request $request): RedirectResponse
    {
        $connector = $this->find('daraja');

        try {
            $result = $this->integrations->mpesa()->registerC2bUrls($connector->webhookUrl('c2b-confirm'), $connector->webhookUrl('c2b-validate'));
        } catch (Throwable $e) {
            $result = Result::fail($e->getMessage());
        }

        audit('integration.updated', 'Registered M-Pesa C2B URLs: ' . ($result->ok ? 'OK' : 'failed'), ['type' => 'integration', 'id' => 'daraja', 'label' => $connector->label()], meta: ['result' => $result->message]);

        return back()->with($result->ok ? 'status' : 'error', 'C2B registration ' . ($result->ok ? 'succeeded: ' : 'failed: ') . $result->message);
    }

    /* ------------------------------------------------------------------ */

    private function find(string $key)
    {
        abort_unless(in_array($key, $this->integrations->keys(), true), 404);

        return $this->integrations->get($key);
    }

    private function testEmail($connector, string $to): Result
    {
        if (! $connector->enabled) {
            return Result::fail('Enable the Email connector and save before testing.');
        }

        $this->integrations->refreshMail();
        app('mail.manager'); // resolves (and configures) the manager if this request hasn't yet

        $started = microtime(true);
        try {
            Mail::raw('This is a test email from ' . config('app.name') . '. Email delivery is configured correctly.', function ($m) use ($to) {
                $m->to($to)->subject('Test email from ' . config('app.name'));
            });
        } catch (Throwable $e) {
            app(IntegrationHttp::class)->log($connector, 'mail.test', [
                'status' => 'failed', 'error' => $e->getMessage(), 'request' => json_encode(['to' => $to]),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);

            return Result::fail($e->getMessage());
        }

        [$from] = $this->integrations->mailFrom();

        return Result::ok("Test email sent to {$to} from {$from} via " . config('mail.default') . '.');
    }
}
