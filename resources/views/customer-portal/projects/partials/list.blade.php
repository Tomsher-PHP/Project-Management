<div class="rounded-lg border border-bgray-200 bg-white shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
    @if ($projects->isEmpty())
        <div class="px-6 py-12 text-center">
            @if (! $hasAnyProjects)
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
                    <a
                        href="{{ route('customer.projects.index') }}"
                        class="inline-flex items-center justify-center rounded-lg border border-bgray-200 bg-white px-4 py-2 text-sm font-semibold text-bgray-700 transition hover:bg-bgray-100 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-200 dark:hover:bg-darkblack-400"
                    >
                        Clear Filters
                    </a>
                </div>
            @endif
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] divide-y divide-bgray-200 text-left dark:divide-darkblack-400">
                <thead class="bg-bgray-50 dark:bg-darkblack-500">
                    <tr>
                        <th scope="col" class="px-6 py-3.5 text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-300">
                            Project Name
                        </th>
                        <th scope="col" class="px-6 py-3.5 text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-300">
                            Service Types
                        </th>
                        <th scope="col" class="px-6 py-3.5 text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-300">
                            Status
                        </th>
                        <th scope="col" class="px-6 py-3.5 text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-300">
                            Current Stage
                        </th>
                        <th scope="col" class="px-6 py-3.5 text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-300">
                            Expected Delivery
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-bgray-200 dark:divide-darkblack-400">
                    @foreach ($projects as $project)
                        <tr class="transition hover:bg-bgray-50 dark:hover:bg-darkblack-500/60">
                            <td class="px-6 py-4 align-top">
                                <div class="text-sm font-semibold text-bgray-900 dark:text-white">
                                    {{ $project['name'] }}
                                </div>
                                <div class="mt-0.5 text-xs font-medium text-bgray-500 dark:text-bgray-300">
                                    {{ $project['project_code'] }}
                                </div>
                            </td>
                            <td class="px-6 py-4 align-top">
                                @if (! empty($project['service_types']))
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($project['service_types'] as $serviceType)
                                            <span class="inline-flex w-fit items-center gap-1.5 rounded-full border border-bgray-200 px-2.5 py-1 text-xs font-semibold text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
                                                <span class="h-2 w-2 rounded-full" style="background-color: {{ $serviceType['color'] }}"></span>
                                                <span>{{ $serviceType['name'] }}</span>
                                            </span>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-sm text-bgray-500 dark:text-bgray-300">—</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 align-top">
                                @if ($project['status'])
                                    <span class="inline-flex w-fit items-center gap-2 rounded-full border border-bgray-200 px-3 py-1 text-xs font-semibold text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
                                        <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $project['status']['color'] }}"></span>
                                        <span>{{ $project['status']['name'] }}</span>
                                    </span>
                                @else
                                    <span class="text-sm text-bgray-500 dark:text-bgray-300">—</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 align-top">
                                @if ($project['stage'])
                                    <span class="inline-flex w-fit items-center gap-2 rounded-full border border-bgray-200 px-3 py-1 text-xs font-semibold text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
                                        <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $project['stage']['color'] }}"></span>
                                        <span>{{ $project['stage']['name'] }}</span>
                                    </span>
                                @else
                                    <span class="text-sm text-bgray-500 dark:text-bgray-300">—</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 align-top text-sm font-medium text-bgray-700 dark:text-bgray-200">
                                {{ $project['expected_delivery_date'] }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($projects->hasPages())
            <div class="border-t border-bgray-200 px-6 py-4 dark:border-darkblack-400">
                {{ $projects->links() }}
            </div>
        @endif
    @endif
</div>
