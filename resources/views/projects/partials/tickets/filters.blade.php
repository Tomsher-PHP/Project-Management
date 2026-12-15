@php
    $categories = $filterOptions['categories'] ?? [];
    $statuses = $filterOptions['statuses'] ?? [];
    $priorities = $filterOptions['priorities'] ?? [];
    $assignees = $filterOptions['assignees'] ?? [];
@endphp

<div class="border-b border-bgray-200 bg-white p-4 dark:border-darkblack-400 dark:bg-darkblack-600" data-project-tickets-filter-bar>
    <div class="flex flex-wrap items-center gap-3">
        <!-- Search -->
        <div class="relative min-w-[210px] flex-1 max-w-xs">
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-bgray-600 dark:text-bgray-300">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
            </span>
            <input
                type="search"
                name="search"
                value="{{ $filters['search'] ?? '' }}"
                placeholder="Search ticket # or subject..."
                class="w-full rounded-lg border border-bgray-300 bg-white py-2 pl-9 pr-3 text-xs text-bgray-800 outline-none transition focus:border-success-300 focus:ring-1 focus:ring-success-300 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
                data-project-ticket-filter="search"
                autocomplete="off"
            >
        </div>

        <!-- Category -->
        <div class="w-36 sm:w-40">
            <select name="category_id" class="tom-select w-full text-xs" data-sort="0" data-project-ticket-filter="category_id">
                <option value="">All Categories</option>
                @foreach ($categories as $id => $name)
                    <option value="{{ $id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
        </div>

        <!-- Status -->
        <div class="w-36 sm:w-40">
            <select name="status_id" class="tom-select w-full text-xs" data-sort="0" data-project-ticket-filter="status_id">
                <option value="">All Statuses</option>
                @foreach ($statuses as $id => $name)
                    <option value="{{ $id }}" @selected((string) ($filters['status_id'] ?? '') === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
        </div>

        <!-- Priority -->
        <div class="w-32 sm:w-36">
            <select name="priority" class="tom-select-no-search w-full text-xs" data-sort="0" data-project-ticket-filter="priority">
                <option value="">All Priorities</option>
                @foreach ($priorities as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['priority'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <!-- Assigned To -->
        <div class="w-36 sm:w-44">
            <select name="assigned_to" class="tom-select w-full text-xs" data-sort="0" data-project-ticket-filter="assigned_to">
                <option value="">All Assignees</option>
                @foreach ($assignees as $id => $name)
                    <option value="{{ $id }}" @selected((string) ($filters['assigned_to'] ?? '') === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
        </div>

        <!-- Assignment -->
        <div class="w-32 sm:w-36">
            <select name="assignment" class="tom-select-no-search w-full text-xs" data-sort="0" data-project-ticket-filter="assignment">
                <option value="">All Assignment</option>
                <option value="assigned" @selected(($filters['assignment'] ?? '') === 'assigned')>Assigned</option>
                <option value="unassigned" @selected(($filters['assignment'] ?? '') === 'unassigned')>Unassigned</option>
            </select>
        </div>

        <!-- Read Status -->
        <div class="w-32 sm:w-36">
            <select name="read_status" class="tom-select-no-search w-full text-xs" data-sort="0" data-project-ticket-filter="read_status">
                <option value="">All Read Status</option>
                <option value="unread" @selected(($filters['read_status'] ?? '') === 'unread')>Unread</option>
                <option value="read" @selected(($filters['read_status'] ?? '') === 'read')>Read</option>
            </select>
        </div>

        <!-- Created From -->
        <div class="w-32 sm:w-36">
            <input
                type="text"
                name="created_from"
                value="{{ $filters['created_from'] ?? '' }}"
                placeholder="Created from"
                class="datepicker w-full rounded-lg border border-bgray-300 bg-white px-3 py-2 text-xs text-bgray-800 outline-none transition focus:border-success-300 focus:ring-1 focus:ring-success-300 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
                data-project-ticket-filter="created_from"
                autocomplete="off"
            >
        </div>

        <!-- Created To -->
        <div class="w-32 sm:w-36">
            <input
                type="text"
                name="created_to"
                value="{{ $filters['created_to'] ?? '' }}"
                placeholder="Created to"
                class="datepicker w-full rounded-lg border border-bgray-300 bg-white px-3 py-2 text-xs text-bgray-800 outline-none transition focus:border-success-300 focus:ring-1 focus:ring-success-300 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
                data-project-ticket-filter="created_to"
                autocomplete="off"
            >
        </div>

        <!-- Reset Button -->
        <div class="shrink-0">
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-lg border border-bgray-300 bg-white px-3 py-2 text-xs font-semibold text-bgray-700 transition hover:bg-bgray-50 hover:text-bgray-800 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300 dark:hover:bg-darkblack-400 dark:hover:text-white"
                data-project-ticket-reset
                title="Reset all filters"
            >
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
                <span>Reset</span>
            </button>
        </div>
    </div>
</div>
