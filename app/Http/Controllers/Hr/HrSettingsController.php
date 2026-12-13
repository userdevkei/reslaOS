<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Skill;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M019 setup: departments and the skills catalogue. */
class HrSettingsController extends Controller
{
    public function departments(): View
    {
        return view('hr.departments', ['departments' => Department::with(['parent', 'head'])->withCount(['employees' => fn ($q) => $q->current()])->orderBy('name')->get(),
            'staff' => Employee::current()->orderBy('first_name')->get()->mapWithKeys(fn ($e) => [$e->id => $e->name])]);
    }

    public function departmentSave(Request $request, ?Department $department = null): RedirectResponse
    {
        $d = $request->validate(['code' => ['required', 'alpha_dash', 'max:20', Rule::unique('departments', 'code')->ignore($department?->id)], 'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', Rule::exists('departments', 'id'), Rule::notIn([$department?->id])], 'head_employee_id' => ['nullable', Rule::exists('employees', 'id')],
            'cost_centre' => ['nullable', 'string', 'max:30']]);
        $d['code'] = strtoupper($d['code']);
        $d['is_active'] = $request->boolean('is_active', true);
        $department?->exists ? $department->update($d) : Department::create($d);

        return redirect()->route('hr.departments')->with('status', 'Department saved.');
    }

    public function departmentUpdate(Request $request, Department $department): RedirectResponse
    {
        return $this->departmentSave($request, $department);
    }

    public function skillSave(Request $request): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120', 'unique:skills,name'], 'category' => ['nullable', 'string', 'max:40'], 'requires_certificate' => ['nullable', 'boolean']]);
        Skill::create($d + ['requires_certificate' => $request->boolean('requires_certificate')]);

        return back()->with('status', 'Skill added to the catalogue.');
    }
}
