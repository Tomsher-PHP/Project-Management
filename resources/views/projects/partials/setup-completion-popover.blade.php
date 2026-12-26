@php
    $isSetupComplete = (bool) ($setupCompletion['is_complete'] ?? false);
@endphp

<div class="flex items-center justify-between border-b border-bgray-200 px-3.5 py-2.5 dark:border-darkblack-400">
    <div>
        <p class="text-xs font-bold text-bgray-900 dark:text-white">Project Setup</p>
        <p class="text-[11px] font-medium text-bgray-600 dark:text-bgray-300">
            {{ $setupCompletion['completed_count'] }} of {{ $setupCompletion['total_count'] }} configured
        </p>
    </div>
    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-bold {{ $isSetupComplete ? 'bg-success-50 text-success-600 dark:bg-success-900/30 dark:text-success-300' : 'bg-bgray-100 text-bgray-700 dark:bg-darkblack-600 dark:text-bgray-300' }}">
        {{ $setupCompletion['percentage'] }}%
    </span>
</div>

<div class="max-h-72 space-y-3 overflow-y-auto p-3.5">
    @if (!empty($setupCompletion['missing_parameters']))
        <div>
            <p class="mb-1.5 text-[10px] font-bold uppercase tracking-[0.1em] text-bgray-700 dark:text-bgray-400">
                Missing ({{ $setupCompletion['missing_count'] }})
            </p>
            <ul class="space-y-1">
                @foreach ($setupCompletion['missing_parameters'] as $parameter)
                    <li class="flex items-center gap-2 text-xs text-bgray-700 dark:text-bgray-300">
                        <svg class="h-3.5 w-3.5 shrink-0 text-warning-400 dark:text-warning-300" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true">
                            <circle cx="10" cy="10" r="7" stroke-width="1.8" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10 6.75v3.5m0 2.5h.01" />
                        </svg>
                        <span>{{ $parameter['label'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (!empty($setupCompletion['completed_parameters']))
        <div>
            <p class="mb-1.5 text-[10px] font-bold uppercase tracking-[0.1em] text-bgray-700 dark:text-bgray-400">
                Configured ({{ $setupCompletion['completed_count'] }})
            </p>
            <ul class="space-y-1">
                @foreach ($setupCompletion['completed_parameters'] as $parameter)
                    <li class="flex items-center gap-2 text-xs text-bgray-700 dark:text-bgray-300">
                        <svg class="h-3.5 w-3.5 shrink-0 text-success-400 dark:text-success-300" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10.5l3 3 7-7" />
                        </svg>
                        <span>{{ $parameter['label'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
