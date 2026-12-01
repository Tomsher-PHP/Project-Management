<x-filters.select name="customer_id" label="Customer" :options="$filterOptions['customers']" />

<div class="flex flex-col gap-2">
    <label class="text-sm font-medium text-bgray-700 dark:text-bgray-50">Project</label>
    <select name="project_id" class="tom-select-lazy w-full" data-route="{{ route('projects.search') }}" data-sort="0" data-placeholder="All Projects" data-allow-empty-option="true">
        <option value="">All Projects</option>
        @if (! empty($filterOptions['selected_project']))
            <option value="{{ $filterOptions['selected_project']['id'] }}" selected>
                {{ $filterOptions['selected_project']['name'] }} ({{ $filterOptions['selected_project']['project_code'] }})
            </option>
        @endif
    </select>
</div>

<x-filters.select name="category_id" label="Category" :options="$filterOptions['categories']" />

<x-filters.select name="status_id" label="Status" :options="$filterOptions['statuses']" />

<x-filters.select name="priority" label="Priority" class="tom-select-no-search w-full" :options="$filterOptions['priorities']" />

<x-filters.select name="assigned_to" label="Assigned To" :options="$filterOptions['assignees']" />

<x-filters.select name="assignment" label="Assignment" class="tom-select-no-search w-full" :options="[
    'assigned' => 'Assigned',
    'unassigned' => 'Unassigned',
]" />

<x-filters.select name="read_status" label="Read Status" class="tom-select-no-search w-full" :options="[
    'unread' => 'Unread',
    'read' => 'Read',
]" />

<x-filters.date-range start-name="created_from" end-name="created_to" label="Created Date" />
