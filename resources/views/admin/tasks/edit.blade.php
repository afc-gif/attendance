@extends('layouts.admin')
@section('title', 'Edit Employee Task')
@section('content')
<div class="max-w-4xl mx-auto space-y-5">
    <div><a href="{{ route('admin.task-management.show', $taskModel) }}" class="text-xs font-bold text-indigo-600">← Task details</a><h1 class="text-2xl font-extrabold text-slate-900 mt-2">Edit task</h1><p class="text-xs text-slate-500 mt-1">Task details and employee assignments are saved separately and audited.</p></div>
    <form method="POST" action="{{ route('admin.task-management.update', $taskModel) }}">@csrf @method('PUT') @include('admin.tasks._form')</form>
    <form method="POST" action="{{ route('admin.task-management.assignments.update', $taskModel) }}" class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm space-y-4">
        @csrf @method('PUT')
        <div><h2 class="font-extrabold text-slate-900">Manage assignments</h2><p class="text-xs text-slate-500 mt-1">Uncheck employees to end their current episode. Adding them again later creates a new episode.</p></div>
        <div class="sm:w-64"><label for="employee-department-filter" class="block text-[11px] font-bold text-slate-600 mb-1">Filter by department</label><select id="employee-department-filter" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"><option value="">All departments</option>@foreach($departments as $department)<option value="{{ $department['id'] }}">{{ $department['name'] }}</option>@endforeach</select></div>
        <div class="max-h-96 overflow-y-auto border border-slate-200 rounded-lg divide-y divide-slate-100">
            @foreach($employeeOptions as $employee)
                <label data-department="{{ $employee['department_id'] ?? '' }}" class="employee-option flex items-start gap-3 p-3 hover:bg-slate-50 cursor-pointer"><input type="checkbox" name="employee_ids[]" value="{{ $employee['id'] }}" @checked(in_array($employee['id'], old('employee_ids', $selectedEmployeeIds))) class="mt-1 rounded border-slate-300 text-indigo-600"><span class="min-w-0 flex-1"><span class="block text-xs font-bold text-slate-800">{{ $employee['name'] }} <span class="font-normal text-slate-400">· {{ $employee['employee_id'] }}</span></span><span class="block text-[11px] text-slate-500">{{ $employee['department_name'] ?? 'No department' }}</span>@unless($employee['has_user_account'])<span class="inline-block mt-1 text-[10px] font-bold text-amber-800 bg-amber-100 rounded-full px-2 py-0.5">No linked user account</span>@endunless</span></label>
            @endforeach
        </div>
        @error('employee_ids')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
        <button class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-2.5 px-5 rounded-xl">Save assignments</button>
    </form>
</div>
@push('scripts')<script>document.getElementById('employee-department-filter')?.addEventListener('change', function () { document.querySelectorAll('.employee-option').forEach((row) => { row.hidden = this.value !== '' && row.dataset.department !== this.value; }); });</script>@endpush
@endsection
