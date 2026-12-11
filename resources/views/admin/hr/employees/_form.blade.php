@php($employee = $employee ?? null)
@php($selectedCompany = old('company', $employee?->company))
@php($selectedDepartment = old('department_id', $employee?->department_id))
@php($selectedPosition = old('position_id', $employee?->position_id))
@php($initialDepartmentPositions = $positions->filter(fn ($position) => $position->company === $selectedCompany && (string) $position->department_id === (string) $selectedDepartment))
@if($errors->any())
    <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-900">
        <p class="font-extrabold">Please correct the following before saving:</p>
        <ul class="mt-2 list-inside list-disc space-y-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
<div class="bg-white p-6 rounded-xl border border-slate-200 shadow-sm space-y-5">
    <h2 class="font-extrabold text-sm text-slate-800">Personal Information</h2>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <label class="text-xs font-bold text-slate-600">Company *<select id="employee-company" name="company" required class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"><option value="">Select</option>@foreach(['ARTSCI','AFC'] as $company)<option value="{{ $company }}" @selected($selectedCompany === $company)> {{ $company }}</option>@endforeach</select></label>
        <label class="text-xs font-bold text-slate-600">First name *<input name="first_name" required value="{{ old('first_name', $employee?->first_name) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Middle name<input name="middle_name" value="{{ old('middle_name', $employee?->middle_name) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Last name *<input name="last_name" required value="{{ old('last_name', $employee?->last_name) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Date of birth<input type="date" name="date_of_birth" value="{{ old('date_of_birth', optional($employee?->date_of_birth)->format('Y-m-d')) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Gender<select name="gender" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"><option value="">Select</option>@foreach(['Female','Male','Other','Prefer not to say'] as $gender)<option value="{{ $gender }}" @selected(old('gender', $employee?->gender) === $gender)>{{ $gender }}</option>@endforeach</select></label>
        <label class="text-xs font-bold text-slate-600">Nationality<input name="nationality" value="{{ old('nationality', $employee?->nationality) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Phone<input name="phone" value="{{ old('phone', $employee?->phone) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Email<input type="email" name="email" value="{{ old('email', $employee?->email) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"><span class="mt-1 block text-[10px] font-normal text-slate-400">Contact information only. Staff sign in with their employee ID and registered device.</span></label>
    </div>
    <label class="block text-xs font-bold text-slate-600">Residential address<textarea name="residential_address" rows="2" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg">{{ old('residential_address', $employee?->residential_address) }}</textarea></label>
    <label class="block text-xs font-bold text-slate-600">Religion <span class="font-normal text-slate-400">(restricted HR information)</span><input name="religion" value="{{ old('religion', $employee?->religion) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
</div>

<div class="bg-white p-6 rounded-xl border border-slate-200 shadow-sm space-y-5">
    <h2 class="font-extrabold text-sm text-slate-800">Family and Emergency Information</h2>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <label class="text-xs font-bold text-slate-600">Marital status<input name="marital_status" value="{{ old('marital_status', $employee?->marital_status) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Next of kin<input name="next_of_kin" value="{{ old('next_of_kin', $employee?->next_of_kin) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Relationship<input name="next_of_kin_relationship" value="{{ old('next_of_kin_relationship', $employee?->next_of_kin_relationship) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Next-of-kin phone<input name="next_of_kin_phone" value="{{ old('next_of_kin_phone', $employee?->next_of_kin_phone) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Emergency contact name<input name="emergency_contact_name" value="{{ old('emergency_contact_name', $employee?->emergency_contact_name) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Emergency phone<input name="emergency_contact_phone" value="{{ old('emergency_contact_phone', $employee?->emergency_contact_phone) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Emergency relationship<input name="emergency_contact_relationship" value="{{ old('emergency_contact_relationship', $employee?->emergency_contact_relationship) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
    </div>
    <label class="block text-xs font-bold text-slate-600">Next-of-kin address<textarea name="next_of_kin_address" rows="2" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg">{{ old('next_of_kin_address', $employee?->next_of_kin_address) }}</textarea></label>
</div>

<div class="bg-white p-6 rounded-xl border border-slate-200 shadow-sm space-y-5">
    <h2 class="font-extrabold text-sm text-slate-800">Employment Information</h2>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <label class="text-xs font-bold text-slate-600">Department
            <select id="employee-department" name="department_id" @disabled(! $selectedCompany) class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg">
                <option value="">None</option>
                @foreach($departments as $department)
                    <option value="{{ $department->id }}" data-company="{{ $department->company }}" @selected((string) $selectedDepartment === (string) $department->id)>{{ $department->company }} · {{ $department->name }}</option>
                @endforeach
            </select>
            <span id="employee-department-help" class="mt-1 block text-[10px] font-normal text-slate-400">{{ $selectedCompany ? 'Choose a department for this company.' : 'Select a company first.' }}</span>
        </label>
        <label class="text-xs font-bold text-slate-600">Position
            <select id="employee-position" name="position_id" @disabled(! $selectedCompany || ! $selectedDepartment || $initialDepartmentPositions->isEmpty()) class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg">
                <option value="">None</option>
                @foreach($positions as $position)
                    <option value="{{ $position->id }}" data-company="{{ $position->company }}" data-department-id="{{ $position->department_id }}" @selected((string) $selectedPosition === (string) $position->id) @if(($selectedCompany && $selectedCompany !== $position->company) || ($selectedDepartment && (string) $selectedDepartment !== (string) $position->department_id)) hidden disabled @endif>{{ $position->company }} · {{ $position->title }}</option>
                @endforeach
            </select>
            <span id="employee-position-help" class="mt-1 block text-[10px] font-normal text-slate-400">{{ ! $selectedDepartment ? 'Select a department first.' : ($initialDepartmentPositions->isEmpty() ? 'No positions available for this department.' : 'Choose a position for this department.') }}</span>
        </label>
        <label class="text-xs font-bold text-slate-600">Reporting manager<select name="reporting_manager_id" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"><option value="">None</option>@foreach($managers as $manager)<option value="{{ $manager->id }}" @selected(old('reporting_manager_id', $employee?->reporting_manager_id) == $manager->id)>{{ $manager->full_name }} ({{ $manager->employee_id }})</option>@endforeach</select></label>
        <label class="text-xs font-bold text-slate-600">Link existing login account (optional)
            <select name="user_id" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg">
                <option value="">Create a new staff account</option>
                @if($employee?->user)
                    <option value="{{ $employee->user_id }}" selected>{{ $employee->user->name }}</option>
                @endif
                @foreach($users as $user)
                    <option value="{{ $user->id }}" @selected(old('user_id', $employee?->user_id) == $user->id)>{{ $user->name }} · {{ $user->email }}</option>
                @endforeach
            </select>
            <span class="mt-1 block text-[10px] font-normal text-slate-400">A staff account is always created or linked automatically. Give the employee their generated ID to register their device.</span>
        </label>
        <label class="text-xs font-bold text-slate-600">Employment type<select name="employment_type" required class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg">@foreach(['full_time','part_time','contract','intern','temporary'] as $type)<option value="{{ $type }}" @selected(old('employment_type', $employee?->employment_type ?? 'full_time') === $type)>{{ ucfirst(str_replace('_',' ', $type)) }}</option>@endforeach</select></label>
        <label class="text-xs font-bold text-slate-600">Employment date<input type="date" name="employment_date" value="{{ old('employment_date', optional($employee?->employment_date)->format('Y-m-d')) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Probation start<input type="date" name="probation_start_date" value="{{ old('probation_start_date', optional($employee?->probation_start_date)->format('Y-m-d')) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Probation end<input type="date" name="probation_end_date" value="{{ old('probation_end_date', optional($employee?->probation_end_date)->format('Y-m-d')) }}" class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg"></label>
        <label class="text-xs font-bold text-slate-600">Employment status<select name="employment_status" required class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg">@foreach(['active','inactive','terminated','resigned'] as $status)<option value="{{ $status }}" @selected(old('employment_status', $employee?->employment_status ?? 'active') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></label>
        <label class="text-xs font-bold text-slate-600">Confirmation status<select name="confirmation_status" required class="mt-1 w-full px-3 py-2 border border-slate-300 rounded-lg">@foreach(['pending','probation','confirmed'] as $status)<option value="{{ $status }}" @selected(old('confirmation_status', $employee?->confirmation_status ?? 'pending') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></label>
        <label class="text-xs font-bold text-slate-600 md:col-span-2">Daily reporting
            <span class="mt-1 flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 font-normal">
                <input type="hidden" name="daily_reporting_required" value="0">
                <input type="checkbox" name="daily_reporting_required" value="1" @checked(old('daily_reporting_required', $employee?->daily_reporting_required ?? false)) class="rounded border-slate-300 text-indigo-600">
                <span>Require this employee to submit a daily work report</span>
            </span>
        </label>
    </div>
</div>

<script>
(() => {
    const companySelect = document.getElementById('employee-company');
    const departmentSelect = document.getElementById('employee-department');
    const positionSelect = document.getElementById('employee-position');
    const departmentHelp = document.getElementById('employee-department-help');
    const positionHelp = document.getElementById('employee-position-help');

    if (!companySelect || !departmentSelect || !positionSelect) return;

    const departmentOptions = Array.from(departmentSelect.options).filter(option => option.dataset.company);
    const positionOptions = Array.from(positionSelect.options).filter(option => option.dataset.company);

    function renderDepartments(preferredDepartmentId = '') {
        const company = companySelect.value;
        const available = departmentOptions.filter(option => option.dataset.company === company);
        const choices = [new Option('None', '')];
        available.forEach(option => choices.push(new Option(option.textContent.trim(), option.value)));
        departmentSelect.replaceChildren(...choices);

        departmentSelect.disabled = !company;
        if (!company) {
            departmentHelp.textContent = 'Select a company first.';
        } else if (preferredDepartmentId && available.some(option => option.value === preferredDepartmentId)) {
            departmentSelect.value = preferredDepartmentId;
            departmentHelp.textContent = 'Choose a department for this company.';
        } else {
            departmentSelect.value = '';
            departmentHelp.textContent = available.length ? 'Choose a department for this company.' : 'No departments available for this company.';
        }
    }

    function renderPositions(preferredPositionId = '') {
        const company = companySelect.value;
        const departmentId = departmentSelect.value;
        const available = positionOptions.filter(option =>
            option.dataset.company === company && option.dataset.departmentId === departmentId
        );
        const choices = [new Option('None', '')];
        available.forEach(option => choices.push(new Option(option.textContent.trim(), option.value)));
        positionSelect.replaceChildren(...choices);

        positionSelect.disabled = !company || !departmentId || available.length === 0;
        if (!departmentId) {
            positionHelp.textContent = 'Select a department first.';
        } else if (available.length === 0) {
            positionHelp.textContent = 'No positions available for this department.';
        } else {
            if (preferredPositionId && available.some(option => option.value === preferredPositionId)) {
                positionSelect.value = preferredPositionId;
            }
            positionHelp.textContent = 'Choose a position for this department.';
        }
    }

    companySelect.addEventListener('change', () => {
        // A department or position belongs to one company; clear both when the company changes.
        renderDepartments('');
        renderPositions('');
    });

    departmentSelect.addEventListener('change', () => renderPositions(''));

    const initialDepartment = departmentSelect.value;
    const initialPosition = positionSelect.value;
    renderDepartments(initialDepartment);
    renderPositions(initialPosition);
})();
</script>

<div class="bg-white p-6 rounded-xl border border-slate-200 shadow-sm space-y-5">
    <h2 class="font-extrabold text-sm text-slate-800">Secure Documents</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs font-bold text-slate-600">
        @foreach(['cv'=>'CV','certificates'=>'Certificates','identification_document'=>'Identification document','employment_letter'=>'Employment letter','supporting_document'=>'Other supporting document'] as $name => $label)
            <label>{{ $label }}<input type="file" name="{{ $name }}" accept=".pdf,.jpg,.jpeg,.png" class="mt-1 w-full text-xs">@error($name)<span class="mt-1 block text-[11px] font-semibold text-rose-700">{{ $message }}</span>@enderror</label>
        @endforeach
    </div>
</div>

<div class="flex justify-end gap-3">
    <a href="{{ $employee ? route('admin.hr.employees.show', $employee) : route('admin.hr.employees.index') }}" class="px-4 py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700">Cancel</a>
    <button type="submit" class="px-4 py-2.5 rounded-xl bg-indigo-600 text-white text-xs font-bold">{{ $employee ? 'Save Changes' : 'Create Employee' }}</button>
</div>
