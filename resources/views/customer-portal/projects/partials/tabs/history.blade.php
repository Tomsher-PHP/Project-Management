<div class="space-y-6">
    <div class="grid gap-6 xl:grid-cols-2">
        @include('customer-portal.projects.partials.tabs.history.status-timeline', [
            'project' => $project,
            'statusHistory' => $status_history,
        ])

        @include('customer-portal.projects.partials.tabs.history.stage-timeline', [
            'project' => $project,
            'stageHistory' => $stage_history,
        ])
    </div>
</div>
