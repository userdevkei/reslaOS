<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Integrations\Drivers\Etims\OscuEtims;
use App\Integrations\IntegrationManager;
use App\Integrations\Support\Result;
use App\Models\EtimsDevice;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/** KRA eTIMS devices: one per KRA branch (bhfId) and environment. cmcKey is fetched from KRA or typed in once. */
class EtimsDeviceController extends Controller
{
    public function __construct(private IntegrationManager $integrations) {}

    public function save(Request $request, ?EtimsDevice $device = null): RedirectResponse
    {
        $device = $device?->exists ? $device : new EtimsDevice();

        $data = $request->validateWithBag('device', [
            'environment'   => ['required', Rule::in(['sandbox', 'live'])],
            'branch_id'     => ['nullable', 'string', 'exists:branches,id',
                                Rule::unique('etims_devices')->where('environment', $request->input('environment'))->ignore($device->id)],
            'bhf_id'        => ['required', 'regex:/^\d{2}$/', Rule::unique('etims_devices')->where('environment', $request->input('environment'))->ignore($device->id)],
            'device_serial' => ['required', 'string', 'max:60'],
            'cmc_key'       => ['nullable', 'string', 'max:500'],
            'is_active'     => ['nullable', 'boolean'],
        ], [
            'branch_id.unique' => 'That branch already has a device in this environment.',
            'bhf_id.unique'    => 'That KRA branch id already has a device in this environment.',
            'bhf_id.regex'     => 'KRA branch id is two digits, e.g. 00 for head office.',
        ]);

        if (blank($data['branch_id'] ?? null) && EtimsDevice::where('environment', $data['environment'])->whereNull('branch_id')->whereKeyNot($device->id)->exists()) {
            return back()->withErrors(['branch_id' => 'There is already a default device in this environment. Pick a branch.'], 'device')->withInput();
        }

        $before = $device->exists ? $device->only(['environment', 'branch_id', 'bhf_id', 'device_serial', 'is_active']) : [];
        $serialChanged = $device->exists && ($device->device_serial !== $data['device_serial'] || $device->bhf_id !== $data['bhf_id'] || $device->environment !== $data['environment']);

        $device->fill([
            'environment' => $data['environment'], 'branch_id' => $data['branch_id'] ?? null, 'bhf_id' => $data['bhf_id'],
            'device_serial' => trim($data['device_serial']), 'is_active' => $request->boolean('is_active', true), 'updated_by' => $request->user()->id,
        ]);
        if ($serialChanged) {
            $device->forceFill(['cmc_key' => null, 'status' => 'new', 'initialised_at' => null]);   // old key belongs to the old serial
        }
        if (filled($data['cmc_key'] ?? null)) {
            $device->forceFill(['cmc_key' => trim($data['cmc_key']), 'status' => 'ready', 'last_error' => null, 'initialised_at' => now()]);
        }
        $device->save();

        audit($before ? 'etims.device_updated' : 'etims.device_created', 'eTIMS device ' . $device->label() . ' saved', $device, $before,
            $device->only(['environment', 'branch_id', 'bhf_id', 'device_serial', 'is_active']) + (filled($data['cmc_key'] ?? null) ? ['cmc_key' => 'entered manually'] : []));

        return back()->with('status', 'eTIMS device saved.' . ($device->isReady() ? '' : ' Click Initialise to fetch its cmcKey from KRA.'));
    }

    public function initialise(EtimsDevice $device): RedirectResponse
    {
        $connector = $this->integrations->get('etims');
        $driver = $this->integrations->instantiate($connector);

        if (! $driver instanceof OscuEtims) {
            return back()->with('error', 'Select and save the "KRA eTIMS OSCU" driver first.');
        }
        if ($connector->environment !== $device->environment) {
            return back()->with('error', "The connector is on {$connector->environment}; this device is {$device->environment}. Switch the environment and save first.");
        }

        try {
            $result = $driver->initialise($device);
        } catch (Throwable $e) {
            $device->forceFill(['status' => 'error', 'last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            $result = Result::fail($e->getMessage());
        }

        audit('etims.device_initialised', 'eTIMS device ' . $device->label() . ' initialise: ' . ($result->ok ? 'OK' : 'failed'), $device, meta: ['result' => $result->message]);

        return back()->with($result->ok ? 'status' : 'error', $result->message);
    }

    public function destroy(EtimsDevice $device): RedirectResponse
    {
        if (Invoice::withoutGlobalScopes()->where('etims_device_id', $device->id)->exists()) {
            $device->forceFill(['is_active' => false])->save();
            audit('etims.device_deactivated', 'eTIMS device ' . $device->label() . ' deactivated', $device);

            return back()->with('status', 'Device has signed invoices, so it was deactivated instead of deleted.');
        }

        audit('etims.device_deleted', 'eTIMS device ' . $device->label() . ' deleted', $device);
        $device->delete();

        return back()->with('status', 'eTIMS device deleted.');
    }
}
