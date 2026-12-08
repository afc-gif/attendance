@php($editing = isset($taskModel) && $taskModel)
<div class="space-y-5">
    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm space-y-4">
        <div>
            <label for="title" class="block text-xs font-bold text-slate-700 mb-1.5">Task title</label>
            <input id="title" name="title" required maxlength="255" value="{{ old('title', $taskModel?->title) }}" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:ring-2 focus:ring-indigo-200 focus:border-indigo-500">
            @error('title')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="description" class="block text-xs font-bold text-slate-700 mb-1.5">Description</label>
            <textarea id="description" name="description" rows="5" required maxlength="20000" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:ring-2 focus:ring-indigo-200 focus:border-indigo-500">{{ old('description', $taskModel?->description) }}</textarea>
            @error('description')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label for="priority" class="block text-xs font-bold text-slate-700 mb-1.5">Priority</label>
                <select id="priority" name="priority" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm">
                    @foreach(['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('priority', $taskModel?->priority ?? 'normal') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('priority')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="due_at" class="block text-xs font-bold text-slate-700 mb-1.5">Due date and time <span class="font-normal text-slate-400">(optional)</span></label>
                <input id="due_at" name="due_at" type="datetime-local" value="{{ old('due_at', $taskModel?->due_at?->format('Y-m-d\TH:i')) }}" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm">
                @error('due_at')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    @unless($editing)
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3 mb-4">
                <div><h2 class="font-extrabold text-slate-900">Assign employees</h2><p class="text-xs text-slate-500 mt-1">Employees without linked accounts cannot use staff task actions until an account is linked.</p></div>
                <div class="sm:w-64">
                    <label for="employee-department-filter" class="block text-[11px] font-bold text-slate-600 mb-1">Filter by department</label>
                    <select id="employee-department-filter" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs">
                        <option value="">All departments</option>
                        @foreach($departments as $department)<option value="{{ $department['id'] }}">{{ $department['name'] }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="max-h-96 overflow-y-auto border border-slate-200 rounded-lg divide-y divide-slate-100">
                @forelse($employeeOptions as $employee)
                    <label data-department="{{ $employee['department_id'] ?? '' }}" class="employee-option flex items-start gap-3 p-3 hover:bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="employee_ids[]" value="{{ $employee['id'] }}" @checked(in_array($employee['id'], old('employee_ids', $selectedEmployeeIds ?? []))) class="mt-1 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span class="min-w-0 flex-1"><span class="block text-xs font-bold text-slate-800">{{ $employee['name'] }} <span class="font-normal text-slate-400">· {{ $employee['employee_id'] }}</span></span><span class="block text-[11px] text-slate-500">{{ $employee['department_name'] ?? 'No department' }}</span>
                            @unless($employee['has_user_account'])<span class="inline-block mt-1 text-[10px] font-bold text-amber-800 bg-amber-100 rounded-full px-2 py-0.5">No linked user account</span>@endunless
                        </span>
                    </label>
                @empty
                    <p class="p-5 text-center text-xs text-slate-500">No employees are available.</p>
                @endforelse
            </div>
            @error('employee_ids')<p class="text-xs text-rose-600 mt-2">{{ $message }}</p>@enderror
            @error('employee_ids.*')<p class="text-xs text-rose-600 mt-2">{{ $message }}</p>@enderror
        </div>
    @endunless

    <div class="flex flex-wrap items-center gap-3">
        <button class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-2.5 px-5 rounded-xl shadow-sm">{{ $editing ? 'Save task details' : 'Create task' }}</button>
        <a href="{{ $editing ? route('admin.task-management.show', $taskModel) : route('admin.task-management.index') }}" class="text-xs font-bold text-slate-600 px-3 py-2">Cancel</a>
    </div>
</div>
@unless($editing)
    @push('scripts')
        <script>
            document.getElementById('employee-department-filter')?.addEventListener('change', function () {
                document.querySelectorAll('.employee-option').forEach((row) => {
                    row.hidden = this.value !== '' && row.dataset.department !== this.value;
                });
            });
        </script>
    @endpush
@endunless
