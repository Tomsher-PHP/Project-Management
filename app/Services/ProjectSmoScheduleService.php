<?php

namespace App\Services;

use App\Models\ProjectSmoContentConfiguration;
use Carbon\CarbonImmutable;

class ProjectSmoScheduleService
{
    /** Calculate a full month's dates. No database writes. Caller must enforce project start/end and active state. */
    public function datesForMonth(ProjectSmoContentConfiguration $configuration, int $year, int $month): array
    {
        $first = CarbonImmutable::createSafe($year, $month, 1, 0, 0, 0, 'Asia/Dubai');
        $rules = $configuration->schedule_rules;
        $dates = [];
        for ($day = 1; $day <= $first->daysInMonth; $day++) {
            $date = $first->addDays($day - 1);
            $selected = $configuration->schedule_type === 'fixed_dates'
                ? (in_array($day, $rules['days'] ?? [], true) || (!empty($rules['last_day']) && $day === $first->daysInMonth))
                : (in_array($date->dayOfWeekIso, $rules['weekdays'] ?? [], true) && in_array(intdiv($day - 1, 7) + 1, $rules['occurrences'] ?? [], true));
            if ($selected) $dates[] = $date->toDateString();
        }
        return $dates;
    }
}
