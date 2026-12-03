<?php

namespace Tests\Feature;

use App\Http\Middleware\AuditActivityMiddleware;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class CourseManagementTest extends TestCase
{
    private string $collegeId;

    private string $otherCollegeId;

    private string $firstProgramId;

    private string $secondProgramId;

    private string $otherProgramId;

    private string $deanUserId;

    private string $chairUserId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(AuditActivityMiddleware::class);

        Schema::create('USER', function (Blueprint $table) {
            $table->string('usr_id')->primary();
            $table->string('usr_name');
            $table->string('usr_email');
            $table->string('usr_password_hash');
            $table->string('usr_role');
            $table->boolean('usr_is_active')->default(true);
        });
        Schema::create('college', function (Blueprint $table) {
            $table->uuid('college_id')->primary();
            $table->string('college_name');
            $table->string('college_code');
        });
        Schema::create('department', function (Blueprint $table) {
            $table->uuid('dept_id')->primary();
            $table->uuid('dept_college_id');
            $table->string('dept_name');
            $table->string('dept_code');
        });
        Schema::create('dean', function (Blueprint $table) {
            $table->string('dean_id')->primary();
            $table->string('dean_usr_id');
            $table->uuid('dean_college_id');
        });
        Schema::create('department_chair', function (Blueprint $table) {
            $table->uuid('dc_id')->primary();
            $table->string('dc_usr_id');
            $table->uuid('dc_dept_id');
            $table->uuid('dc_college_id');
        });
        Schema::create('course', function (Blueprint $table) {
            $table->uuid('course_id')->primary();
            $table->uuid('course_college_id');
            $table->uuid('course_dept_id');
            $table->string('course_code')->unique();
            $table->string('course_name');
            $table->decimal('course_units', 5, 2)->nullable();
            $table->decimal('course_lecture_hours', 5, 2)->default(0);
            $table->decimal('course_lab_hours', 5, 2)->default(0);
            $table->unsignedTinyInteger('course_year_level')->nullable();
            $table->unsignedTinyInteger('course_semester')->nullable();
            $table->boolean('course_is_active')->default(true);
            $table->timestamp('course_created_at')->nullable();
            $table->timestamp('course_updated_at')->nullable();
        });
        Schema::create('course_references', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('course_id');
            $table->uuid('dept_id');
            $table->unsignedSmallInteger('semester');
            $table->unsignedSmallInteger('year_level');
            $table->timestamps();
        });
        Schema::create('study_load', function (Blueprint $table) {
            $table->uuid('sl_id')->primary();
            $table->uuid('sl_course_id');
        });
        Schema::create('schedule', function (Blueprint $table) {
            $table->uuid('sch_id')->primary();
            $table->uuid('sch_course_id');
        });
        Schema::create('section', function (Blueprint $table) {
            $table->uuid('sec_id')->primary();
            $table->uuid('sec_dept_id')->nullable();
            $table->unsignedTinyInteger('sec_year_level')->nullable();
            $table->string('sec_name')->nullable();
        });
        Schema::create('academic_year', function (Blueprint $table) {
            $table->uuid('ay_id')->primary();
            $table->string('ay_academic_year');
        });
        Schema::create('semester', function (Blueprint $table) {
            $table->uuid('sem_id')->primary();
            $table->uuid('sem_ay_id')->nullable();
            $table->string('sem_name')->nullable();
            $table->timestamp('sem_start_date')->nullable();
        });
        Schema::create('faculty', function (Blueprint $table) {
            $table->uuid('fac_id')->primary();
            $table->uuid('fac_college_id')->nullable();
            $table->uuid('fac_dept_id')->nullable();
            $table->string('fac_first_name')->nullable();
            $table->string('fac_last_name')->nullable();
        });

        $this->collegeId = (string) Str::uuid();
        $this->otherCollegeId = (string) Str::uuid();
        $this->firstProgramId = (string) Str::uuid();
        $this->secondProgramId = (string) Str::uuid();
        $this->otherProgramId = (string) Str::uuid();
        $this->deanUserId = (string) Str::uuid();
        $this->chairUserId = (string) Str::uuid();

        DB::table('college')->insert([
            ['college_id' => $this->collegeId, 'college_name' => 'College One', 'college_code' => 'C1'],
            ['college_id' => $this->otherCollegeId, 'college_name' => 'College Two', 'college_code' => 'C2'],
        ]);
        DB::table('department')->insert([
            ['dept_id' => $this->firstProgramId, 'dept_college_id' => $this->collegeId, 'dept_name' => 'Program One', 'dept_code' => 'P1'],
            ['dept_id' => $this->secondProgramId, 'dept_college_id' => $this->collegeId, 'dept_name' => 'Program Two', 'dept_code' => 'P2'],
            ['dept_id' => $this->otherProgramId, 'dept_college_id' => $this->otherCollegeId, 'dept_name' => 'Other Program', 'dept_code' => 'OP'],
        ]);
        DB::table('dean')->insert([
            'dean_id' => (string) Str::uuid(),
            'dean_usr_id' => $this->deanUserId,
            'dean_college_id' => $this->collegeId,
        ]);
        DB::table('department_chair')->insert([
            'dc_id' => (string) Str::uuid(),
            'dc_usr_id' => $this->chairUserId,
            'dc_dept_id' => $this->firstProgramId,
            'dc_college_id' => $this->collegeId,
        ]);

        User::create([
            'usr_id' => $this->deanUserId,
            'usr_name' => 'Test Dean',
            'usr_email' => 'dean@example.com',
            'usr_password_hash' => Hash::make('password'),
            'usr_role' => 'dean',
            'usr_is_active' => true,
        ]);
        User::create([
            'usr_id' => $this->chairUserId,
            'usr_name' => 'Test Chair',
            'usr_email' => 'chair@example.com',
            'usr_password_hash' => Hash::make('password'),
            'usr_role' => 'department_chair',
            'usr_is_active' => true,
        ]);
    }

    public function test_dean_can_edit_a_course_and_move_it_within_their_college(): void
    {
        $courseId = $this->createCourse();

        $this->actingAs(User::findOrFail($this->deanUserId))
            ->put(route('dean.courses.update', $courseId), $this->validCourseUpdate([
                'program_id' => $this->secondProgramId,
                'course_name' => 'Updated title',
                'lab_units' => 1,
                'filter_program_id' => $this->firstProgramId,
                'filter_year_level' => 1,
                'filter_semester' => 1,
            ]))
            ->assertRedirect(route('dean.courses', [
                'program_id' => $this->firstProgramId,
                'year_level' => 1,
                'semester' => 1,
            ]))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('course', [
            'course_id' => $courseId,
            'course_college_id' => $this->collegeId,
            'course_dept_id' => $this->secondProgramId,
            'course_name' => 'Updated title',
            'course_lab_hours' => 3,
        ]);
    }

    public function test_dean_course_page_renders_edit_and_delete_actions(): void
    {
        $this->createCourse();

        $this->actingAs(User::findOrFail($this->deanUserId))
            ->get(route('dean.courses', [
                'program_id' => $this->firstProgramId,
                'year_level' => 1,
                'semester' => 1,
            ]))
            ->assertOk()
            ->assertSee('Course management')
            ->assertSee('✏️')
            ->assertSee('🗑️')
            ->assertSee('Program One');
    }

    public function test_dean_course_page_shows_totals_for_the_filtered_courses(): void
    {
        $this->createCourse();
        $secondCourseId = $this->createCourse();
        DB::table('course')->where('course_id', $secondCourseId)->update([
            'course_units' => 10,
            'course_lecture_hours' => 5,
            'course_lab_hours' => 15,
        ]);

        $this->actingAs(User::findOrFail($this->deanUserId))
            ->get(route('dean.courses', [
                'program_id' => $this->firstProgramId,
                'year_level' => 1,
                'semester' => 1,
            ]))
            ->assertOk()
            ->assertSeeInOrder(['Total</td>', '>13</td>', '>8</td>', '>5</td>', '>13</td>']);
    }

    public function test_dean_course_page_shows_referenced_courses_when_there_are_no_owned_courses(): void
    {
        $courseId = $this->createCourse($this->collegeId, $this->secondProgramId);
        DB::table('course')->where('course_id', $courseId)->update([
            'course_code' => 'FETCHED-101',
            'course_name' => 'Fetched course',
        ]);
        DB::table('course_references')->insert([
            'id' => (string) Str::uuid(),
            'course_id' => $courseId,
            'dept_id' => $this->firstProgramId,
            'year_level' => 1,
            'semester' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(User::findOrFail($this->deanUserId))
            ->get(route('dean.courses', [
                'program_id' => $this->firstProgramId,
                'year_level' => 1,
                'semester' => 2,
            ]))
            ->assertOk()
            ->assertSee('FETCHED-101')
            ->assertSee('Fetched course')
            ->assertSee('Referenced Courses')
            ->assertDontSee('No active courses match the selected program and term.');
    }

    public function test_chair_course_page_renders_edit_and_delete_actions(): void
    {
        $this->createCourse();

        $this->actingAs(User::findOrFail($this->chairUserId))
            ->get(route('chair.subjects'))
            ->assertOk()
            ->assertSee('chair-course-edit-modal')
            ->assertSee('openChairCourseEdit(this)')
            ->assertSee('✏️')
            ->assertSee('🗑️')
            ->assertSee('Permanently delete this course');
    }

    public function test_dean_cannot_move_a_course_with_study_loads(): void
    {
        $courseId = $this->createCourse();
        DB::table('study_load')->insert(['sl_id' => (string) Str::uuid(), 'sl_course_id' => $courseId]);

        $this->actingAs(User::findOrFail($this->deanUserId))
            ->from(route('dean.courses'))
            ->put(route('dean.courses.update', $courseId), $this->validCourseUpdate([
                'program_id' => $this->secondProgramId,
            ]))
            ->assertRedirect(route('dean.courses'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('course', [
            'course_id' => $courseId,
            'course_dept_id' => $this->firstProgramId,
        ]);
    }

    public function test_chair_cannot_move_a_course_with_a_schedule(): void
    {
        $courseId = $this->createCourse();
        DB::table('schedule')->insert(['sch_id' => (string) Str::uuid(), 'sch_course_id' => $courseId]);

        $this->actingAs(User::findOrFail($this->chairUserId))
            ->from(route('chair.subjects'))
            ->put(route('chair.subject.update', $courseId), $this->validCourseUpdate([
                'program_id' => $this->secondProgramId,
            ]))
            ->assertRedirect(route('chair.subjects'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('course', [
            'course_id' => $courseId,
            'course_dept_id' => $this->firstProgramId,
        ]);
    }

    public function test_dean_cannot_edit_a_course_from_another_college(): void
    {
        $courseId = $this->createCourse($this->otherCollegeId, $this->otherProgramId);

        $this->actingAs(User::findOrFail($this->deanUserId))
            ->put(route('dean.courses.update', $courseId), $this->validCourseUpdate())
            ->assertNotFound();
    }

    public function test_chair_can_edit_a_course_but_cannot_transfer_it_outside_their_college(): void
    {
        $courseId = $this->createCourse();

        $this->actingAs(User::findOrFail($this->chairUserId))
            ->put(route('chair.subject.update', $courseId), $this->validCourseUpdate([
                'program_id' => $this->secondProgramId,
            ]))
            ->assertRedirect(route('chair.subjects'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('course', [
            'course_id' => $courseId,
            'course_dept_id' => $this->secondProgramId,
        ]);

        $otherCourseId = $this->createCourse();
        $this->from(route('chair.subjects'))
            ->put(route('chair.subject.update', $otherCourseId), $this->validCourseUpdate([
                'program_id' => $this->otherProgramId,
            ]))
            ->assertRedirect(route('chair.subjects'))
            ->assertSessionHasErrors('program_id');

        $this->assertDatabaseHas('course', [
            'course_id' => $otherCourseId,
            'course_college_id' => $this->collegeId,
            'course_dept_id' => $this->firstProgramId,
        ]);
    }

    public function test_chair_cannot_edit_a_course_outside_their_program_scope(): void
    {
        $courseId = $this->createCourse($this->otherCollegeId, $this->otherProgramId);

        $this->actingAs(User::findOrFail($this->chairUserId))
            ->put(route('chair.subject.update', $courseId), $this->validCourseUpdate())
            ->assertNotFound();
    }

    public function test_course_deletion_is_blocked_when_a_study_load_exists(): void
    {
        $courseId = $this->createCourse();
        DB::table('study_load')->insert(['sl_id' => (string) Str::uuid(), 'sl_course_id' => $courseId]);

        $this->actingAs(User::findOrFail($this->chairUserId))
            ->from(route('chair.subjects'))
            ->delete(route('chair.subject.destroy', $courseId))
            ->assertRedirect(route('chair.subjects'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('course', ['course_id' => $courseId]);
    }

    public function test_chair_can_delete_a_course_that_has_no_references(): void
    {
        $courseId = $this->createCourse();

        $this->actingAs(User::findOrFail($this->chairUserId))
            ->delete(route('chair.subject.destroy', $courseId))
            ->assertRedirect(route('chair.subjects'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('course', ['course_id' => $courseId]);
    }

    private function createCourse(?string $collegeId = null, ?string $programId = null): string
    {
        $courseId = (string) Str::uuid();

        DB::table('course')->insert([
            'course_id' => $courseId,
            'course_college_id' => $collegeId ?? $this->collegeId,
            'course_dept_id' => $programId ?? $this->firstProgramId,
            'course_code' => 'C' . Str::upper(Str::random(8)),
            'course_name' => 'Original title',
            'course_units' => 3,
            'course_lecture_hours' => 3,
            'course_lab_hours' => 0,
            'course_year_level' => 1,
            'course_semester' => 1,
            'course_is_active' => true,
            'course_created_at' => now(),
            'course_updated_at' => now(),
        ]);

        return $courseId;
    }

    private function validCourseUpdate(array $overrides = []): array
    {
        return array_merge([
            'program_id' => $this->firstProgramId,
            'course_code' => 'C' . Str::upper(Str::random(8)),
            'course_name' => 'Course title',
            'course_units' => 3,
            'lecture_units' => 3,
            'lab_units' => 0,
            'year_level' => 1,
            'semester' => 1,
        ], $overrides);
    }
}
