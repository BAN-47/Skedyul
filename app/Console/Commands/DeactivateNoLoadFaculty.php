<?php

namespace App\Console\Commands;

use App\Models\Faculty;
use Illuminate\Console\Command;

class DeactivateNoLoadFaculty extends Command
{
    protected $signature = 'app:deactivate-no-load';

    protected $description = 'Deactivate faculty accounts with no plotted schedule for 6 months (+2 months leeway)';

    public function handle(): int
    {
        // Client rule: 6 months of no load + 2 months leeway = 8 months total.
        $cutoff = now()->subMonths(8);

        $facultyToDeactivate = Faculty::query()
            // Only active faculty accounts (status lives on the user row).
            ->whereHas('user', fn ($query) => $query->where('usr_is_active', true))
            // No plotted schedule within the cutoff window.
            ->whereDoesntHave('schedules', function ($query) use ($cutoff) {
                $query->where('sch_created_at', '>=', $cutoff);
            })
            // Never touch faculty who were created inside the window.
            ->where('fac_created_at', '<', $cutoff)
            ->with('user')
            ->get();

        $count = 0;

        foreach ($facultyToDeactivate as $faculty) {
            if (! $faculty->user) {
                continue;
            }

            $faculty->user->update(['usr_is_active' => false]);
            $count++;
        }

        $this->info("Deactivated {$count} faculty account(s) with no load for 8 months.");

        return self::SUCCESS;
    }
}
