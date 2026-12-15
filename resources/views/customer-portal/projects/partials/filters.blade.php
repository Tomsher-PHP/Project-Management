@php
    $selectedCategoryIds = array_values(array_filter(array_map('intval', $filters['category_ids'] ?? [])));
    $hasActiveFilters = ($filters['search'] ?? '') !== '' || !empty($filters['status_id']) || !empty($filters['status_group']) || !empty($selectedCategoryIds) || !empty($filters['service_type_id']);
@endphp

<div class="rounded-lg border border-bgray-200 bg-white p-5 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
    <form method="GET" action="{{ route('customer.projects.index') }}" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
        @if (!empty($filters['sort_by']))
            <input type="hidden" name="sort_by" value="{{ $filters['sort_by'] }}">
            <input type="hidden" name="sort_dir" value="{{ $filters['sort_dir'] ?? 'asc' }}">
        @endif

        @if ((int) ($filters['per_page'] ?? 10) !== 10)
            <input type="hidden" name="per_page" value="{{ (int) $filters['per_page'] }}">
        @endif

        <div class="flex min-w-0 flex-col lg:col-span-2">
            <label for="cp-project-search" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Search
            </label>
            <input id="cp-project-search" type="text" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="255" placeholder="Project name or code..." class="h-[42px] w-full rounded-lg border border-bgray-200 bg-white px-3 py-2 text-sm text-bgray-900 placeholder-bgray-400 focus:border-success-300 focus:outline-none focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white" />
        </div>

        <div class="flex min-w-0 flex-col">
            <label for="cp-project-status" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Status
            </label>
            <select id="cp-project-status" name="status_id" class="tom-select w-full">
                <option value="">All Statuses</option>
                @foreach ($filterOptions['statuses'] as $status)
                    <option value="{{ $status->id }}" @selected((int) ($filters['status_id'] ?? 0) === (int) $status->id)>
                        {{ $status->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="flex min-w-0 flex-col">
            <label for="cp-project-categories" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Category
            </label>
            <select id="cp-project-categories" name="category_ids[]" class="tom-select-multiple w-full" multiple data-sort="0">
                <option value="">All Categories</option>
                @foreach ($filterOptions['categories'] as $category)
                    <option value="{{ $category->id }}" @selected(in_array((int) $category->id, $selectedCategoryIds, true))>
                        {{ $category->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="flex min-w-0 flex-col">
            <label for="cp-project-service-type" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Service Type
            </label>
            <select id="cp-project-service-type" name="service_type_id" class="tom-select w-full">
                <option value="">All Service Types</option>
                @foreach ($filterOptions['service_types'] as $serviceType)
                    <option value="{{ $serviceType->id }}" @selected((int) ($filters['service_type_id'] ?? 0) === (int) $serviceType->id)>
                        {{ $serviceType->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-5">
            <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-success-300 px-4 py-2 text-sm font-semibold text-white transition hover:bg-success-400 focus:outline-none focus:ring-2 focus:ring-success-300">
                Apply Filters
            </button>

            @if ($hasActiveFilters)
                <a href="{{ route('customer.projects.index') }}" class="inline-flex items-center justify-center rounded-lg border border-bgray-200 bg-white px-4 py-2 text-sm font-semibold text-bgray-700 transition hover:bg-bgray-100 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-200 dark:hover:bg-darkblack-400">
                    Clear Filters
                </a>
            @endif
        </div>
    </form>
</div>
