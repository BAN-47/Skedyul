<?php

namespace Tests\Feature;

use App\Http\Middleware\AuditActivityMiddleware;
use App\Models\User;
use App\Services\ScheduleAssignmentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class AdminSchedulesTest extends TestCase
{
    private string $adminId;

    private string $yearId;

    private string $semesterId;

    private string $facultyId;

    private string $courseId;

    private string $sectionId;

    private string $roomId;

    private string $departmentId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(AuditActivityMiddleware::class);

        Schema::create('USER', function (Blueprint $table) {
            $table->string('usr_id')->primary();
            $table->string('usr_name')->nullable();
            $table->string('usr_email')->nullable();
            $table->string('usr_password_hash')->nullable();
            $table->string('usr_role')->nullable();
            $table->boolean('usr_is_active')->default(true);
        });
        Schema::create('academic_year', function (Blueprint $table) {
            $table->uuid('ay_id')->primary();
            $table->string('ay_academic_year')->nullable();
            $table->string('ay_year_label')->nullable();
            $table->boolean('ay_is_active')->default(false);
        });
        Schema::create('semester', function (Blueprint $table) {
            $table->uuid('sem_id')->primary();
            $table->uuid('sem_ay_id');
            $table->string('sem_name');
            $table->date('sem_start_date')->nullable();
            $table->boolean('sem_is_active')->default(false);
            $table->boolean('sem_is_plotting_enabled')->default(false);
        });
        Schema::create('department', function (Blueprint $table) {
            $table->uuid('dept_id')->primary();
            $table->uuid('dept_college_id')->nullable();
            $table->string('dept_name')->nullable();
            $table->string('dept_code')->nullable();
        });
        Schema::create('faculty', function (Blueprint $table) {
            $table->uuid('fac_id')->primary();
            $table->string('fac_usr_id')->nullable();
            $table->uuid('fac_dept_id')->nullable();
            $table->string('fac_first_name')->nullable();
            $table->string('fac_middle_name')->nullable();
            $table->string('fac_last_name')->nullable();
            $table->string('fac_suffix')->nullable();
            $table->boolean('fac_is_placeholder')->default(false);
        });
        Schema::create('course', function (Blueprint $table) {
            $table->uuid('course_id')->primary();
            $table->uuid('course_college_id')->nullable();
            $table->uuid('course_dept_id')->nullable();
            $table->string('course_code')->nullable();
            $table->string('course_name')->nullable();
            $table->decimal('course_units', 5, 2)->nullable();
            $table->decimal('course_lecture_hours', 5, 2)->default(0);
            $table->decimal('course_lab_hours', 5, 2)->default(0);
            $table->boolean('course_is_active')->default(true);
        });
        Schema::create('section', function (Blueprint $table) {
            $table->uuid('sec_id')->primary();
            $table->uuid('sec_dept_id')->nullable();
            $table->uuid('sec_ay_id')->nullable();
            $table->string('sec_name')->nullable();
            $table->unsignedTinyInteger('sec_year_level')->nullable();
            $table->boolean('sec_is_evening')->default(false);
            $table->unsignedInteger('sec_no_of_student')->default(0);
        });
        Schema::create('section_academic_year', function (Blueprint $table) {
            $table->uuid('say_id')->primary();
            $table->uuid('say_sec_id');
            $table->uuid('say_ay_id');
            $table->string('say_sec_name')->nullable();
            $table->unsignedTinyInteger('say_year_level')->nullable();
            $table->boolean('say_is_evening')->default(false);
            $table->unsignedInteger('say_no_of_student')->default(0);
        });
        Schema::create('room', function (Blueprint $table) {
            $table->uuid('room_id')->primary();
            $table->string('room_name')->nullable();
            $table->boolean('room_is_available')->default(true);
        });
        Schema::create('schedule', function (Blueprint $table) {
            $table->uuid('sch_id')->primary();
            $table->uuid('sch_load_id')->nullable();
            $table->uuid('sch_fac_id')->nullable();
            $table->uuid('sch_fac_assignment_dept_id')->nullable();
            $table->uuid('sch_course_id')->nullable();
            $table->uuid('sch_sec_id')->nullable();
            $table->uuid('sch_room_id')->nullable();
            $table->uuid('sch_sem_id');
            $table->string('sch_day')->nullable();
            $table->string('sch_shift')->nullable();
            $table->string('sch_start_time')->nullable();
            $table->string('sch_end_time')->nullable();
            $table->string('sch_status')->nullable();
            $table->boolean('sch_is_active')->default(true);
            $table->timestamp('sch_created_at')->nullable();
            $table->timestamp('sch_updated_at')->nullable();
        });

        $this->adminId = (string) Str::uuid();
        $this->yearId = (string) Str::uuid();
        $this->semesterId = (string) Str::uuid();
        $this->facultyId = (string) Str::uuid();
        $this->courseId = (string) Str::uuid();
        $this->sectionId = (string) Str::uuid();
        $this->roomId = (string) Str::uuid();
        $this->departmentId = (string) Str::uuid();

        DB::table('USER')->insert([
            'usr_id' => $this->adminId,
            'usr_name' => 'Admin',
            'usr_email' => 'admin@example.com',
            'usr_password_hash' => 'test',
            'usr_role' => 'system_admin',
        ]);
        DB::table('USER')->insert([
            'usr_id' => 'faculty-user',
            'usr_name' => 'Jordan Faculty',
            'usr_email' => 'faculty@example.com',
            'usr_password_hash' => 'test',
            'usr_role' => 'faculty',
        ]);
        DB::table('academic_year')->insert([
            'ay_id' => $this->yearId,
            'ay_academic_year' => '2026-2027',
            'ay_year_label' => '2026-2027',
            'ay_is_active' => true,
        ]);
        DB::table('semester')->insert([
            'sem_id' => $this->semesterId,
            'sem_ay_id' => $this->yearId,
            'sem_name' => '1st Semester',
            'sem_is_active' => true,
        ]);
        DB::table('department')->insert([
            'dept_id' => $this->departmentId,
            'dept_name' => 'Computer Science',
            'dept_code' => 'CS',
        ]);
        DB::table('faculty')->insert([
            'fac_id' => $this->facultyId,
            'fac_usr_id' => 'faculty-user',
            'fac_dept_id' => $this->departmentId,
            'fac_first_name' => 'Jordan',
            'fac_last_name' => 'Faculty',
        ]);
        DB::table('course')->insert([
            'course_id' => $this->courseId,
            'course_code' => 'CS101',
            'course_name' => 'Introduction to Computing',
            'course_units' => 3,
        ]);
        DB::table('section')->insert([
            'sec_id' => $this->sectionId,
            'sec_dept_id' => $this->departmentId,
            'sec_ay_id' => $this->yearId,
            'sec_name' => 'CS-1A',
            'sec_year_level' => 1,
            'sec_no_of_student' => 40,
        ]);
        DB::table('section_academic_year')->insert([
            'say_id' => (string) Str::uuid(),
            'say_sec_id' => $this->sectionId,
            'say_ay_id' => $this->yearId,
            'say_sec_name' => 'CS-1A',
            'say_no_of_student' => 40,
        ]);
        DB::table('room')->insert([
            'room_id' => $this->roomId,
            'room_name' => 'Room 101',
        ]);
    }

    public function test_admin_schedule_page_matches_the_current_pbt_schedule_for_a_faculty_member(): void
    {
        DB::table('schedule')->insert([
            'sch_id' => (string) Str::uuid(),
            'sch_fac_id' => $this->facultyId,
            'sch_course_id' => $this->courseId,
            'sch_sec_id' => $this->sectionId,
            'sch_room_id' => $this->roomId,
            'sch_sem_id' => $this->semesterId,
            'sch_day' => 'Monday',
            'sch_shift' => 'day',
            'sch_start_time' => '09:00',
            'sch_end_time' => '10:00',
            'sch_is_active' => true,
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.schedules', [
                'faculty' => $this->facultyId,
                'semester' => $this->semesterId,
            ]))
            ->assertOk()
            ->assertSee('Program by Teacher')
            ->assertSee('Jordan Faculty')
            ->assertSee('CS101')
            ->assertSee('CS-1A')
            ->assertSee('Room 101')
            ->assertSee('Click an empty timetable slot to add a schedule')
            ->assertSee('openAdminAddModal')
            ->assertDontSee('+ Add Schedule')
            ->assertSee('admin-summary-modal')
            ->assertSee('openAdminSummary()')
            ->assertSee('No. of Preparations:')
            ->assertSee('No. of Units:')
            ->assertSee('data-department-id="'.$this->departmentId.'"', false)
            ->assertSee('data-student-count="40"', false)
            ->assertSee('Edit')
            ->assertSee('Delete')
            ->assertViewHas('summaryStats', function (array $stats): bool {
                $this->assertSame(1, $stats['preparations']);
                $this->assertSame(3.0, $stats['units']);
                $this->assertSame(1.0, $stats['hours_week']);
                $this->assertSame(30.0, $stats['load_limit']);

                return true;
            });
    }

    public function test_admin_schedule_create_uses_the_shared_assignment_service(): void
    {
        $scheduler = Mockery::mock(ScheduleAssignmentService::class);
        $scheduler->shouldReceive('assign')->once()->with(Mockery::on(fn (array $data) => $data['fac_id'] === $this->facultyId
            && $data['subj_id'] === $this->courseId
            && $data['sem_id'] === $this->semesterId
            && $data['sec_id'] === $this->sectionId
        ))->andReturn(['success' => true, 'message' => 'Schedule added.']);
        $this->app->instance(ScheduleAssignmentService::class, $scheduler);

        $this->actingAs($this->admin())
            ->postJson(route('admin.schedules.store'), $this->schedulePayload())
            ->assertOk()
            ->assertJson(['success' => true]);
    }

    public function test_admin_can_add_shared_ojt_schedule_to_current_year_year_four_sections(): void
    {
        DB::table('course')->where('course_id', $this->courseId)->update([
            'course_code' => 'OJT401',
            'course_name' => 'On-the-Job Training',
        ]);
        DB::table('section')->where('sec_id', $this->sectionId)->update(['sec_year_level' => 4]);
        DB::table('section_academic_year')->where('say_sec_id', $this->sectionId)->update(['say_year_level' => 4]);

        $scheduler = Mockery::mock(ScheduleAssignmentService::class);
        $scheduler->shouldReceive('assignMultipleSections')->once()->with(Mockery::on(fn (array $data) => $data['sec_ids'] === [$this->sectionId]
            && $data['days'] === ['Monday']
            && $data['ojt_is_evening'] === true
        ))->andReturn(['success' => true, 'message' => 'Shared OJT schedule added.']);
        $this->app->instance(ScheduleAssignmentService::class, $scheduler);

        $payload = $this->schedulePayload([
            'sec_id' => null,
            'sec_ids' => [$this->sectionId],
            'days' => ['Monday'],
            'ojt_is_evening' => true,
        ]);
        unset($payload['day']);

        $this->actingAs($this->admin())
            ->postJson(route('admin.schedules.store'), $payload)
            ->assertOk()
            ->assertJson(['success' => true]);
    }

    public function test_shared_ojt_sections_are_not_double_counted_in_the_admin_summary(): void
    {
        DB::table('course')->where('course_id', $this->courseId)->update([
            'course_code' => 'OJT401',
            'course_name' => 'On-the-Job Training',
        ]);
        $secondSectionId = (string) Str::uuid();
        DB::table('section')->insert([
            'sec_id' => $secondSectionId,
            'sec_dept_id' => $this->departmentId,
            'sec_ay_id' => $this->yearId,
            'sec_name' => 'CS-4B',
            'sec_year_level' => 4,
        ]);
        DB::table('section_academic_year')->insert([
            'say_id' => (string) Str::uuid(),
            'say_sec_id' => $secondSectionId,
            'say_ay_id' => $this->yearId,
            'say_sec_name' => 'CS-4B',
            'say_year_level' => 4,
        ]);
        foreach ([$this->sectionId, $secondSectionId] as $sectionId) {
            DB::table('schedule')->insert([
                'sch_id' => (string) Str::uuid(),
                'sch_fac_id' => $this->facultyId,
                'sch_course_id' => $this->courseId,
                'sch_sec_id' => $sectionId,
                'sch_room_id' => $this->roomId,
                'sch_sem_id' => $this->semesterId,
                'sch_day' => 'Monday',
                'sch_shift' => 'day',
                'sch_start_time' => '09:00',
                'sch_end_time' => '10:00',
                'sch_is_active' => true,
            ]);
        }

        $this->actingAs($this->admin())
            ->get(route('admin.schedules', [
                'faculty' => $this->facultyId,
                'semester' => $this->semesterId,
            ]))
            ->assertOk()
            ->assertViewHas('summary', fn ($summary) => $summary->count() === 1
                && (float) $summary->first()->hours === 1.0
                && $summary->first()->section_name === 'CS-1A, CS-4B');
    }

    public function test_admin_cannot_mutate_an_archived_semester(): void
    {
        $pastYearId = (string) Str::uuid();
        $pastSemesterId = (string) Str::uuid();
        DB::table('academic_year')->insert([
            'ay_id' => $pastYearId,
            'ay_academic_year' => '2025-2026',
            'ay_is_active' => false,
        ]);
        DB::table('semester')->insert([
            'sem_id' => $pastSemesterId,
            'sem_ay_id' => $pastYearId,
            'sem_name' => '1st Semester',
        ]);
        $scheduler = Mockery::mock(ScheduleAssignmentService::class);
        $scheduler->shouldNotReceive('assign');
        $scheduler->shouldNotReceive('update');
        $this->app->instance(ScheduleAssignmentService::class, $scheduler);

        $this->actingAs($this->admin())
            ->postJson(route('admin.schedules.store'), $this->schedulePayload(['sem_id' => $pastSemesterId]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sem_id');
    }

    public function test_admin_cannot_assign_a_section_from_another_faculty_department(): void
    {
        $otherDepartmentId = (string) Str::uuid();
        $otherSectionId = (string) Str::uuid();
        DB::table('department')->insert([
            'dept_id' => $otherDepartmentId,
            'dept_name' => 'Information Systems',
            'dept_code' => 'IS',
        ]);
        DB::table('section')->insert([
            'sec_id' => $otherSectionId,
            'sec_dept_id' => $otherDepartmentId,
            'sec_ay_id' => $this->yearId,
            'sec_name' => 'BSIS-1A',
            'sec_year_level' => 1,
        ]);
        DB::table('section_academic_year')->insert([
            'say_id' => (string) Str::uuid(),
            'say_sec_id' => $otherSectionId,
            'say_ay_id' => $this->yearId,
            'say_sec_name' => 'BSIS-1A',
            'say_year_level' => 1,
        ]);

        $scheduler = Mockery::mock(ScheduleAssignmentService::class);
        $scheduler->shouldNotReceive('assign');
        $this->app->instance(ScheduleAssignmentService::class, $scheduler);

        $this->actingAs($this->admin())
            ->postJson(route('admin.schedules.store'), $this->schedulePayload(['sec_id' => $otherSectionId]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sec_id');
    }

    private function admin(): User
    {
        return User::findOrFail($this->adminId);
    }

    private function schedulePayload(array $overrides = []): array
    {
        return array_merge([
            'fac_id' => $this->facultyId,
            'subj_id' => $this->courseId,
            'sem_id' => $this->semesterId,
            'sec_id' => $this->sectionId,
            'room_id' => $this->roomId,
            'day' => 'Monday',
            'shift' => 'day',
            'start_time' => '09:00',
            'end_time' => '10:00',
        ], $overrides);
    }
}
