<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\KpiService;
use App\Services\Settings\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** KPI dictionary (definition, formula, source, owner, target, alert) and the owner's targets. Handbook §4. */
class KpiController extends Controller
{
    public function index(Request $request, KpiService $kpis): View
    {
        $defs = Gate::allows('dashboard.kpis')
            ? collect(config('dashboard.kpis'))->map(fn ($k, $key) => $kpis->definition($key, $k))->all()
            : $kpis->visible($request->user());

        return view('kpis.index', ['defs' => collect($defs), 'areas' => config('dashboard.areas'), 'edit' => Gate::allows('dashboard.kpis'),
            'values' => $kpis->values($defs, null)]);
    }

    public function update(Request $request, SettingsService $settings): RedirectResponse
    {
        $keys = array_keys(config('dashboard.kpis'));
        $d = $request->validate(['k' => ['array'], 'k.*.target' => ['nullable', 'numeric'], 'k.*.alert_op' => ['nullable', 'in:>,<'], 'k.*.alert_value' => ['nullable', 'numeric']]);
        $out = [];
        foreach ($d['k'] ?? [] as $key => $row) {
            if (! in_array($key, $keys, true)) {
                continue;
            }
            $def = config("dashboard.kpis.{$key}");
            $target = $row['target'] ?? null;
            $op = $row['alert_op'] ?? '';
            $val = $row['alert_value'] ?? null;
            $same = (string) $target === (string) ($def['target'] ?? '') && $op === ($def['alert'][0] ?? '') && (string) $val === (string) ($def['alert'][1] ?? '');
            if (! $same) {
                $out[$key] = ['target' => $target !== null ? (float) $target : null, 'alert_op' => $op && $val !== null ? $op : '', 'alert_value' => $op && $val !== null ? (float) $val : null];
            }
        }
        $settings->set('kpi', ['targets' => json_encode($out)], $request->user()->id);
        return back()->with('status', count($out) . ' KPI target(s) differ from the defaults. Dashboards use them now.');
    }
}
