<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\WorkshopBay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M018 bays per branch. */
class BayController extends Controller
{
    public function index(): View
    {
        return view('workshop.bays', ['bays' => WorkshopBay::with('branch', 'currentJob')->orderBy('branch_id')->orderBy('code')->get(),
            'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id')]);
    }

    public function save(Request $request, ?WorkshopBay $bay = null): RedirectResponse
    {
        $bay = $bay?->exists ? $bay : null;
        $d = $request->validate([
            'branch_id' => ['required', Rule::exists('branches', 'id')],
            'code' => ['required', 'string', 'max:15', Rule::unique('workshop_bays', 'code')->where('branch_id', $request->input('branch_id'))->ignore($bay?->id)],
            'name' => ['required', 'string', 'max:80'], 'kind' => ['required', Rule::in(array_keys(WorkshopBay::KINDS))], 'is_active' => ['nullable', 'boolean'],
        ]);
        $d['code'] = strtoupper($d['code']);
        $d['is_active'] = $request->boolean('is_active', true);
        if ($bay && ! $d['is_active'] && $bay->currentJob) {
            return back()->withErrors(['is_active' => "Bay {$bay->code} has job {$bay->currentJob->number} on it."]);
        }
        $bay ? $bay->update($d) : WorkshopBay::create($d);

        return back()->with('status', "Bay {$d['code']} saved.");
    }
}
