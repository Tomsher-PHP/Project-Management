@php
    $activeStatusGroup = $filters['status_group'] ?? null;
    $hasNoStatusFilter = empty($activeStatusGroup) && empty($filters['status_id']);

    $cards = [
        [
            'label' => 'Total Projects',
            'count' => $summary['total'] ?? 0,
            'key' => 'total',
            'url' => route('customer.projects.index'),
            'active' => $hasNoStatusFilter && ($filters['search'] ?? '') === '' && empty($filters['category_ids']) && empty($filters['category_id']) && empty($filters['service_type_id']),
            'color' => 'text-bgray-900 dark:text-white',
            'badge' => 'bg-bgray-100 text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-200',
            'icon' => '<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z" /></svg>',
        ],
        [
            'label' => 'In Progress',
            'count' => $summary['in_progress'] ?? 0,
            'key' => 'in_progress',
            'url' => route('customer.projects.index', ['status_group' => 'in_progress']),
            'active' => $activeStatusGroup === 'in_progress',
            'color' => 'text-amber-500',
            'badge' => 'bg-amber-50 text-amber-600 dark:bg-darkblack-500 dark:text-amber-400',
            'icon' => '<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>',
        ],
        [
            'label' => 'Completed',
            'count' => $summary['completed'] ?? 0,
            'key' => 'completed',
            'url' => route('customer.projects.index', ['status_group' => 'completed']),
            'active' => $activeStatusGroup === 'completed',
            'color' => 'text-success-400',
            'badge' => 'bg-success-50 text-success-400 dark:bg-darkblack-500 dark:text-success-300',
            'icon' => '<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>',
        ],
    ];
@endphp

<div class="flex flex-nowrap gap-3 overflow-x-auto pb-1" data-cp-project-summary-cards>
    @foreach ($cards as $card)
        <a href="{{ $card['url'] }}" class="flex min-w-[160px] flex-1 shrink-0 items-center justify-between rounded-[8px] border bg-white px-3.5 py-2.5 shadow-sm transition hover:border-success-300 dark:bg-darkblack-600 dark:hover:border-success-300 {{ $card['active'] ? 'border-success-300 ring-1 ring-success-300 dark:border-success-300' : 'border-bgray-200 dark:border-darkblack-400' }}">

            <div class="min-w-0 pr-2">
                <p class="truncate text-[11px] font-medium tracking-wide text-bgray-700 dark:text-bgray-300">
                    {{ $card['label'] }}
                </p>

                <div class="mt-0.5 flex items-baseline">
                    <span class="text-lg font-bold leading-none {{ $card['color'] }}" data-summary-count="{{ $card['key'] }}">
                        {{ $card['count'] }}
                    </span>
                </div>
            </div>

            <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md {{ $card['badge'] }}">
                {!! $card['icon'] !!}
            </span>
        </a>
    @endforeach
</div>
