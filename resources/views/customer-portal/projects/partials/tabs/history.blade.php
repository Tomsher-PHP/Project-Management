<div class="space-y-6">
    @include('customer-portal.projects.partials.tabs.history.status-timeline', [
        'project' => $project,
        'statusHistory' => $status_history,
    ])
</div>
