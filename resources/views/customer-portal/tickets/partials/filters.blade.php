@php
    $hasActiveFilters = ($filters['search'] ?? '') !== ''
        || !empty($filters['project_id'])
        || !empty($filters['category_id'])
        || !empty($filters['status_id'])
        || !empty($filters['status_group'])
        || !empty($filters['priority'])
        || !empty($filters['created_from'])
        || !empty($filters['created_to']);
@endphp

<div class="rounded-lg border border-bgray-200 bg-white p-5 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
    <form method="GET" action="{{ route('customer.tickets.index') }}" data-cp-tickets-filter-form class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <input type="hidden" name="status_group" value="{{ $filters['status_group'] ?? '' }}" data-cp-filter-status-group>
        <input type="hidden" name="sort_by" value="{{ $filters['sort_by'] ?? '' }}" data-cp-filter-sort-by>
        <input type="hidden" name="sort_dir" value="{{ $filters['sort_dir'] ?? 'desc' }}" data-cp-filter-sort-dir>

        @if ((int) ($filters['per_page'] ?? 10) !== 10)
            <input type="hidden" name="per_page" value="{{ (int) $filters['per_page'] }}" data-cp-filter-per-page>
        @endif

        <div class="flex min-w-0 flex-col sm:col-span-2">
            <label for="cp-ticket-search" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Search
            </label>
            <input id="cp-ticket-search" type="text" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="255" placeholder="Ticket number or subject..." class="h-[42px] w-full rounded-lg border border-bgray-200 bg-white px-3 py-2 text-sm text-bgray-900 placeholder-bgray-400 focus:border-success-300 focus:outline-none focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white" />
        </div>

        <div class="flex min-w-0 flex-col">
            <label for="cp-ticket-filter-project" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Project
            </label>
            <select id="cp-ticket-filter-project" name="project_id" class="tom-select w-full" data-sort="0">
                <option value="">All Projects</option>
                @foreach ($filterOptions['projects'] as $project)
                    <option value="{{ $project['id'] }}" @selected((int) ($filters['project_id'] ?? 0) === (int) $project['id'])>
                        {{ $project['name'] }} ({{ $project['project_code'] }})
                    </option>
                @endforeach
            </select>
        </div>

        <div class="flex min-w-0 flex-col">
            <label for="cp-ticket-filter-category" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Category
            </label>
            <select id="cp-ticket-filter-category" name="category_id" class="tom-select w-full" data-sort="0">
                <option value="">All Categories</option>
                @foreach ($filterOptions['categories'] as $category)
                    <option value="{{ $category['id'] }}" @selected((int) ($filters['category_id'] ?? 0) === (int) $category['id'])>
                        {{ $category['name'] }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="flex min-w-0 flex-col">
            <label for="cp-ticket-filter-status" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Status
            </label>
            <select id="cp-ticket-filter-status" name="status_id" class="tom-select w-full" data-sort="0">
                <option value="">All Statuses</option>
                @foreach ($filterOptions['statuses'] as $status)
                    <option value="{{ $status['id'] }}" @selected((int) ($filters['status_id'] ?? 0) === (int) $status['id'])>
                        {{ $status['name'] }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="flex min-w-0 flex-col">
            <label for="cp-ticket-filter-priority" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Priority
            </label>
            <select id="cp-ticket-filter-priority" name="priority" class="tom-select-no-search w-full" data-sort="0">
                <option value="">All Priorities</option>
                @foreach ($filterOptions['priorities'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['priority'] ?? '') === $value)>
                        {{ $label }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="flex min-w-0 flex-col">
            <label for="cp-ticket-filter-from" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Created From
            </label>
            <input id="cp-ticket-filter-from" type="text" name="created_from" value="{{ $filters['created_from'] ?? '' }}" placeholder="YYYY-MM-DD" autocomplete="off" class="datepicker h-[42px] w-full rounded-lg border border-bgray-200 bg-white px-3 py-2 text-sm text-bgray-900 placeholder-bgray-400 focus:border-success-300 focus:outline-none focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white" />
        </div>

        <div class="flex min-w-0 flex-col">
            <label for="cp-ticket-filter-to" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Created To
            </label>
            <input id="cp-ticket-filter-to" type="text" name="created_to" value="{{ $filters['created_to'] ?? '' }}" placeholder="YYYY-MM-DD" autocomplete="off" class="datepicker h-[42px] w-full rounded-lg border border-bgray-200 bg-white px-3 py-2 text-sm text-bgray-900 placeholder-bgray-400 focus:border-success-300 focus:outline-none focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white" />
        </div>

        <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-4">
            <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-success-300 px-4 py-2 text-sm font-semibold text-white transition hover:bg-success-400 focus:outline-none focus:ring-2 focus:ring-success-300">
                Apply Filters
            </button>

            <button type="button" data-cp-tickets-clear-filters class="{{ $hasActiveFilters ? '' : 'hidden' }} inline-flex items-center justify-center rounded-lg border border-bgray-200 bg-white px-4 py-2 text-sm font-semibold text-bgray-800 transition hover:bg-bgray-100 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300 dark:hover:bg-darkblack-400">
                Clear Filters
            </button>
        </div>
    </form>
</div>
