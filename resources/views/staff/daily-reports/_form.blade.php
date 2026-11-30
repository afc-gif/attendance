<div class="bg-white rounded-2xl border border-slate-200 p-4 space-y-3">
    @foreach([
        'work_completed' => 'Work completed',
        'progress' => 'Progress made',
        'outstanding_work' => 'Outstanding work',
        'challenges' => 'Challenges or blockers',
        'support_required' => 'Support required',
        'next_day_plans' => 'Plans for the next working day',
        'additional_notes' => 'Additional notes (optional)',
    ] as $name => $label)
        <label class="block text-xs font-bold text-slate-700">{{ $label }}
            <textarea name="{{ $name }}" rows="3" maxlength="10000" class="mt-1 w-full rounded-xl border-slate-300 text-sm">{{ old($name, $report?->$name) }}</textarea>
        </label>
    @endforeach
    <div class="border-t border-slate-100 pt-3">
        <p class="text-xs font-black text-slate-800">Tasks worked on</p>
        <div data-task-fields class="mt-2 space-y-2">
            @foreach($report?->tasks ?? [] as $index => $task)
                <div class="grid grid-cols-1 gap-2 rounded-xl border border-slate-200 p-3">
                    <input name="tasks[{{ $index }}][description]" value="{{ $task->task_description }}" maxlength="2000" placeholder="Task description" class="w-full rounded-lg border-slate-300 text-xs" required>
                    <select name="tasks[{{ $index }}][status]" class="w-full rounded-lg border-slate-300 text-xs" required>
                        @foreach(['not_started'=>'Not started','in_progress'=>'In progress','completed'=>'Completed','blocked'=>'Blocked'] as $value=>$label)
                            <option value="{{ $value }}" @selected($task->status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <textarea name="tasks[{{ $index }}][progress_details]" rows="2" maxlength="3000" placeholder="Optional progress details" class="w-full rounded-lg border-slate-300 text-xs">{{ $task->progress_details }}</textarea>
                </div>
            @endforeach
        </div>
        <button type="button" onclick="addDailyReportTask(this)" class="mt-2 rounded-lg border border-slate-300 px-3 py-2 text-xs font-bold text-slate-700">Add task</button>
    </div>
    <script>
        function addDailyReportTask(button) {
            const fields = button.parentElement.querySelector('[data-task-fields]');
            const index = fields.children.length;
            const row = document.createElement('div');
            row.className = 'grid grid-cols-1 gap-2 rounded-xl border border-slate-200 p-3';
            row.innerHTML = `<input name="tasks[${index}][description]" maxlength="2000" placeholder="Task description" class="w-full rounded-lg border-slate-300 text-xs" required>
                <select name="tasks[${index}][status]" class="w-full rounded-lg border-slate-300 text-xs" required>
                    <option value="not_started">Not started</option><option value="in_progress">In progress</option><option value="completed">Completed</option><option value="blocked">Blocked</option>
                </select>
                <textarea name="tasks[${index}][progress_details]" rows="2" maxlength="3000" placeholder="Optional progress details" class="w-full rounded-lg border-slate-300 text-xs"></textarea>`;
            fields.appendChild(row);
        }
    </script>
    <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-3 text-sm font-black text-white">{{ $report ? 'Update report' : 'Submit report' }}</button>
</div>
