@php
    $projectStatusColor = $project['status']['color'] ?? '#6B7280';
    $projectStageColor = $project['stage']['color'] ?? '#6B7280';
    $customerTimeline = $project['customer_timeline'] ?? [
        'percentage' => 0,
        'bar_class' => 'bg-gray-300',
        'text_class' => 'text-bgray-700 dark:text-bgray-300',
        'start_label' => '—',
        'end_label' => '—',
    ];
@endphp

<div class="mb-6 rounded-md bg-white p-5 shadow-sm dark:bg-darkblack-600" data-cp-project-header-card data-project-id="{{ $project['id'] }}">
    <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
        <div class="min-w-0 flex-1">
            <div class="flex items-center gap-3">
                <div class="shrink-0">
                    <a href="{{ $backUrl }}" class="inline-flex h-9 w-9 items-center justify-center rounded-md border border-bgray-200 bg-bgray-50 text-bgray-700 transition duration-200 hover:border-success-300 hover:text-success-400 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-200 dark:hover:border-success-300 dark:hover:text-success-300" title="Back to Projects" aria-label="Back to Projects">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M19 12H5" />
                            <path d="M12 19l-7-7 7-7" />
                        </svg>
                    </a>
                </div>

                <div class="min-w-0">
                    <div class="flex min-w-0 flex-wrap items-center gap-2.5">
                        <h2 class="flex min-w-0 flex-wrap items-center gap-2 break-words text-xl font-bold text-bgray-900 dark:text-white" id="cp-project-name-display">
                            <span>{{ $project['name'] }}</span>
                            <span class="text-base font-semibold text-bgray-700 dark:text-bgray-300">({{ $project['project_code'] }})</span>
                        </h2>

                        @if (!empty($project['service_types']))
                            <div class="flex flex-wrap items-center gap-1.5">
                                @foreach ($project['service_types'] as $serviceType)
                                    @php
                                        $serviceColor = $serviceType['color'] ?: '#9a9996';
                                    @endphp
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold shadow-xs dark:bg-darkblack-500" style="background-color: {{ $serviceColor }}18; color: {{ $serviceColor }}; border: 1px solid {{ $serviceColor }}40;">
                                        <span class="h-2 w-2 shrink-0 rounded-full" style="background-color: {{ $serviceColor }};"></span>
                                        <span class="whitespace-nowrap">{{ $serviceType['name'] }}</span>
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 xl:justify-end">
            <span class="inline-flex h-9 items-center gap-1.5 whitespace-nowrap rounded-md px-3 text-xs font-semibold text-white" style="border: 1px solid {{ $projectStatusColor }}; background-color: {{ $projectStatusColor }};">
                <span class="uppercase tracking-[0.12em] text-[10px]/none text-white/80">Status :</span>
                <span>{{ $project['status']['name'] ?? 'No Status' }}</span>
            </span>

            <span class="inline-flex h-9 items-center gap-1.5 whitespace-nowrap rounded-md px-3 text-xs font-semibold text-white" style="border: 1px solid {{ $projectStageColor }}; background-color: {{ $projectStageColor }};">
                <span class="uppercase tracking-[0.12em] text-[10px]/none text-white/80">Stage :</span>
                <span>{{ $project['stage']['name'] ?? 'No Stage' }}</span>
            </span>
        </div>
    </div>

    <div class="mt-5 space-y-4 border-t border-bgray-200 pt-4 dark:border-darkblack-400">
        <div class="p-2">
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="min-w-0">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-bgray-700 dark:text-bgray-300">Start Date</p>
                    <p class="mt-1 text-md font-medium text-bgray-900 dark:text-white">{{ $project['start_date'] ?? '—' }}</p>
                </div>
                <div class="min-w-0">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-bgray-700 dark:text-bgray-300">Expected Delivery Date</p>
                    <p class="mt-1 text-md font-medium text-bgray-900 dark:text-white">{{ $project['expected_delivery_date'] }}</p>
                </div>
            </div>
        </div>

        <div class="p-2">
            <div>
                <div class="mb-2 flex items-center justify-between gap-3">
                    <p class="text-sm font-semibold text-bgray-900 dark:text-white">Project Schedule</p>
                    <span class="text-sm font-bold {{ $customerTimeline['text_class'] }}">
                        {{ $customerTimeline['percentage'] }}%
                    </span>
                </div>

                <div>
                    <div class="h-2.5 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-darkblack-500">
                        <div class="h-full rounded-full transition-all duration-300 {{ $customerTimeline['bar_class'] }}" style="width: {{ $customerTimeline['percentage'] }}%;"></div>
                    </div>

                    <div class="mt-2 flex items-center justify-between text-[11px] font-medium text-bgray-700 dark:text-bgray-300">
                        <span>{{ $customerTimeline['start_label'] }}</span>
                        <span>{{ $customerTimeline['end_label'] }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
