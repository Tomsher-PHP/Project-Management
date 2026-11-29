@php
    $hasActiveFilters = ($filters['search'] ?? '') !== ''
        || ! empty($filters['status_id'])
        || ! empty($filters['project_stage_id'])
        || ! empty($filters['service_type_id'])
        || ! empty($filters['category_id']);
@endphp

<div class="rounded-lg border border-bgray-200 bg-white p-5 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
    <form method="GET" action="{{ route('customer.projects.index') }}" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-6">
        <div class="lg:col-span-2">
            <label for="cp-project-search" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Search
            </label>
            <input
                id="cp-project-search"
                type="text"
                name="search"
                value="{{ $filters['search'] ?? '' }}"
                maxlength="255"
                placeholder="Project name or code..."
                class="w-full rounded-lg border border-bgray-200 bg-white px-3 py-2 text-sm text-bgray-900 placeholder-bgray-400 focus:border-success-300 focus:outline-none focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
            />
        </div>

        <div>
            <label for="cp-project-status" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Status
            </label>
            <select
                id="cp-project-status"
                name="status_id"
                class="w-full rounded-lg border border-bgray-200 bg-white px-3 py-2 text-sm text-bgray-900 focus:border-success-300 focus:outline-none focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
            >
                <option value="">All Statuses</option>
                @foreach ($filterOptions['statuses'] as $status)
                    <option value="{{ $status->id }}" @selected((int) ($filters['status_id'] ?? 0) === (int) $status->id)>
                        {{ $status->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="cp-project-stage" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Stage
            </label>
            <select
                id="cp-project-stage"
                name="project_stage_id"
                class="w-full rounded-lg border border-bgray-200 bg-white px-3 py-2 text-sm text-bgray-900 focus:border-success-300 focus:outline-none focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
            >
                <option value="">All Stages</option>
                @foreach ($filterOptions['stages'] as $stage)
                    <option value="{{ $stage->id }}" @selected((int) ($filters['project_stage_id'] ?? 0) === (int) $stage->id)>
                        {{ $stage->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="cp-project-service-type" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Service Type
            </label>
            <select
                id="cp-project-service-type"
                name="service_type_id"
                class="w-full rounded-lg border border-bgray-200 bg-white px-3 py-2 text-sm text-bgray-900 focus:border-success-300 focus:outline-none focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
            >
                <option value="">All Service Types</option>
                @foreach ($filterOptions['service_types'] as $serviceType)
                    <option value="{{ $serviceType->id }}" @selected((int) ($filters['service_type_id'] ?? 0) === (int) $serviceType->id)>
                        {{ $serviceType->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="cp-project-per-page" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-bgray-600 dark:text-bgray-300">
                Per Page
            </label>
            <select
                id="cp-project-per-page"
                name="per_page"
                class="w-full rounded-lg border border-bgray-200 bg-white px-3 py-2 text-sm text-bgray-900 focus:border-success-300 focus:outline-none focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
            >
                @foreach ($perPageOptions as $option)
                    <option value="{{ $option }}" @selected((int) ($filters['per_page'] ?? 10) === (int) $option)>
                        {{ $option }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-6">
            <button
                type="submit"
                class="inline-flex items-center justify-center rounded-lg bg-success-300 px-4 py-2 text-sm font-semibold text-white transition hover:bg-success-400 focus:outline-none focus:ring-2 focus:ring-success-300"
            >
                Apply Filters
            </button>

            @if ($hasActiveFilters || (int) ($filters['per_page'] ?? 10) !== 10)
                <a
                    href="{{ route('customer.projects.index') }}"
                    class="inline-flex items-center justify-center rounded-lg border border-bgray-200 bg-white px-4 py-2 text-sm font-semibold text-bgray-700 transition hover:bg-bgray-100 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-200 dark:hover:bg-darkblack-400"
                >
                    Clear Filters
                </a>
            @endif
        </div>
    </form>
</div>
