<div class="mb-6 flex flex-wrap gap-3 border-b border-bgray-300 pb-4 dark:border-darkblack-400">
    @php
        $activeTabClass = 'bg-success-300 text-white shadow-sm';
        $inactiveTabClass = 'border border-bgray-200 bg-bgray-50 text-bgray-700 hover:border-success-300 hover:text-success-400 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-50 dark:hover:border-success-300 dark:hover:text-success-300';
    @endphp

    <a href="{{ route('settings.leave-types.index') }}" class="{{ ($currentTab ?? 'leave-types') === 'leave-types' ? $activeTabClass : $inactiveTabClass }} inline-flex items-center rounded-lg px-4 py-2 text-sm font-semibold transition duration-200">
        Leave Types
    </a>

    <a href="{{ route('settings.leave-notifications.edit') }}" class="{{ ($currentTab ?? '') === 'notifications' ? $activeTabClass : $inactiveTabClass }} inline-flex items-center rounded-lg px-4 py-2 text-sm font-semibold transition duration-200">
        Notifications
    </a>
</div>
