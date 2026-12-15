<!-- ================= Project Timelines ================= -->
<div class="flex flex-col md:flex-row gap-8 pb-8 dark:border-darkblack-400 dark:text-white items-start md:items-center w-full">
    <div class="flex-1 w-full" id="cp-project-timelines-container">
        @include('customer-portal.projects.partials.tabs.timelines.timelines-list', [
            'projectTimelines' => $projectTimelines,
        ])
    </div>
</div>
