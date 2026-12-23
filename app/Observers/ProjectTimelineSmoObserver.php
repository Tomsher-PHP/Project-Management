<?php

namespace App\Observers;

use App\Models\ProjectTimeline;
use App\Services\ProjectSmoCalendarService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Throwable;

class ProjectTimelineSmoObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(ProjectTimeline $timeline): void
    {
        if (!$timeline->wasRecentlyCreated && !$timeline->wasChanged(['status', 'start_date', 'end_date'])) {
            return;
        }

        $activeStatus = ProjectSmoCalendarService::activeStatus();

        // Only an active timeline should generate new slots; re-read DB state in service.
        if ((string) ($timeline->getAttributes()['status'] ?? null) !== (string) $activeStatus) {
            return;
        }

        try {
            app(ProjectSmoCalendarService::class)->syncActiveTimelineForProject((int) $timeline->project_id);
        } catch (Throwable $exception) {
            // The activation was already committed, so do not return a misleading
            // activation failure. The manager can retry via Content Calendar > Sync.
            report($exception);
        }
    }
}
