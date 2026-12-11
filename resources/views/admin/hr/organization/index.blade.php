@extends('layouts.admin')
@section('title', 'Departments & Positions')
@section('content')
<div class="space-y-6">
    <div><h1 class="text-2xl font-extrabold text-slate-900">Departments &amp; Positions</h1><p class="text-xs text-slate-500">Company-specific organization structure</p></div>

    @if(session('success'))<div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs font-semibold text-emerald-800">{{ session('success') }}</div>@endif
    @if($errors->any())<div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800"><ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if($warning = session('assignment_warning'))
        <div role="alert" class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-950">
            <h2 class="text-sm font-extrabold">Reassign records before deleting</h2>
            <p class="mt-1 text-xs">{{ $warning['message'] }}</p>
            @if(! empty($warning['employees']))
                <ul class="mt-3 space-y-1 text-xs">
                    @foreach($warning['employees'] as $assignedEmployee)
                        <li><a class="font-bold text-indigo-700 underline" href="{{ route('admin.hr.employees.edit', $assignedEmployee['id']) }}">{{ $assignedEmployee['name'] }} ({{ $assignedEmployee['employee_id'] }}) — edit employee assignment</a></li>
                    @endforeach
                </ul>
            @endif
            @if(! empty($warning['positions']))
                <p class="mt-3 text-xs font-bold">Positions attached to this department:</p>
                <ul class="mt-1 space-y-1 text-xs">@foreach($warning['positions'] as $assignedPosition)<li><a class="font-bold text-indigo-700 underline" href="{{ route('admin.hr.organization.index') }}#position-{{ $assignedPosition['id'] }}">{{ $assignedPosition['title'] }} — edit or delete position</a></li>@endforeach</ul>
            @endif
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-4 text-sm font-extrabold">Departments</h2>
            <form method="POST" action="{{ route('admin.hr.departments.store') }}" class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2">@csrf
                <select name="company" required class="rounded-lg border border-slate-300 px-3 py-2 text-xs"><option value="ARTSCI">ARTSCI</option><option value="AFC">AFC</option></select>
                <input name="name" required placeholder="Department name" class="rounded-lg border border-slate-300 px-3 py-2 text-xs">
                <input name="code" placeholder="Code" class="rounded-lg border border-slate-300 px-3 py-2 text-xs">
                <button class="rounded-lg bg-indigo-600 text-xs font-bold text-white">Add Department</button>
            </form>
            <div class="divide-y divide-slate-100">
                @forelse($departments as $department)
                    <div class="space-y-2 py-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div><div class="text-xs font-bold">{{ $department->name }}</div><div class="text-[10px] text-slate-400">{{ $department->company }} · {{ $department->employees_count }} employee(s) · {{ $department->code ?: 'No code' }} · {{ $department->is_active ? 'Active' : 'Inactive' }}</div></div>
                            <div class="flex items-center gap-3">
                                <form method="POST" action="{{ route('admin.hr.departments.toggle', $department) }}">@csrf @method('PATCH')<button class="text-xs font-bold {{ $department->is_active ? 'text-rose-600' : 'text-emerald-600' }}">{{ $department->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                                <form method="POST" action="{{ route('admin.hr.departments.destroy', $department) }}" onsubmit="return confirm('Delete this department? If it has employees or positions, HR will be shown who must be reassigned first.');">@csrf @method('DELETE')<button class="text-xs font-bold text-rose-700">Delete</button></form>
                            </div>
                        </div>
                        <details class="rounded-lg border border-slate-200 p-3">
                            <summary class="cursor-pointer text-xs font-bold text-indigo-700">Edit department</summary>
                            <form method="POST" action="{{ route('admin.hr.departments.update', $department) }}" class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">@csrf @method('PUT')
                                <label class="text-[11px] font-bold text-slate-600">Company<select name="company" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"><option value="ARTSCI" @selected($department->company === 'ARTSCI')>ARTSCI</option><option value="AFC" @selected($department->company === 'AFC')>AFC</option></select></label>
                                <label class="text-[11px] font-bold text-slate-600">Department name<input name="name" required maxlength="255" value="{{ $department->name }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"></label>
                                <label class="text-[11px] font-bold text-slate-600">Code<input name="code" maxlength="50" value="{{ $department->code }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"></label>
                                <label class="text-[11px] font-bold text-slate-600 sm:col-span-2">Description<textarea name="description" maxlength="2000" rows="2" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">{{ $department->description }}</textarea></label>
                                <button class="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-bold text-white sm:col-span-2">Save department changes</button>
                            </form>
                        </details>
                    </div>
                @empty
                    <p class="py-3 text-xs text-slate-400">No departments.</p>
                @endforelse
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-4 text-sm font-extrabold">Positions</h2>
            <form method="POST" action="{{ route('admin.hr.positions.store') }}" class="position-create-form mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2">@csrf
                <select name="company" required class="position-company rounded-lg border border-slate-300 px-3 py-2 text-xs"><option value="ARTSCI" @selected(old('company') === 'ARTSCI')>ARTSCI</option><option value="AFC" @selected(old('company') === 'AFC')>AFC</option></select>
                <select name="department_id" class="position-department rounded-lg border border-slate-300 px-3 py-2 text-xs"><option value="">No department</option>@foreach($departments as $department)<option value="{{ $department->id }}" data-company="{{ $department->company }}" @selected((string) old('department_id') === (string) $department->id) @if(old('company', 'ARTSCI') !== $department->company) hidden disabled @endif>{{ $department->company }} · {{ $department->name }}</option>@endforeach</select>
                <input name="title" required value="{{ old('title') }}" placeholder="Position title" class="rounded-lg border border-slate-300 px-3 py-2 text-xs">
                <button class="rounded-lg bg-indigo-600 text-xs font-bold text-white">Add Position</button>
            </form>
            <div class="divide-y divide-slate-100">
                @forelse($positions as $position)
                    <div id="position-{{ $position->id }}" class="space-y-2 py-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div><div class="text-xs font-bold">{{ $position->title }}</div><div class="text-[10px] text-slate-400">{{ $position->company }} · {{ $position->department?->name ?? 'No department' }} · {{ $position->employees_count }} employee(s) · {{ $position->is_active ? 'Active' : 'Inactive' }}</div></div>
                            <div class="flex items-center gap-3">
                                <form method="POST" action="{{ route('admin.hr.positions.toggle', $position) }}">@csrf @method('PATCH')<button class="text-xs font-bold {{ $position->is_active ? 'text-rose-600' : 'text-emerald-600' }}">{{ $position->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                                <form method="POST" action="{{ route('admin.hr.positions.destroy', $position) }}" onsubmit="return confirm('Delete this position? If employees are assigned, HR will be shown who must be reassigned first.');">@csrf @method('DELETE')<button class="text-xs font-bold text-rose-700">Delete</button></form>
                            </div>
                        </div>
                        <details class="rounded-lg border border-slate-200 p-3">
                            <summary class="cursor-pointer text-xs font-bold text-indigo-700">Edit position</summary>
                            <form method="POST" action="{{ route('admin.hr.positions.update', $position) }}" class="position-edit-form mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">@csrf @method('PUT')
                                <label class="text-[11px] font-bold text-slate-600">Company<select name="company" class="position-company mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"><option value="ARTSCI" @selected($position->company === 'ARTSCI')>ARTSCI</option><option value="AFC" @selected($position->company === 'AFC')>AFC</option></select></label>
                                <label class="text-[11px] font-bold text-slate-600">Department<select name="department_id" class="position-department mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"><option value="">No department</option>@foreach($departments as $department)<option value="{{ $department->id }}" data-company="{{ $department->company }}" @selected((string) $position->department_id === (string) $department->id) @if($position->company !== $department->company) hidden disabled @endif>{{ $department->company }} · {{ $department->name }}</option>@endforeach</select></label>
                                <label class="text-[11px] font-bold text-slate-600">Position title<input name="title" required maxlength="255" value="{{ $position->title }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"></label>
                                <label class="text-[11px] font-bold text-slate-600 sm:col-span-2">Description<textarea name="description" maxlength="2000" rows="2" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">{{ $position->description }}</textarea></label>
                                <button class="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-bold text-white sm:col-span-2">Save position changes</button>
                            </form>
                        </details>
                    </div>
                @empty
                    <p class="py-3 text-xs text-slate-400">No positions.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>

<script>
document.querySelectorAll('.position-edit-form, .position-create-form').forEach(form => {
    const company = form.querySelector('.position-company');
    const department = form.querySelector('.position-department');
    const departmentOptions = Array.from(department.options).filter(option => option.dataset.company);

    const filterDepartments = (preserve = department.value) => {
        departmentOptions.forEach(option => {
            const visible = option.dataset.company === company.value;
            option.hidden = !visible;
            option.disabled = !visible;
        });
        if (preserve && departmentOptions.some(option => option.value === preserve && option.dataset.company === company.value)) {
            department.value = preserve;
        } else {
            department.value = '';
        }
    };

    company.addEventListener('change', () => filterDepartments());
    filterDepartments(department.value);
});
</script>
@endsection
