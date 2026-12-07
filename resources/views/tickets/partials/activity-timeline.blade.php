<div class="rounded-lg border border-bgray-200 bg-white p-6 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
    <h2 class="mb-4 text-base font-semibold text-bgray-900 dark:text-white">Activity Timeline</h2>

    @if ($activities->isEmpty())
        <p class="text-sm text-bgray-600 dark:text-bgray-300">No activity recorded yet.</p>
    @else
        <ol class="space-y-4 border-l border-bgray-200 pl-4 dark:border-darkblack-400">
            @foreach ($activities as $activity)
                <li class="relative">
                    <span class="absolute -left-[21px] top-1.5 h-2.5 w-2.5 rounded-full {{ $activity['is_internal'] ? 'bg-amber-400' : 'bg-success-300' }}"></span>
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="text-sm font-semibold text-bgray-900 dark:text-white">{{ $activity['label'] }}</p>
                        @if ($activity['is_internal'])
                            <span class="text-[11px] font-medium text-amber-700 dark:text-amber-300">(Internal)</span>
                        @endif
                    </div>
                    <p class="mt-0.5 text-xs text-bgray-600 dark:text-bgray-300">
                        {{ $activity['actor_name'] }} · {{ $activity['created_at'] }}
                    </p>
                    @if (! empty($activity['reason']))
                        <p class="mt-1 text-xs text-bgray-800 dark:text-bgray-300">
                            Reason: {{ $activity['reason'] }}
                        </p>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</div>
