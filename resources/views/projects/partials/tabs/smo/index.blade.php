<div data-project-smo class="space-y-5">
    {{-- <div data-smo-notice role="status" class="hidden rounded-lg bg-green-50 p-3 text-sm text-green-700"></div> --}}
    <div class="flex flex-wrap gap-2 border-b border-bgray-200 pb-2 dark:border-darkblack-400">
        <button type="button" data-smo-subtab="settings" aria-selected="true" class="rounded-lg px-4 py-2 text-sm font-semibold bg-success-300 text-white">Settings</button>
        <button type="button" data-smo-subtab="configurations" aria-selected="false" class="rounded-lg px-4 py-2 text-sm font-semibold text-bgray-600 dark:text-bgray-300">Content Configuration</button>
        <button type="button" data-smo-subtab="calendar" aria-selected="false" class="rounded-lg px-4 py-2 text-sm font-semibold text-bgray-600 dark:text-bgray-300">Content Calendar</button>
        <button type="button" data-smo-subtab="posts" aria-selected="false" class="rounded-lg px-4 py-2 text-sm font-semibold text-bgray-600 dark:text-bgray-300">Posts</button>
        <button type="button" data-smo-subtab="history" aria-selected="false" class="rounded-lg px-4 py-2 text-sm font-semibold text-bgray-600 dark:text-bgray-300">History</button>
    </div>
    <div data-smo-subpanel="settings">
        @include('projects.partials.tabs.smo.settings')
    </div>
    <div data-smo-subpanel="configurations" class="hidden">
        @include('projects.partials.tabs.smo.content-configurations')
    </div>
    <div data-smo-subpanel="calendar" data-smo-calendar-host
        data-calendar-url="{{ route('projects.smo.calendar.index', $project) }}"
        data-calendar-sync-url="{{ route('projects.smo.calendar.sync', $project) }}"
        data-csrf="{{ csrf_token() }}"
        class="hidden space-y-3">
        {{-- <p data-calendar-notice role="status" class="hidden rounded-lg p-3 text-sm"></p> --}}
        <div data-calendar-content aria-live="polite"></div>
    </div>
    <div data-smo-subpanel="posts" data-smo-posts-host
        data-posts-url="{{ route('projects.smo.posts.index', $project) }}"
        data-csrf="{{ csrf_token() }}"
        class="hidden space-y-3">
        {{-- <p data-calendar-notice role="status" class="hidden rounded-lg p-3 text-sm"></p> --}}
        <div data-calendar-content aria-live="polite"></div>
    </div>
    <div data-smo-subpanel="history" data-smo-history-host data-history-url="{{ route('projects.smo.history.index',$project) }}" class="hidden space-y-3" aria-live="polite"></div>
</div>
