<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Services\EmployeeDocumentStorage;
use App\Models\HrDepartment;
use App\Models\HrPosition;
use App\Models\HrSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HrManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function superAdmin(): User
    {
        return User::factory()->create([
            'role' => 'super_admin',
            'status' => 'approved',
        ]);
    }

    public function test_only_super_admin_and_hr_can_access_hr_routes(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'approved']);
        /** @var User $hr */
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);

        $this->actingAs($admin)
            ->get(route('admin.hr.dashboard'))
            ->assertForbidden();

        $this->actingAs($this->superAdmin())
            ->get(route('admin.hr.dashboard'))
            ->assertOk();

        $this->actingAs($hr)
            ->get(route('admin.hr.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Overview')
            ->assertSee('Staff Analytics & Trends', false)
            ->assertSee('Payroll & Salary', false)
            ->assertDontSee(route('admin.users.index'), false)
            ->assertDontSee('Deployment Monitor');

        $this->actingAs($hr)
            ->get(route('admin.attendance.index'))
            ->assertOk();

        $this->actingAs($hr)
            ->get(route('admin.payroll.index'))
            ->assertOk();

        $this->actingAs($hr)
            ->get(route('admin.shifts.index'))
            ->assertOk();

        $this->actingAs($hr)
            ->get(route('admin.users.index'))
            ->assertForbidden();

        $this->actingAs($hr)
            ->get(route('admin.deployments.index'))
            ->assertForbidden();

        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $this->actingAs($staff)
            ->get(route('admin.payroll.index'))
            ->assertForbidden();

        $this->actingAs($hr)
            ->get(route('attendance.dashboard'))
            ->assertOk();
    }

    public function test_hr_employee_profile_links_to_related_reporting_attendance_tasks_and_analytics(): void
    {
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = Employee::create([
            'user_id' => $staff->id,
            'employee_id' => 'ART-INT-0001',
            'company' => 'ARTSCI',
            'first_name' => 'Workflow',
            'last_name' => 'Employee',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'confirmation_status' => 'confirmed',
            'daily_reporting_required' => true,
        ]);

        $this->actingAs($hr)
            ->get(route('admin.hr.employees.show', $employee))
            ->assertOk()
            ->assertSee(route('admin.hr.daily-reports.history', $employee), false)
            ->assertSee(route('admin.attendance.user-history', $staff), false)
            ->assertSee(route('admin.task-management.index', ['employee_id' => $employee->id]), false)
            ->assertSee(e(route('admin.hr.analytics.employee', [
                'employee' => $employee,
                'company' => 'ARTSCI',
                'period' => 'weekly',
                'date' => now(config('app.timezone'))->toDateString(),
            ])), false);

        $this->get(route('admin.hr.daily-reports.history', $employee))->assertOk();
        $this->get(route('admin.attendance.user-history', $staff))->assertOk();
        $this->get(route('admin.task-management.index', ['employee_id' => $employee->id]))->assertOk();
        $this->get(route('admin.hr.analytics.employee', [
            'employee' => $employee,
            'company' => 'ARTSCI',
            'period' => 'weekly',
            'date' => now(config('app.timezone'))->toDateString(),
        ]))->assertOk();
    }

    public function test_hr_role_login_redirects_directly_to_hr_panel(): void
    {
        /** @var User $hr */
        $hr = User::factory()->create([
            'email' => 'hr@example.test',
            'password' => Hash::make('HR password 123!'),
            'role' => 'hr',
            'status' => 'approved',
        ]);

        $this->post(route('login'), [
            'email' => $hr->email,
            'password' => 'HR password 123!',
        ])->assertRedirect(route('admin.hr.dashboard'));

        $this->assertAuthenticatedAs($hr);
    }

    public function test_only_super_admin_can_assign_or_manage_the_hr_role(): void
    {
        $superAdmin = $this->superAdmin();
        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'admin', 'status' => 'approved']);
        /** @var User $hr */
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);

        $this->actingAs($superAdmin)
            ->get(route('admin.users.create'))
            ->assertOk()
            ->assertSee('HR (HR Management Only)');

        $this->actingAs($superAdmin)
            ->put(route('admin.users.update', $staff), [
                'name' => $staff->name,
                'email' => $staff->email,
                'role' => 'hr',
                'status' => 'approved',
                'password' => '',
                'password_confirmation' => '',
            ])->assertRedirect(route('admin.users.show', $staff));

        $this->assertDatabaseHas('users', ['id' => $staff->id, 'role' => 'hr']);

        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'approved']);
        $this->actingAs($admin)
            ->get(route('admin.users.create'))
            ->assertOk()
            ->assertDontSee('HR (HR Management Only)');

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Another HR',
                'email' => 'another.hr@example.test',
                'password' => 'HR password 123!',
                'password_confirmation' => 'HR password 123!',
                'role' => 'hr',
                'status' => 'approved',
            ])->assertSessionHasErrors('role');

        $this->actingAs($admin)
            ->get(route('admin.users.edit', $hr))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.users.show', $hr))
            ->assertOk()
            ->assertDontSee('Change Role &amp; Edit Profile')
            ->assertDontSee('Suspend Account');
    }

    public function test_super_admin_can_create_employee_and_generate_company_specific_ids(): void
    {
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)->post(route('admin.hr.employees.store'), [
            'company' => 'ARTSCI',
            'first_name' => 'Ada',
            'middle_name' => 'Grace',
            'last_name' => 'Lovelace',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'confirmation_status' => 'probation',
        ])->assertRedirect();

        $this->actingAs($superAdmin)->post(route('admin.hr.employees.store'), [
            'company' => 'ARTSCI',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'confirmation_status' => 'confirmed',
        ])->assertRedirect();

        $this->actingAs($superAdmin)->post(route('admin.hr.employees.store'), [
            'company' => 'AFC',
            'first_name' => 'Katherine',
            'last_name' => 'Johnson',
            'employment_type' => 'contract',
            'employment_status' => 'active',
            'confirmation_status' => 'probation',
        ])->assertRedirect();

        $employees = Employee::whereIn('first_name', ['Ada', 'Alan', 'Katherine'])->get();
        $employeeIds = $employees->pluck('employee_id');

        $this->assertCount(3, $employees);
        $this->assertCount(3, $employeeIds->unique());

        foreach ([
            ['Ada', 'ARTSCI', 'ART'],
            ['Alan', 'ARTSCI', 'ART'],
            ['Katherine', 'AFC', 'AFC'],
        ] as [$firstName, $company, $prefix]) {
            $employee = Employee::where('first_name', $firstName)->firstOrFail();

            $this->assertSame($company, $employee->company);
            $this->assertMatchesRegularExpression('/^'.$prefix.'-[1-9]\d{5}$/', $employee->employee_id);
        }
    }

    public function test_employee_company_references_cannot_cross_company_boundaries(): void
    {
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        $artsciDepartment = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'ARTSCI Department']);
        $afcDepartment = HrDepartment::create(['company' => 'AFC', 'name' => 'AFC Department']);
        $artsciPosition = HrPosition::create([
            'company' => 'ARTSCI', 'department_id' => $artsciDepartment->id, 'title' => 'ARTSCI Role',
        ]);
        $afcPosition = HrPosition::create([
            'company' => 'AFC', 'department_id' => $afcDepartment->id, 'title' => 'AFC Role',
        ]);
        $afcManager = Employee::create([
            'employee_id' => 'AFC-MANAGER-1', 'company' => 'AFC', 'first_name' => 'Afc', 'last_name' => 'Manager',
            'employment_type' => 'full_time', 'employment_status' => 'active', 'confirmation_status' => 'confirmed',
        ]);
        $validEmployee = [
            'company' => 'ARTSCI', 'first_name' => 'Boundary', 'last_name' => 'Check',
            'employment_type' => 'full_time', 'employment_status' => 'active', 'confirmation_status' => 'confirmed',
        ];

        $this->actingAs($hr)->post(route('admin.hr.employees.store'), [
            ...$validEmployee, 'department_id' => $afcDepartment->id,
        ])->assertSessionHasErrors('department_id');

        $this->post(route('admin.hr.employees.store'), [
            ...$validEmployee, 'position_id' => $afcPosition->id,
        ])->assertSessionHasErrors('position_id');

        $this->post(route('admin.hr.employees.store'), [
            ...$validEmployee, 'department_id' => $artsciDepartment->id, 'position_id' => $afcPosition->id,
        ])->assertSessionHasErrors('position_id');

        $this->post(route('admin.hr.employees.store'), [
            ...$validEmployee, 'reporting_manager_id' => $afcManager->id,
        ])->assertSessionHasErrors('reporting_manager_id');

        $this->assertDatabaseCount('employees', 1);
        $this->assertDatabaseMissing('employees', ['first_name' => 'Boundary']);
    }

    public function test_hr_employee_id_creates_a_pending_account_without_email_invitation(): void
    {
        Mail::fake();
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)->post(route('admin.hr.employees.store'), [
            'company' => 'AFC',
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'confirmation_status' => 'probation',
        ])->assertRedirect();

        $employee = Employee::where('first_name', 'Grace')->firstOrFail();
        $this->assertNotNull($employee->user);
        $this->assertSame('afc_staff', $employee->user->role);
        $this->assertSame('pending', $employee->user->status);
        $this->assertMatchesRegularExpression('/^AFC-[1-9]\d{5}$/', $employee->employee_id);
        $this->assertSame(strtolower($employee->employee_id).'@staff.invalid', $employee->user->email);
        Mail::assertNothingOutgoing();
    }

    public function test_super_admin_can_load_employee_creation_form(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('admin.hr.employees.create'))
            ->assertOk()
            ->assertSee('Personal Information');
    }

    public function test_employee_profile_edit_search_and_department_management_work(): void
    {
        $superAdmin = $this->superAdmin();
        $department = HrDepartment::create([
            'company' => 'ARTSCI',
            'name' => 'Engineering',
            'is_active' => true,
        ]);

        $employee = Employee::create([
            'employee_id' => 'ART-000001',
            'company' => 'ARTSCI',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'department_id' => $department->id,
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'confirmation_status' => 'confirmed',
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.hr.employees.index', ['search' => 'Ada']))
            ->assertOk()
            ->assertSee('Ada Lovelace');

        $this->actingAs($superAdmin)
            ->get(route('admin.hr.employees.show', $employee))
            ->assertOk()
            ->assertSee('ART-000001');

        $this->actingAs($superAdmin)
            ->put(route('admin.hr.employees.update', $employee), [
                'company' => 'ARTSCI',
                'first_name' => 'Augusta',
                'last_name' => 'Lovelace',
                'department_id' => $department->id,
                'employment_type' => 'full_time',
                'employment_status' => 'active',
                'confirmation_status' => 'confirmed',
            ])->assertRedirect();

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'first_name' => 'Augusta',
        ]);
    }

    public function test_employee_form_filters_active_positions_by_selected_department_and_company(): void
    {
        $superAdmin = $this->superAdmin();
        $artsciDepartment = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Operations', 'is_active' => true]);
        $otherArtsciDepartment = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Finance', 'is_active' => true]);
        $emptyDepartment = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Research', 'is_active' => true]);
        $afcDepartment = HrDepartment::create(['company' => 'AFC', 'name' => 'AFC Operations', 'is_active' => true]);
        $artsciPosition = HrPosition::create([
            'company' => 'ARTSCI', 'department_id' => $artsciDepartment->id, 'title' => 'Operations Lead', 'is_active' => true,
        ]);
        HrPosition::create([
            'company' => 'ARTSCI', 'department_id' => $otherArtsciDepartment->id, 'title' => 'Finance Analyst', 'is_active' => true,
        ]);
        HrPosition::create([
            'company' => 'AFC', 'department_id' => $afcDepartment->id, 'title' => 'AFC Supervisor', 'is_active' => true,
        ]);
        HrPosition::create([
            'company' => 'ARTSCI', 'department_id' => $artsciDepartment->id, 'title' => 'Inactive Position', 'is_active' => false,
        ]);

        $employee = Employee::create([
            'employee_id' => 'ART-DROPDOWN-1', 'company' => 'ARTSCI', 'first_name' => 'Dropdown', 'last_name' => 'Employee',
            'department_id' => $artsciDepartment->id, 'position_id' => $artsciPosition->id,
            'employment_type' => 'full_time', 'employment_status' => 'active', 'confirmation_status' => 'confirmed',
        ]);

        $editResponse = $this->actingAs($superAdmin)->get(route('admin.hr.employees.edit', $employee));
        $editResponse->assertOk()
            ->assertSee('value="'.$artsciDepartment->id.'" data-company="ARTSCI" selected', false)
            ->assertSee('data-company="ARTSCI" data-department-id="'.$artsciDepartment->id.'" selected', false)
            ->assertSee('data-department-id="'.$otherArtsciDepartment->id.'"', false)
            ->assertSee('data-company="AFC" data-department-id="'.$afcDepartment->id.'"', false)
            ->assertSee('renderDepartments(\'\')', false)
            ->assertSee('renderPositions(\'\')', false)
            ->assertDontSee('Inactive Position');
        $this->assertStringContainsString(
            'option.dataset.company === company && option.dataset.departmentId === departmentId',
            $editResponse->getContent()
        );

        $employeeWithoutPosition = Employee::create([
            'employee_id' => 'ART-DROPDOWN-2', 'company' => 'ARTSCI', 'first_name' => 'No', 'last_name' => 'Position',
            'department_id' => $emptyDepartment->id,
            'employment_type' => 'full_time', 'employment_status' => 'active', 'confirmation_status' => 'confirmed',
        ]);
        $this->get(route('admin.hr.employees.edit', $employeeWithoutPosition))
            ->assertOk()
            ->assertSee('No positions available for this department.');

        $this->get(route('admin.hr.employees.create'))
            ->assertOk()
            ->assertSee('Select a department first.')
            ->assertSee('No positions available for this department.')
            ->assertSee('option.dataset.company === company && option.dataset.departmentId === departmentId', false);
    }

    public function test_employee_update_saves_cv_upload_to_employee_document_storage(): void
    {
        Storage::fake('local');
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        $employee = Employee::create([
            'employee_id' => 'ART-CV-UPLOAD-1', 'company' => 'ARTSCI', 'first_name' => 'Resume', 'last_name' => 'Test',
            'employment_type' => 'full_time', 'employment_status' => 'active', 'confirmation_status' => 'confirmed',
        ]);
        $cv = UploadedFile::fake()->create('resume.pdf', 100, 'application/pdf');

        $this->actingAs($hr)->put(route('admin.hr.employees.update', $employee), [
            'company' => 'ARTSCI',
            'first_name' => 'Resume',
            'last_name' => 'Test',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'confirmation_status' => 'confirmed',
            'cv' => $cv,
        ])->assertRedirect(route('admin.hr.employees.show', $employee));

        $document = EmployeeDocument::query()->where('employee_id', $employee->id)->where('document_type', 'cv')->firstOrFail();
        $this->assertTrue(Storage::disk('local')->exists($document->stored_name));
        $this->assertStringStartsWith('hr/employees/'.$employee->employee_id.'/documents/cv/', $document->stored_name);
        $this->assertSame('resume.pdf', $document->original_name);
        $this->assertSame('cv', $document->document_type);
    }

    public function test_employee_documents_page_upload_uses_employee_private_document_folder(): void
    {
        Storage::fake('local');
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        $employee = Employee::create([
            'employee_id' => 'ART-DOC-UPLOAD-1', 'company' => 'ARTSCI', 'first_name' => 'Private', 'last_name' => 'Document',
            'employment_type' => 'full_time', 'employment_status' => 'active', 'confirmation_status' => 'confirmed',
        ]);

        $this->actingAs($hr)->post(route('admin.hr.documents.store', $employee), [
            'document_type' => 'Training Certificate',
            'document' => UploadedFile::fake()->create('certificate.pdf', 100, 'application/pdf'),
        ])->assertRedirect();

        $document = $employee->documents()->firstOrFail();
        $this->assertTrue(Storage::disk('local')->exists($document->stored_name));
        $this->assertStringStartsWith('hr/employees/'.$employee->employee_id.'/documents/training-certificate/', $document->stored_name);
    }

    public function test_document_storage_rejects_a_missing_temporary_file_without_filesystem_error(): void
    {
        $employee = Employee::create([
            'employee_id' => 'ART-MISSING-TEMP-1', 'company' => 'ARTSCI', 'first_name' => 'Missing', 'last_name' => 'Temporary File',
            'employment_type' => 'full_time', 'employment_status' => 'active', 'confirmation_status' => 'confirmed',
        ]);
        $upload = UploadedFile::fake()->create('resume.pdf', 10, 'application/pdf');
        unlink($upload->getPathname());

        try {
            app(EmployeeDocumentStorage::class)->store($employee, $upload, 'cv', 'cv');
            $this->fail('A missing temporary upload should be rejected.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('cv', $exception->errors());
        }
    }

    public function test_hr_can_edit_department_and_position_details(): void
    {
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        $department = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Operatons', 'code' => 'OPS']);
        $position = HrPosition::create([
            'company' => 'ARTSCI', 'department_id' => $department->id, 'title' => 'Operatons Manager',
        ]);

        $this->actingAs($hr)->get(route('admin.hr.organization.index'))
            ->assertOk()->assertSee('Edit department')->assertSee('Edit position');

        $this->put(route('admin.hr.departments.update', $department), [
            'company' => 'ARTSCI', 'name' => 'Operations', 'code' => 'OPER', 'description' => 'Corrected department name.',
        ])->assertRedirect()->assertSessionHas('success');
        $this->put(route('admin.hr.positions.update', $position), [
            'company' => 'ARTSCI', 'department_id' => $department->id, 'title' => 'Operations Manager',
            'description' => 'Corrected position title.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('hr_departments', [
            'id' => $department->id, 'name' => 'Operations', 'code' => 'OPER', 'description' => 'Corrected department name.',
        ]);
        $this->assertDatabaseHas('hr_positions', [
            'id' => $position->id, 'title' => 'Operations Manager', 'department_id' => $department->id,
            'description' => 'Corrected position title.',
        ]);
    }

    public function test_hr_can_create_departments_for_both_companies_and_duplicate_names_return_validation(): void
    {
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        HrDepartment::create(['company' => 'AFC', 'name' => 'Operations']);

        $this->actingAs($hr)->post(route('admin.hr.departments.store'), [
            'company' => 'AFC', 'name' => 'Operations',
        ])->assertSessionHasErrors('name');

        $this->post(route('admin.hr.departments.store'), [
            'company' => 'ARTSCI', 'name' => 'Operations',
        ])->assertRedirect()->assertSessionHas('success');

        $this->post(route('admin.hr.departments.store'), [
            'company' => 'AFC', 'name' => 'Finance',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('hr_departments', ['company' => 'ARTSCI', 'name' => 'Operations']);
        $this->assertDatabaseHas('hr_departments', ['company' => 'AFC', 'name' => 'Finance']);
        $this->assertDatabaseCount('hr_departments', 3);
    }

    public function test_hr_can_create_positions_per_company_and_invalid_or_duplicate_submissions_are_validation_errors(): void
    {
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        $artsciDepartment = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Administration']);
        $afcDepartment = HrDepartment::create(['company' => 'AFC', 'name' => 'Administration']);

        $this->actingAs($hr)->post(route('admin.hr.positions.store'), [
            'company' => 'ARTSCI', 'department_id' => $artsciDepartment->id, 'title' => 'Administrator',
        ])->assertRedirect()->assertSessionHas('success');

        $this->post(route('admin.hr.positions.store'), [
            'company' => 'AFC', 'department_id' => $afcDepartment->id, 'title' => 'Administrator',
        ])->assertRedirect()->assertSessionHas('success');

        $this->post(route('admin.hr.positions.store'), [
            'company' => 'AFC', 'department_id' => $afcDepartment->id, 'title' => 'Administrator',
        ])->assertSessionHasErrors('title');

        $this->post(route('admin.hr.positions.store'), [
            'company' => 'AFC', 'department_id' => $artsciDepartment->id, 'title' => 'AFC Finance Officer',
        ])->assertSessionHasErrors('department_id');

        $this->assertDatabaseCount('hr_positions', 2);
        $this->assertDatabaseHas('hr_positions', [
            'company' => 'ARTSCI', 'department_id' => $artsciDepartment->id, 'title' => 'Administrator',
        ]);
        $this->assertDatabaseHas('hr_positions', [
            'company' => 'AFC', 'department_id' => $afcDepartment->id, 'title' => 'Administrator',
        ]);

        $this->get(route('admin.hr.organization.index'))
            ->assertOk()
            ->assertSee('position-create-form')
            ->assertSee('position-company')
            ->assertSee('position-department');
    }

    public function test_soft_deleted_department_names_and_position_titles_can_be_reused(): void
    {
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        $department = HrDepartment::create(['company' => 'AFC', 'name' => 'Administration']);
        $position = HrPosition::create([
            'company' => 'AFC', 'department_id' => $department->id, 'title' => 'Administrator',
        ]);

        $position->delete();
        $department->delete();

        $this->actingAs($hr)->post(route('admin.hr.departments.store'), [
            'company' => 'AFC', 'name' => 'Administration',
        ])->assertRedirect()->assertSessionHas('success');

        $newDepartment = HrDepartment::query()->where('company', 'AFC')->where('name', 'Administration')->firstOrFail();
        $this->post(route('admin.hr.positions.store'), [
            'company' => 'AFC', 'department_id' => $newDepartment->id, 'title' => 'Administrator',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseCount('hr_departments', 2);
        $this->assertDatabaseCount('hr_positions', 2);
        $this->assertSame(1, HrDepartment::query()->where('company', 'AFC')->where('name', 'Administration')->count());
        $this->assertSame(1, HrPosition::query()->where('company', 'AFC')->where('title', 'Administrator')->count());
    }

    public function test_organization_edits_preserve_company_department_consistency_and_hr_authorization(): void
    {
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'approved']);
        $department = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Operations']);
        $otherDepartment = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Finance']);
        $afcDepartment = HrDepartment::create(['company' => 'AFC', 'name' => 'AFC Operations']);
        $position = HrPosition::create([
            'company' => 'ARTSCI', 'department_id' => $department->id, 'title' => 'Operations Manager',
        ]);
        $employee = Employee::create([
            'employee_id' => 'ART-ORG-1', 'company' => 'ARTSCI', 'first_name' => 'Assigned', 'last_name' => 'Employee',
            'department_id' => $department->id, 'position_id' => $position->id,
            'employment_type' => 'full_time', 'employment_status' => 'active', 'confirmation_status' => 'confirmed',
        ]);

        $this->actingAs($hr)->put(route('admin.hr.departments.update', $department), [
            'company' => 'AFC', 'name' => 'Moved department',
        ])->assertSessionHasErrors('company');
        $this->put(route('admin.hr.positions.update', $position), [
            'company' => 'ARTSCI', 'department_id' => $otherDepartment->id, 'title' => 'Moved position',
        ])->assertSessionHasErrors('department_id');
        $this->put(route('admin.hr.positions.update', $position), [
            'company' => 'AFC', 'department_id' => $afcDepartment->id, 'title' => 'Moved position',
        ])->assertSessionHasErrors('department_id');

        $this->assertSame('ARTSCI', $department->fresh()->company);
        $this->assertSame('ARTSCI', $position->fresh()->company);
        $this->assertSame($employee->id, $position->fresh()->employees()->firstOrFail()->id);

        $this->actingAs($admin)->put(route('admin.hr.departments.update', $department), [
            'company' => 'ARTSCI', 'name' => 'Unauthorized change',
        ])->assertForbidden();
        $this->put(route('admin.hr.positions.update', $position), [
            'company' => 'ARTSCI', 'department_id' => $department->id, 'title' => 'Unauthorized change',
        ])->assertForbidden();
        $this->assertSame('Operations Manager', $position->fresh()->title);
    }

    public function test_hr_can_delete_unassigned_organization_records_and_gets_assignment_guidance_when_in_use(): void
    {
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        $department = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Customer Support']);
        $otherDepartment = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Client Services']);
        $position = HrPosition::create([
            'company' => 'ARTSCI', 'department_id' => $department->id, 'title' => 'Support Officer',
        ]);
        $employee = Employee::create([
            'employee_id' => 'ART-DELETE-1', 'company' => 'ARTSCI', 'first_name' => 'Assigned', 'last_name' => 'Staff',
            'department_id' => $department->id, 'position_id' => $position->id,
            'employment_type' => 'full_time', 'employment_status' => 'active', 'confirmation_status' => 'confirmed',
        ]);

        $this->actingAs($hr)->delete(route('admin.hr.departments.destroy', $department))
            ->assertRedirect();
        $this->get(route('admin.hr.organization.index'))
            ->assertOk()
            ->assertSee('This department is assigned to employees.')
            ->assertSee('Assigned Staff')
            ->assertSee($employee->employee_id)
            ->assertSee(route('admin.hr.employees.edit', $employee), false)
            ->assertSee('Support Officer');
        $this->assertFalse($department->fresh()->trashed());

        $this->delete(route('admin.hr.positions.destroy', $position))->assertRedirect();
        $this->get(route('admin.hr.organization.index'))
            ->assertOk()
            ->assertSee('This position is assigned to employees.')
            ->assertSee(route('admin.hr.employees.edit', $employee), false);
        $this->assertFalse($position->fresh()->trashed());

        $employee->update(['department_id' => $otherDepartment->id, 'position_id' => null]);
        $position->update(['department_id' => $otherDepartment->id]);
        $this->delete(route('admin.hr.positions.destroy', $position))->assertSessionHas('success');
        $this->assertTrue(HrPosition::withTrashed()->findOrFail($position->id)->trashed());

        $this->delete(route('admin.hr.departments.destroy', $department))->assertSessionHas('success');
        $this->assertTrue(HrDepartment::withTrashed()->findOrFail($department->id)->trashed());
    }

    public function test_general_admin_cannot_delete_departments_or_positions(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'approved']);
        $department = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Protected Department']);
        $position = HrPosition::create([
            'company' => 'ARTSCI', 'department_id' => $department->id, 'title' => 'Protected Position',
        ]);

        $this->actingAs($admin)->delete(route('admin.hr.departments.destroy', $department))->assertForbidden();
        $this->delete(route('admin.hr.positions.destroy', $position))->assertForbidden();

        $this->assertFalse($department->fresh()->trashed());
        $this->assertFalse($position->fresh()->trashed());
    }

    public function test_document_upload_is_private_and_download_requires_hr_authorization(): void
    {
        Storage::fake('local');
        $superAdmin = $this->superAdmin();
        $employee = Employee::create([
            'employee_id' => 'ART-000001',
            'company' => 'ARTSCI',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'confirmation_status' => 'probation',
        ]);

        $this->actingAs($superAdmin)
            ->post(route('admin.hr.documents.store', $employee), [
                'document_type' => 'identification',
                'document' => UploadedFile::fake()->create('passport.pdf', 100, 'application/pdf'),
            ])->assertRedirect();

        /** @var EmployeeDocument $document */
        $document = $employee->documents()->first();
        $this->assertNotNull($document);
        $this->assertTrue(Storage::disk('local')->exists($document->stored_name));

        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('admin.hr.documents.download', $document))
            ->assertForbidden();

        $this->actingAs($superAdmin)
            ->get(route('admin.hr.documents.download', $document))
            ->assertOk();
    }

    public function test_csv_export_returns_download(): void
    {
        $superAdmin = $this->superAdmin();
        Employee::create([
            'employee_id' => 'AFC-000001',
            'company' => 'AFC',
            'first_name' => 'Katherine',
            'last_name' => 'Johnson',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'confirmation_status' => 'confirmed',
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.hr.reports.export'))
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    public function test_super_admin_can_upload_replace_and_view_passport_photograph(): void
    {
        Storage::fake('local');
        $superAdmin = $this->superAdmin();
        $employee = $this->createCardEligibleEmployee();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        $this->actingAs($superAdmin)
            ->post(route('admin.hr.employees.passport.upload', $employee), [
                'passport_photo' => UploadedFile::fake()->createWithContent('passport.png', $png),
            ])
            ->assertRedirect();

        $employee->refresh();
        $firstPath = $employee->passport_photo_path;
        $this->assertNotNull($firstPath);
        $this->assertTrue(Storage::disk('local')->exists($firstPath));

        $this->actingAs($superAdmin)
            ->post(route('admin.hr.employees.passport.upload', $employee), [
                'passport_photo' => UploadedFile::fake()->createWithContent('replacement.png', $png),
            ])
            ->assertRedirect();

        $employee->refresh();
        $this->assertNotSame($firstPath, $employee->passport_photo_path);
        $this->assertTrue(! Storage::disk('local')->exists($firstPath));
        $this->assertTrue(Storage::disk('local')->exists($employee->passport_photo_path));

        $this->actingAs($superAdmin)
            ->get(route('admin.hr.employees.passport.show', $employee))
            ->assertOk()
            ->assertHeader('cache-control');
    }

    public function test_passport_rejects_invalid_image_and_authorization(): void
    {
        Storage::fake('local');
        $superAdmin = $this->superAdmin();
        $employee = $this->createCardEligibleEmployee();

        $this->actingAs($superAdmin)
            ->post(route('admin.hr.employees.passport.upload', $employee), [
                'passport_photo' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
            ])
            ->assertSessionHasErrors('passport_photo');

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $this->actingAs($superAdmin)
            ->post(route('admin.hr.employees.passport.upload', $employee), [
                'passport_photo' => UploadedFile::fake()->createWithContent('large.png', str_repeat('x', 2100 * 1024).$png),
            ])
            ->assertSessionHasErrors('passport_photo');

        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('admin.hr.employees.passport.show', $employee))
            ->assertForbidden();
    }

    public function test_id_card_preview_and_pdf_support_both_company_brands(): void
    {
        Storage::fake('local');
        $superAdmin = $this->superAdmin();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        foreach (['ARTSCI', 'AFC'] as $company) {
            $employee = $this->createCardEligibleEmployee($company);
            $employee->update([
                'passport_photo_path' => 'hr/employees/'.$employee->employee_id.'/passport/test.png',
                'emergency_contact_name' => 'Grace Johnson',
                'emergency_contact_phone' => '+234 800 123 4567',
                'employment_date' => '2024-01-22',
            ]);
            Storage::disk('local')->put($employee->passport_photo_path, $png);

            $this->actingAs($superAdmin)
                ->post(route('admin.hr.employees.id-card.generate', $employee))
                ->assertRedirect(route('admin.hr.employees.id-card.preview', $employee));

            $this->actingAs($superAdmin)
                ->get(route('admin.hr.employees.id-card.preview', $employee))
                ->assertOk()
                ->assertDontSee('src=""', false);

            $pdfResponse = $this->actingAs($superAdmin)
                ->get(route('admin.hr.employees.id-card.download', $employee))
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');

            $this->assertSame(2, preg_match_all('/\/Type\s*\/Page\b/', $pdfResponse->getContent()));

            $this->actingAs($superAdmin)
                ->post(route('admin.hr.employees.signature.upload', $employee), [
                    'signature' => UploadedFile::fake()->createWithContent('staff-signature.png', $png),
                ])->assertRedirect();

            $this->actingAs($superAdmin)
                ->post(route('admin.hr.settings.id-card-signature.upload', $company), [
                    'signature' => UploadedFile::fake()->createWithContent('hr-signature.png', $png),
                ])->assertRedirect();

            $employee->refresh();
            $hrSignaturePath = HrSetting::getValue('id_card_hr_signature_'.$company);
            $this->assertTrue(Storage::disk('local')->exists($employee->id_card_signature_path));
            $this->assertTrue(Storage::disk('local')->exists($hrSignaturePath));

            $this->actingAs($superAdmin)
                ->get(route('admin.hr.settings.index'))
                ->assertOk()
                ->assertSee('data:image/png;base64,', false);

            $this->actingAs($superAdmin)
                ->get(route('admin.hr.employees.id-card.preview', $employee))
                ->assertOk()
                ->assertSee($employee->full_name)
                ->assertSee($employee->employee_id)
                ->assertSee('Front')
                ->assertSee('Back')
                ->assertSee('EMERGENCY CONTACT')
                ->assertSee('Grace Johnson')
                ->assertSee('+234 800 123 4567')
                ->assertSee($company === 'ARTSCI' ? 'BRINGING . DESIGNING . SCIENCE' : 'FRESHLY CRAFTED SIMPLY DELICIOUS')
                ->assertSee($company === 'ARTSCI' ? 'www.artsci.com.ng' : 'www.afc.com.ng')
                ->assertSee('Location')
                ->assertSee('Date of employment')
                ->assertSee($company);
        }
    }

    public function test_id_card_requires_photo_department_position_and_is_authorized(): void
    {
        $superAdmin = $this->superAdmin();
        $employee = Employee::create([
            'employee_id' => 'ART-000999',
            'company' => 'ARTSCI',
            'first_name' => 'Missing',
            'last_name' => 'Data',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'confirmation_status' => 'probation',
        ]);

        $this->actingAs($superAdmin)
            ->post(route('admin.hr.employees.id-card.generate', $employee))
            ->assertStatus(422);

        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->post(route('admin.hr.employees.id-card.generate', $employee))
            ->assertForbidden();
    }

    protected function createCardEligibleEmployee(string $company = 'ARTSCI'): Employee
    {
        $department = HrDepartment::create([
            'company' => $company,
            'name' => $company.' Engineering',
            'is_active' => true,
        ]);
        $position = HrPosition::create([
            'company' => $company,
            'department_id' => $department->id,
            'title' => 'Software Engineer',
            'is_active' => true,
        ]);

        return Employee::create([
            'employee_id' => $company === 'ARTSCI' ? 'ART-000100' : 'AFC-000100',
            'company' => $company,
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'department_id' => $department->id,
            'position_id' => $position->id,
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'confirmation_status' => 'confirmed',
            'passport_photo_mime' => 'image/png',
        ]);
    }
}
