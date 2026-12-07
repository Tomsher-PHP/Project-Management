<div class="rounded-lg border border-bgray-200 bg-white p-6 dark:border-darkblack-400 dark:bg-darkblack-600">
    <h2 class="mb-4 text-base font-semibold text-bgray-900 dark:text-white">Activity Timeline</h2>

    @if ($activities->isEmpty())
        <p class="text-sm text-bgray-600 dark:text-bgray-300">No activity recorded yet.</p>
    @else
        <ol class="space-y-4 border-l border-bgray-200 pl-4 dark:border-darkblack-400">
            @foreach ($activities as $activity)
                <li class="relative">
                    <span class="absolute -left-[21px] top-1.5 h-2.5 w-2.5 rounded-full bg-success-300"></span>
                    <p class="text-sm font-semibold text-bgray-900 dark:text-white">{{ $activity['label'] }}</p>
                    <p class="mt-0.5 text-xs text-bgray-600 dark:text-bgray-300">
                        {{ $activity['actor_label'] }} · {{ $activity['created_at'] }}
                    </p>
                </li>
            @endforeach
        </ol>
    @endif
</div>
