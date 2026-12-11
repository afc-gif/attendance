<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\HrDepartment;
use App\Models\HrPosition;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrganizationController extends Controller
{
    public function index()
    {
        $departments = HrDepartment::withCount('employees')->orderBy('company')->orderBy('name')->get();
        $positions = HrPosition::with('department')->withCount('employees')->orderBy('company')->orderBy('title')->get();

        return view('admin.hr.organization.index', compact('departments', 'positions'));
    }

    public function storeDepartment(Request $request)
    {
        $validated = $request->validate([
            'company' => ['required', Rule::in(['ARTSCI', 'AFC'])],
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('hr_departments', 'name')
                    ->where('company', $request->input('company'))
                    ->whereNull('deleted_at'),
            ],
            'code' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $validated['is_active'] = true;
        HrDepartment::create($validated);

        return back()->with('success', 'Department created successfully.');
    }

    public function updateDepartment(Request $request, HrDepartment $department)
    {
        $validated = $request->validate([
            'company' => ['required', Rule::in(['ARTSCI', 'AFC'])],
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('hr_departments', 'name')
                    ->where('company', $request->input('company'))
                    ->whereNull('deleted_at')
                    ->ignore($department->id),
            ],
            'code' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validated['company'] !== $department->company
            && ($department->employees()->exists() || $department->positions()->exists())) {
            return back()->withErrors([
                'company' => 'A department with employees or positions cannot be moved to another company. Reassign its records first.',
            ])->withInput();
        }

        $department->update($validated);

        return back()->with('success', 'Department updated successfully.');
    }

    public function toggleDepartment(HrDepartment $department)
    {
        $department->update(['is_active' => ! $department->is_active]);

        return back()->with('success', 'Department status updated.');
    }

    public function destroyDepartment(HrDepartment $department)
    {
        $warning = DB::transaction(function () use ($department) {
            $lockedDepartment = HrDepartment::query()->whereKey($department->id)->lockForUpdate()->firstOrFail();

            $positionIds = HrPosition::withTrashed()->where('department_id', $lockedDepartment->id)->pluck('id');
            $assignedEmployees = Employee::query()
                ->where(function ($query) use ($lockedDepartment, $positionIds) {
                    $query->where('department_id', $lockedDepartment->id);
                    if ($positionIds->isNotEmpty()) {
                        $query->orWhereIn('position_id', $positionIds);
                    }
                })
                ->orderBy('first_name')->orderBy('last_name')->get();
            $positions = HrPosition::query()->where('department_id', $lockedDepartment->id)->orderBy('title')->get();

            if ($assignedEmployees->isNotEmpty() || $positions->isNotEmpty()) {
                return [
                    'message' => $assignedEmployees->isNotEmpty()
                        ? 'This department is assigned to employees. Reassign the listed employees and move its positions before deleting the department.'
                        : 'This department still has positions. Move or delete those positions before deleting the department.',
                    'employees' => $assignedEmployees->map(fn (Employee $employee) => [
                        'id' => $employee->id,
                        'name' => $employee->full_name,
                        'employee_id' => $employee->employee_id,
                    ])->values()->all(),
                    'positions' => $positions->map(fn (HrPosition $position) => [
                        'id' => $position->id,
                        'title' => $position->title,
                    ])->values()->all(),
                ];
            }

            $lockedDepartment->delete();
            return null;
        });

        if ($warning !== null) {
            return back()->with('assignment_warning', $warning);
        }

        return back()->with('success', 'Department deleted. The record remains in the database’s soft-delete history.');
    }

    public function storePosition(Request $request)
    {
        $validated = $request->validate([
            'company' => ['required', Rule::in(['ARTSCI', 'AFC'])],
            'department_id' => ['nullable', 'integer', 'exists:hr_departments,id'],
            'title' => [
                'required', 'string', 'max:255',
                Rule::unique('hr_positions', 'title')
                    ->where('company', $request->input('company'))
                    ->whereNull('deleted_at'),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! empty($validated['department_id'])) {
            $department = HrDepartment::query()->findOrFail($validated['department_id']);
            if ($department->company !== $validated['company']) {
                return back()->withErrors([
                    'department_id' => 'Select a department belonging to the position company.',
                ])->withInput();
            }
        }

        $validated['is_active'] = true;
        HrPosition::create($validated);

        return back()->with('success', 'Position created successfully.');
    }

    public function updatePosition(Request $request, HrPosition $position)
    {
        $validated = $request->validate([
            'company' => ['required', Rule::in(['ARTSCI', 'AFC'])],
            'department_id' => ['nullable', 'integer', 'exists:hr_departments,id'],
            'title' => [
                'required', 'string', 'max:255',
                Rule::unique('hr_positions', 'title')
                    ->where('company', $request->input('company'))
                    ->whereNull('deleted_at')
                    ->ignore($position->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! empty($validated['department_id'])) {
            $department = HrDepartment::query()->findOrFail($validated['department_id']);
            if ($department->company !== $validated['company']) {
                return back()->withErrors([
                    'department_id' => 'Select a department belonging to the position company.',
                ])->withInput();
            }
        }

        $associationChanged = $validated['company'] !== $position->company
            || (string) ($validated['department_id'] ?? '') !== (string) ($position->department_id ?? '');
        if ($associationChanged && $position->employees()->exists()) {
            return back()->withErrors([
                'department_id' => 'A position assigned to employees cannot be moved. Reassign those employees first.',
            ])->withInput();
        }

        $position->update($validated);

        return back()->with('success', 'Position updated successfully.');
    }

    public function togglePosition(HrPosition $position)
    {
        $position->update(['is_active' => ! $position->is_active]);

        return back()->with('success', 'Position status updated.');
    }

    public function destroyPosition(HrPosition $position)
    {
        $assignedEmployees = DB::transaction(function () use ($position) {
            $lockedPosition = HrPosition::query()->whereKey($position->id)->lockForUpdate()->firstOrFail();
            $employees = Employee::query()
                ->where('position_id', $lockedPosition->id)
                ->orderBy('first_name')->orderBy('last_name')
                ->get();

            if ($employees->isNotEmpty()) {
                return $employees->map(fn (Employee $employee) => [
                    'id' => $employee->id,
                    'name' => $employee->full_name,
                    'employee_id' => $employee->employee_id,
                ])->values()->all();
            }

            $lockedPosition->delete();
            return [];
        });

        if ($assignedEmployees !== []) {
            return back()->with('assignment_warning', [
                'message' => 'This position is assigned to employees. Reassign the employees below before deleting the position.',
                'employees' => $assignedEmployees,
                'positions' => [],
            ]);
        }

        return back()->with('success', 'Position deleted. The record remains in the database’s soft-delete history.');
    }
}
