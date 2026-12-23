<div class="space-y-6">
    @include('customer-portal.projects.partials.tabs.overview-stage-roadmap', [
        'roadmap' => $project['roadmap'] ?? [],
    ])

    <div>
        <h2 class="text-lg font-semibold text-bgray-900 dark:text-white">
            Project Information
        </h2>
        <p class="mt-1 text-sm text-bgray-600 dark:text-bgray-300">
            Summary of your project's current status, category, service types, and scheduled delivery date.
        </p>
    </div>

    <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div class="rounded-lg border border-bgray-200 bg-bgray-50 p-4 dark:border-darkblack-400 dark:bg-darkblack-500">
            <dt class="text-xs font-semibold uppercase tracking-wider text-bgray-700 dark:text-bgray-300">
                Project Name
            </dt>
            <dd class="mt-1.5 break-words text-sm font-semibold text-bgray-900 dark:text-white">
                {{ $project['name'] }}
            </dd>
        </div>

        <div class="rounded-lg border border-bgray-200 bg-bgray-50 p-4 dark:border-darkblack-400 dark:bg-darkblack-500">
            <dt class="text-xs font-semibold uppercase tracking-wider text-bgray-700 dark:text-bgray-300">
                Project Code
            </dt>
            <dd class="mt-1.5 text-sm font-semibold text-bgray-900 dark:text-white">
                {{ $project['project_code'] }}
            </dd>
        </div>

        <div class="rounded-lg border border-bgray-200 bg-bgray-50 p-4 dark:border-darkblack-400 dark:bg-darkblack-500">
            <dt class="text-xs font-semibold uppercase tracking-wider text-bgray-700 dark:text-bgray-300">
                Expected Delivery Date
            </dt>
            <dd class="mt-1.5 text-sm font-semibold text-bgray-900 dark:text-white">
                {{ $project['has_expected_delivery_date'] ? $project['expected_delivery_date'] : 'Not Scheduled' }}
            </dd>
        </div>

        <div class="rounded-lg border border-bgray-200 bg-bgray-50 p-4 dark:border-darkblack-400 dark:bg-darkblack-500">
            <dt class="text-xs font-semibold uppercase tracking-wider text-bgray-700 dark:text-bgray-300">
                Project Status
            </dt>
            <dd class="mt-1.5">
                @if ($project['status'])
                    <span class="inline-flex w-fit items-center gap-2 rounded-full border border-bgray-200 bg-white px-3 py-1 text-xs font-semibold text-bgray-700 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-200">
                        <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $project['status']['color'] }}"></span>
                        <span>{{ $project['status']['name'] }}</span>
                    </span>
                @else
                    <span class="text-sm font-semibold text-bgray-700 dark:text-bgray-200">—</span>
                @endif
            </dd>
        </div>

        <div class="rounded-lg border border-bgray-200 bg-bgray-50 p-4 dark:border-darkblack-400 dark:bg-darkblack-500">
            <dt class="text-xs font-semibold uppercase tracking-wider text-bgray-700 dark:text-bgray-300">
                Project Category
            </dt>
            <dd class="mt-1.5">
                @if (!empty($project['categories']))
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($project['categories'] as $category)
                            <span class="inline-flex w-fit items-center rounded-full border border-bgray-200 bg-white px-2.5 py-1 text-xs font-semibold text-bgray-700 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-200">
                                {{ $category['name'] }}
                            </span>
                        @endforeach
                    </div>
                @else
                    <span class="text-sm font-semibold text-bgray-700 dark:text-bgray-200">—</span>
                @endif
            </dd>
        </div>

        <div class="rounded-lg border border-bgray-200 bg-bgray-50 p-4 dark:border-darkblack-400 dark:bg-darkblack-500">
            <dt class="text-xs font-semibold uppercase tracking-wider text-bgray-700 dark:text-bgray-300">
                Service Types
            </dt>
            <dd class="mt-1.5">
                @if (!empty($project['service_types']))
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($project['service_types'] as $serviceType)
                            <span class="inline-flex w-fit items-center gap-1.5 rounded-full border border-bgray-200 bg-white px-2.5 py-1 text-xs font-semibold text-bgray-700 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-200">
                                <span class="h-2 w-2 rounded-full" style="background-color: {{ $serviceType['color'] }}"></span>
                                <span>{{ $serviceType['name'] }}</span>
                            </span>
                        @endforeach
                    </div>
                @else
                    <span class="text-sm font-semibold text-bgray-700 dark:text-bgray-200">—</span>
                @endif
            </dd>
        </div>
    </dl>
</div>
