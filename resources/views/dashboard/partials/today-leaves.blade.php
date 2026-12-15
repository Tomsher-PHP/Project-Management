<!-- Today Leaves Card -->
<div class="rounded-xl border border-bgray-100 bg-white p-6 xl:p-4 shadow-sm dark:border-darkblack-500 dark:bg-darkblack-600">
    <!-- Header -->
    <div class="mb-4 flex items-center justify-between border-b border-bgray-100 pb-4 dark:border-darkblack-500">
        <div class="flex items-center space-x-2">
            <h3 class="text-lg font-bold text-bgray-900 dark:text-white">Today Leaves</h3>
            <span class="inline-flex min-w-[1.5rem] items-center justify-center rounded-full bg-bgray-100 px-2 py-0.5 text-xs font-semibold text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-300">
                {{ $todayLeavesCount ?? 0 }}
            </span>
        </div>
        <a href="{{ route('leave-requests.index') }}" class="text-xs font-semibold text-success-400 transition hover:text-success-300 dark:text-success-300 dark:hover:text-success-200">
            View All
        </a>
    </div>

    <!-- Today Leaves List -->
    @if (($todayLeaves ?? collect())->isEmpty())
        <p class="py-4 text-center text-xs font-medium text-bgray-500 dark:text-bgray-400">
            No leaves scheduled for today.
        </p>
    @else
        <div class="max-h-[380px] overflow-y-auto pr-1 space-y-3">
            @foreach ($todayLeaves as $leave)
                @php
                    $status = strtolower((string) ($leave->status ?? 'pending'));
                    $statusBadgeClass = match ($status) {
                        'approved' => 'text-success-400 dark:text-success-300',
                        'pending' => 'text-amber-600 dark:text-amber-400',
                        'rejected' => 'text-red-600 dark:text-red-400',
                        'cancelled' => 'text-bgray-600 dark:text-bgray-300',
                        default => 'text-bgray-600 dark:text-bgray-300',
                    };

                    $dayType = $leave->type === 'half_day' ? 'Half Day' : 'Full Day';
                    if ($leave->type === 'half_day' && $leave->half_day_type) {
                        $dayType .= ' (' . ucwords(str_replace('_', ' ', $leave->half_day_type)) . ')';
                    }
                @endphp

                <a href="{{ route('leave-requests.show', $leave->id) }}" class="group block rounded-lg border border-bgray-100 bg-bgray-50/40 p-3 transition-all duration-200 hover:border-success-300 hover:bg-success-50/20 dark:border-darkblack-500 dark:bg-darkblack-500/20 dark:hover:border-success-300/60 dark:hover:bg-darkblack-500/40">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex min-w-0 items-center gap-2">
                            <x-user-avatar :user="$leave->user" size="sm" />
                            <span class="truncate text-xs font-bold text-bgray-900 group-hover:text-success-400 dark:text-white dark:group-hover:text-success-300">
                                {{ $leave->user?->name ?? 'Unknown' }}
                            </span>
                        </div>
                        <span class="inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $statusBadgeClass }}">
                            {{ ucfirst($status) }}
                        </span>
                    </div>

                    <div class="mt-2 flex items-center justify-between gap-2 text-[11px] text-bgray-600 dark:text-bgray-300">
                        <span class="truncate font-medium">
                            {{ $leave->leaveType?->name ?? 'Leave' }}
                        </span>
                        <span class="shrink-0 font-semibold text-bgray-700 dark:text-bgray-200">
                            {{ $dayType }}
                        </span>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>
