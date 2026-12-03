<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('section')) {
            return;
        }

        Schema::create('section_academic_year', function (Blueprint $table) {
            $table->uuid('say_id')->primary();
            $table->uuid('say_sec_id')->index();
            $table->uuid('say_ay_id')->index();
            $table->uuid('say_dept_id');
            $table->string('say_sec_name', 50);
            $table->unsignedTinyInteger('say_year_level');
            $table->unsignedInteger('say_no_of_student')->default(0);
            $table->unsignedInteger('say_max_capacity')->default(40);
            $table->string('say_status', 20)->default('active');
            $table->boolean('say_is_evening')->default(false);
            $table->timestamps();
            $table->unique(['say_sec_id', 'say_ay_id']);
        });
        Schema::create('section_merge_ledger', function (Blueprint $table) {
            $table->uuid('smr_id')->primary();
            $table->string('smr_kind', 40);
            $table->uuid('smr_source_id')->nullable();
            $table->uuid('smr_canonical_id')->nullable();
            $table->longText('smr_payload_text');
            $table->timestamps();
            $table->index(['smr_kind', 'smr_source_id']);
        });

        if (Schema::hasTable('schedule_archives') && ! Schema::hasColumn('schedule_archives', 'sar_sec_name')) {
            Schema::table('schedule_archives', function (Blueprint $table) {
                $table->string('sar_sec_name', 50)->nullable();
            });
        }
        if (Schema::hasTable('schedule_archives') && ! Schema::hasColumn('schedule_archives', 'sar_sec_no_of_student')) {
            Schema::table('schedule_archives', function (Blueprint $table) {
                $table->unsignedInteger('sar_sec_no_of_student')->nullable();
            });
        }

        if (Schema::hasTable('schedule_archives') && Schema::hasColumn('schedule_archives', 'sar_sec_name')) {
            foreach (DB::table('schedule_archives')->whereNull('sar_sec_name')->whereNotNull('sar_sec_id')->get() as $archive) {
                $name = DB::table('section')->where('sec_id', $archive->sar_sec_id)->value('sec_name');
                if ($name !== null) {
                    DB::table('schedule_archives')->where('sar_id', $archive->sar_id)
                        ->update(['sar_sec_name' => $name]);
                }
            }
        }

        $rows = DB::table('section')->orderBy('sec_created_at')->orderBy('sec_id')->get();
        $groups = $rows->groupBy(fn ($row) => (string) $row->sec_dept_id . '|' . trim((string) $row->sec_name));
        $activeYearId = Schema::hasTable('academic_year')
            ? DB::table('academic_year')->where('ay_is_active', true)->value('ay_id')
            : null;
        $activeSemesterId = Schema::hasTable('semester')
            ? DB::table('semester')->where('sem_is_active', true)->value('sem_id')
            : null;

        foreach ($groups as $group) {
            $canonical = $group->first();
            $canonicalId = (string) $canonical->sec_id;

            foreach ($group->sortBy('sec_updated_at') as $legacy) {
                $yearId = (string) ($legacy->sec_ay_id ?? '');
                if ($yearId === '') {
                    continue;
                }

                $detail = [
                    'say_id' => (string) \Illuminate\Support\Str::uuid(),
                    'say_sec_id' => $canonicalId,
                    'say_ay_id' => $yearId,
                    'say_dept_id' => (string) $legacy->sec_dept_id,
                    'say_sec_name' => (string) $legacy->sec_name,
                    'say_year_level' => (int) $legacy->sec_year_level,
                    'say_no_of_student' => (int) $legacy->sec_no_of_student,
                    'say_max_capacity' => (int) $legacy->sec_max_capacity,
                    'say_status' => (string) $legacy->sec_status,
                    'say_is_evening' => (bool) $legacy->sec_is_evening,
                    'created_at' => $legacy->sec_created_at ?? now(),
                    'updated_at' => $legacy->sec_updated_at ?? now(),
                ];
                DB::table('section_academic_year')->updateOrInsert(
                    ['say_sec_id' => $canonicalId, 'say_ay_id' => $yearId],
                    $detail
                );

                if ((string) $legacy->sec_id !== $canonicalId) {
                    $this->preserveMergeRecord('section', (string) $legacy->sec_id, $canonicalId, (array) $legacy);
                    $this->replaceReference('schedule', 'sch_sec_id', (string) $legacy->sec_id, $canonicalId);
                    $this->replaceReference('study_load', 'sl_sec_id', (string) $legacy->sec_id, $canonicalId);
                    $this->replaceReference('schedule_archives', 'sar_sec_id', (string) $legacy->sec_id, $canonicalId);
                    $this->replaceReference('historical_schedule', 'hist_sec_id', (string) $legacy->sec_id, $canonicalId);
                    $this->replaceReference('workload_overrides', 'wlo_section_id', (string) $legacy->sec_id, $canonicalId);
                    $this->replaceReference('section_course', 'ssub_sec_id', (string) $legacy->sec_id, $canonicalId);
                    $this->replaceReference('schedule_submission', 'schsub_sec_id', (string) $legacy->sec_id, $canonicalId);
                    DB::table('section')->where('sec_id', $legacy->sec_id)->delete();
                }
            }

            if ($activeYearId && ! DB::table('section_academic_year')->where('say_sec_id', $canonicalId)->where('say_ay_id', $activeYearId)->exists()) {
                $latest = DB::table('section_academic_year')->where('say_sec_id', $canonicalId)->orderByDesc('updated_at')->first();
                if ($latest) {
                    DB::table('section_academic_year')->insert([
                        'say_id' => (string) \Illuminate\Support\Str::uuid(),
                        'say_sec_id' => $canonicalId,
                        'say_ay_id' => $activeYearId,
                        'say_dept_id' => $latest->say_dept_id,
                        'say_sec_name' => $latest->say_sec_name,
                        'say_year_level' => $latest->say_year_level,
                        'say_no_of_student' => $latest->say_no_of_student,
                        'say_max_capacity' => $latest->say_max_capacity,
                        'say_status' => $latest->say_status,
                        'say_is_evening' => $latest->say_is_evening,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $latestDetail = DB::table('section_academic_year')
                ->where('say_sec_id', $canonicalId)
                ->when($activeYearId, fn ($query) => $query->where('say_ay_id', $activeYearId))
                ->orderByDesc('updated_at')
                ->first()
                ?? DB::table('section_academic_year')->where('say_sec_id', $canonicalId)->orderByDesc('updated_at')->first();

            if ($latestDetail) {
                DB::table('section')->where('sec_id', $canonicalId)->update([
                    'sec_dept_id' => $latestDetail->say_dept_id,
                    'sec_ay_id' => $activeYearId ?? $latestDetail->say_ay_id,
                    'sec_sem_id' => $activeSemesterId ?? $canonical->sec_sem_id,
                    'sec_year_level' => $latestDetail->say_year_level,
                    'sec_no_of_student' => $latestDetail->say_no_of_student,
                    'sec_max_capacity' => $latestDetail->say_max_capacity,
                    'sec_status' => $latestDetail->say_status,
                    'sec_is_evening' => $latestDetail->say_is_evening,
                    'sec_name' => $latestDetail->say_sec_name,
                ]);
            }
        }

        Schema::table('section', function (Blueprint $table) {
            $table->unique(['sec_dept_id', 'sec_name'], 'section_dept_name_identity_unique');
        });

        if (Schema::hasTable('schedule_archives') && Schema::hasColumn('schedule_archives', 'sar_sec_no_of_student')) {
            foreach (DB::table('schedule_archives')->whereNotNull('sar_sec_id')->get() as $archive) {
                $details = DB::table('section_academic_year')
                    ->where('say_sec_id', $archive->sar_sec_id)
                    ->where('say_ay_id', $archive->sar_ay_id)
                    ->first();
                if ($details) {
                    DB::table('schedule_archives')->where('sar_id', $archive->sar_id)->update([
                        'sar_sec_name' => $archive->sar_sec_name ?: $details->say_sec_name,
                        'sar_sec_no_of_student' => $details->say_no_of_student,
                    ]);
                }
            }
        }

        $this->archiveCompletedTimetables();

    }

    private function archiveCompletedTimetables(): void
    {
        if (! Schema::hasTable('schedule_archives') || ! Schema::hasTable('schedule') || ! Schema::hasTable('semester')) {
            return;
        }

        $completedSemesters = DB::table('semester as sem')
            ->join('academic_year as ay', 'ay.ay_id', '=', 'sem.sem_ay_id')
            ->where('sem.sem_is_active', false)
            ->where(function ($query) {
                $query->where('ay.ay_is_active', false)
                    ->orWhereDate('sem.sem_end_date', '<', now()->toDateString());
            })
            ->get(['sem.sem_id', 'sem.sem_ay_id']);

        foreach ($completedSemesters as $semester) {
            $scheduleQuery = DB::table('schedule as sch')
                ->where('sch.sch_sem_id', $semester->sem_id)
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')->from('schedule_archives as archive')
                        ->whereColumn('archive.sar_sch_id', 'sch.sch_id');
                });
            if (Schema::hasTable('section')) {
                $scheduleQuery->leftJoin('section as sec', 'sec.sec_id', '=', 'sch.sch_sec_id')
                    ->addSelect('sec.sec_name', 'sec.sec_no_of_student');
                if (Schema::hasTable('section_academic_year')) {
                    $scheduleQuery->leftJoin('section_academic_year as say', function ($join) use ($semester) {
                        $join->on('say.say_sec_id', '=', 'sch.sch_sec_id')
                            ->where('say.say_ay_id', '=', $semester->sem_ay_id);
                    })->addSelect('say.say_sec_name', 'say.say_no_of_student');
                }
            }
            $schedules = $scheduleQuery->addSelect([
                    'sch.sch_id', 'sch.sch_sem_id', 'sch.sch_fac_id', 'sch.sch_course_id',
                    'sch.sch_sec_id', 'sch.sch_room_id', 'sch.sch_day', 'sch.sch_start_time',
                    'sch.sch_end_time', 'sch.sch_shift', 'sch.sch_status', 'sch.sch_is_active',
                    'sch.sch_created_by',
                ])->get();

            foreach ($schedules as $schedule) {
                $now = now();
                $row = [
                    'sar_id' => (string) \Illuminate\Support\Str::uuid(),
                    'sar_sch_id' => $schedule->sch_id,
                    'sar_sem_id' => $schedule->sch_sem_id,
                    'sar_ay_id' => $semester->sem_ay_id,
                    'sar_fac_id' => $schedule->sch_fac_id,
                    'sar_course_id' => $schedule->sch_course_id,
                    'sar_sec_id' => $schedule->sch_sec_id,
                    'sar_room_id' => $schedule->sch_room_id,
                    'sar_day' => $schedule->sch_day,
                    'sar_start_time' => $schedule->sch_start_time,
                    'sar_end_time' => $schedule->sch_end_time,
                    'sar_shift' => $schedule->sch_shift,
                    'sar_status' => $schedule->sch_status,
                    'sar_is_active' => $schedule->sch_is_active,
                    'sar_description' => null,
                    'sar_created_by' => $schedule->sch_created_by,
                    'sar_updated_by' => null,
                    'sar_archived_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if (Schema::hasColumn('schedule_archives', 'sar_sec_name')) {
                    $row['sar_sec_name'] = $schedule->say_sec_name ?? $schedule->sec_name;
                }
                if (Schema::hasColumn('schedule_archives', 'sar_sec_no_of_student')) {
                    $row['sar_sec_no_of_student'] = $schedule->say_no_of_student ?? $schedule->sec_no_of_student;
                }
                DB::table('schedule_archives')->insert($row);
            }
        }
    }

    private function replaceReference(string $table, string $column, string $from, string $to): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        // Multiple legacy section rows can have the same load key in a term.
        // Keep the assignment row and point its schedules at the surviving load.
        if ($table === 'study_load' && Schema::hasColumn($table, 'sl_sem_id')) {
            $oldLoads = DB::table($table)->where($column, $from)->get();
            foreach ($oldLoads as $oldLoad) {
                $keptLoad = DB::table($table)
                    ->where($column, $to)
                    ->where('sl_fac_id', $oldLoad->sl_fac_id)
                    ->where('sl_course_id', $oldLoad->sl_course_id)
                    ->where('sl_sem_id', $oldLoad->sl_sem_id)
                    ->first();
                if (! $keptLoad) {
                    continue;
                }
                $this->preserveMergeRecord('study_load', (string) $oldLoad->sl_id, $to, (array) $oldLoad);
                if (Schema::hasTable('schedule') && Schema::hasColumn('schedule', 'sch_load_id')) {
                    DB::table('schedule')->where('sch_load_id', $oldLoad->sl_id)
                        ->update(['sch_load_id' => $keptLoad->sl_id]);
                }
                DB::table($table)->where('sl_id', $oldLoad->sl_id)->delete();
            }
        }

        if ($table === 'section_course' && Schema::hasColumn($table, 'ssub_subj_id')) {
            $duplicates = DB::table($table . ' as old')
                ->join($table . ' as kept', function ($join) {
                    $join->on('kept.ssub_subj_id', '=', 'old.ssub_subj_id');
                })
                ->where('old.' . $column, $from)
                ->where('kept.' . $column, $to)
                ->pluck('old.ssub_id');
            if ($duplicates->isNotEmpty()) {
                foreach (DB::table($table)->whereIn('ssub_id', $duplicates)->get() as $duplicate) {
                    $this->preserveMergeRecord('section_course', (string) $duplicate->ssub_id, $to, (array) $duplicate);
                }
                DB::table($table)->whereIn('ssub_id', $duplicates)->delete();
            }
        }

        // A repeated PBS submission is the same section/semester after the
        // merge. Retain the more recently submitted row to satisfy its unique
        // section/semester constraint.
        if ($table === 'schedule_submission' && Schema::hasColumn($table, 'schsub_sem_id')) {
            $duplicates = DB::table($table . ' as old')
                ->join($table . ' as kept', function ($join) use ($column) {
                    $join->on('kept.schsub_sem_id', '=', 'old.schsub_sem_id')
                        ->on('kept.schsub_dept_id', '=', 'old.schsub_dept_id')
                        ->where('kept.schsub_type', '=', 'pbs')
                        ->where('old.schsub_type', '=', 'pbs')
                        ->whereColumn('kept.' . $column, '<>', 'old.' . $column);
                })
                ->where('old.' . $column, $from)
                ->where('kept.' . $column, $to)
                ->pluck('old.schsub_id');
            if ($duplicates->isNotEmpty()) {
                foreach (DB::table($table)->whereIn('schsub_id', $duplicates)->get() as $duplicate) {
                    $this->preserveMergeRecord('schedule_submission', (string) $duplicate->schsub_id, $to, (array) $duplicate);
                }
                DB::table($table)->whereIn('schsub_id', $duplicates)->delete();
            }
        }

        DB::table($table)->where($column, $from)->update([$column => $to]);
    }

    private function preserveMergeRecord(string $kind, string $sourceId, string $canonicalId, array $record): void
    {
        DB::table('section_merge_ledger')->insert([
            'smr_id' => (string) \Illuminate\Support\Str::uuid(),
            'smr_kind' => $kind,
            'smr_source_id' => $sourceId,
            'smr_canonical_id' => $canonicalId,
            'smr_payload_text' => json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        throw new \RuntimeException('Section identity consolidation cannot be reversed without splitting archived records.');
    }
};
