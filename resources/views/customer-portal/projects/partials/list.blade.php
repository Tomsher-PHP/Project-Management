<div class="w-full rounded-lg bg-white px-[24px] py-[20px] dark:bg-darkblack-600">
    <div class="flex flex-col space-y-5">
        @if ($projects->isEmpty())
            <div class="px-6 py-12 text-center">
                @if (!$hasAnyProjects)
                    <p class="text-base font-semibold text-bgray-900 dark:text-white">
                        No projects are currently available for your account.
                    </p>
                    <p class="mt-1 text-sm text-bgray-600 dark:text-bgray-300">
                        Active projects assigned to your account will appear here.
                    </p>
                @else
                    <p class="text-base font-semibold text-bgray-900 dark:text-white">
                        No projects match your search or selected filters.
                    </p>
                    <div class="mt-4">
                        <a href="{{ route('customer.projects.index') }}" class="inline-flex items-center justify-center rounded-lg border border-bgray-200 bg-white px-4 py-2 text-sm font-semibold text-bgray-700 transition hover:bg-bgray-100 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-200 dark:hover:bg-darkblack-400">
                            Clear Filters
                        </a>
                    </div>
                @endif
            </div>
        @else
            <div class="table-content w-full overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="border-b border-bgray-300 dark:border-darkblack-400">
                            <td class="px-6 py-2 xl:px-0">
                                <div class="flex w-full items-center space-x-2.5">
                                    <x-sorting.sortable-column column="name" label="Name" />
                                </div>
                            </td>
                            <td class="px-6 py-2 xl:w-[180px] xl:px-0">
                                <div class="flex w-full items-center space-x-2.5">
                                    <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">Service Type</span>
                                </div>
                            </td>
                            <td class="px-6 py-2 xl:w-[220px] xl:px-0">
                                <div class="flex w-full items-center space-x-2.5">
                                    <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">Status / Stage</span>
                                </div>
                            </td>
                            <td class="px-6 py-2 xl:w-[165px] xl:px-0">
                                <div class="flex w-full items-center space-x-2.5">
                                    <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">Category</span>
                                </div>
                            </td>
                            <td class="px-6 py-2 xl:w-[180px] xl:px-0">
                                <div class="flex w-full items-center space-x-2.5">
                                    <x-sorting.sortable-column column="customer_end_date" label="Expected Delivery" />
                                </div>
                            </td>
                            <td class="px-6 py-2 xl:w-[90px] xl:px-0">
                                <div class="flex w-full items-center space-x-2.5">
                                    <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">Action</span>
                                </div>
                            </td>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $backQueryParams = array_filter(
                                [
                                    'search' => ($filters['search'] ?? '') !== '' ? $filters['search'] : null,
                                    'status_id' => $filters['status_id'] ?? null,
                                    'status_group' => $filters['status_group'] ?? null,
                                    'service_type_id' => $filters['service_type_id'] ?? null,
                                    'category_ids' => !empty($filters['category_ids']) ? $filters['category_ids'] : null,
                                    'sort_by' => $filters['sort_by'] ?? null,
                                    'sort_dir' => !empty($filters['sort_by']) ? $filters['sort_dir'] ?? 'asc' : null,
                                    'per_page' => (int) ($filters['per_page'] ?? 10) !== 10 ? (int) $filters['per_page'] : null,
                                    'page' => $projects->currentPage() > 1 ? $projects->currentPage() : null,
                                ],
                                fn($value) => $value !== null,
                            );
                        @endphp
                        @foreach ($projects as $project)
                            @php
                                $detailsUrl = route('customer.projects.show', array_merge(['project' => $project['id']], $backQueryParams));
                            @endphp
                            <tr class="border-b border-bgray-300 dark:border-darkblack-400 {{ config('assets.classes.table_row_hover') }}">
                                <td class="px-6 py-5 xl:px-0">
                                    <div class="flex-1 pr-4">
                                        <a href="{{ $detailsUrl }}" class="group inline-block">
                                            <h4 class="text-lg font-bold text-bgray-900 transition group-hover:text-success-400 dark:text-white dark:group-hover:text-success-300">
                                                {{ $project['name'] }}
                                            </h4>
                                        </a>
                                        <p class="text-sm text-bgray-700 dark:text-bgray-300">
                                            Code: {{ $project['project_code'] }}
                                        </p>
                                    </div>
                                </td>
                                <td class="px-6 py-5 xl:w-[180px] xl:px-0">
                                    <div class="flex w-full flex-wrap gap-1.5">
                                        @forelse ($project['service_types'] as $serviceType)
                                            <span class="inline-flex w-fit items-center gap-1.5 rounded-full border border-bgray-200 px-2.5 py-1 text-xs font-semibold text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
                                                <span class="h-2 w-2 rounded-full" style="background-color: {{ $serviceType['color'] }}"></span>
                                                <span>{{ $serviceType['name'] }}</span>
                                            </span>
                                        @empty
                                            <span class="text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">—</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="px-6 py-5 xl:w-[220px] xl:px-0">
                                    <div class="flex w-full flex-col gap-2">
                                        <span class="inline-flex w-fit items-center gap-2 rounded-full border border-bgray-200 px-3 py-1 text-xs font-semibold text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
                                            <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $project['status']['color'] ?? '#CBD5E1' }}"></span>
                                            {{ $project['status']['name'] ?? '—' }}
                                        </span>
                                        @if (!empty($project['stage']))
                                            <span class="inline-flex w-fit items-center gap-2 rounded-full border border-bgray-200 px-3 py-1 text-xs font-semibold text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
                                                <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $project['stage']['color'] ?? '#CBD5E1' }}"></span>
                                                {{ $project['stage']['name'] }}
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-6 py-5 xl:w-[180px] xl:px-0">
                                    <div class="flex w-full flex-wrap gap-1.5">
                                        @forelse ($project['categories'] as $category)
                                            <span class="inline-flex w-fit items-center rounded-full border border-bgray-200 px-2.5 py-1 text-xs font-semibold text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
                                                {{ $category['name'] }}
                                            </span>
                                        @empty
                                            <span class="text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">—</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="px-6 py-5 xl:w-[180px] xl:px-0">
                                    <div class="flex w-full items-center">
                                        <span class="block rounded-md px-2 py-1.5 text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">
                                            {{ $project['expected_delivery_date'] }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-6 py-5 xl:w-[90px] xl:px-0">
                                    <x-view-button :action="$detailsUrl" title="View project details" aria-label="View project details" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-pagination :paginator="$projects" :per-page="$filters['per_page'] ?? 10" />
        @endif
    </div>
</div>
