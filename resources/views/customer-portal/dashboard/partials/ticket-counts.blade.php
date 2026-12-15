<div class="rounded-xl border border-bgray-200 bg-white p-3.5 shadow-sm dark:border-darkblack-500 dark:bg-darkblack-600">
    <a href="{{ route('customer.tickets.index') }}" class="mb-2.5 flex items-center justify-between rounded-lg border-b border-bgray-100 px-1.5 pb-2 pt-0.5 transition-colors duration-200 hover:bg-bgray-100 dark:border-darkblack-500 dark:hover:bg-darkblack-500">
        <div class="flex items-center gap-2">
            <span class="h-2 w-2 rounded-full bg-indigo-500"></span>
            <span class="text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-300">Total Tickets</span>
        </div>
        <span class="text-lg font-bold text-bgray-900 dark:text-bgray-300" data-cp-dashboard-count="total_tickets">
            <span class="inline-block h-5 w-10 animate-pulse rounded bg-bgray-200 dark:bg-darkblack-500"></span>
        </span>
    </a>
    <div class="grid grid-cols-2 gap-2 text-center sm:grid-cols-4">
        <a href="{{ route('customer.tickets.index', ['status_group' => 'open']) }}" class="rounded-lg border border-bgray-100 px-2 py-1.5 transition-colors duration-200 hover:bg-indigo-50 dark:border-darkblack-500 dark:hover:bg-indigo-500/15">
            <div class="text-[12px] font-medium text-indigo-500 dark:text-indigo-400">Open</div>
            <div class="text-[15px] font-bold text-indigo-500 dark:text-indigo-400" data-cp-dashboard-count="open_tickets">
                <span class="inline-block h-4 w-8 animate-pulse rounded bg-bgray-200 dark:bg-darkblack-500"></span>
            </div>
        </a>
        <a href="{{ route('customer.tickets.index', ['status_group' => 'awaiting_customer']) }}" class="rounded-lg border border-bgray-100 px-2 py-1.5 transition-colors duration-200 hover:bg-amber-50/70 dark:border-darkblack-500 dark:hover:bg-amber-500/15">
            <div class="text-[12px] font-medium text-amber-500 dark:text-amber-400">Awaiting</div>
            <div class="text-[15px] font-bold text-amber-500 dark:text-amber-400" data-cp-dashboard-count="awaiting_customer_tickets">
                <span class="inline-block h-4 w-8 animate-pulse rounded bg-bgray-200 dark:bg-darkblack-500"></span>
            </div>
        </a>
        <a href="{{ route('customer.tickets.index', ['status_group' => 'resolved']) }}" class="rounded-lg border border-bgray-100 px-2 py-1.5 transition-colors duration-200 hover:bg-emerald-100/70 dark:border-darkblack-500 dark:hover:bg-emerald-500/15">
            <div class="text-[12px] font-medium text-emerald-500 dark:text-emerald-400">Resolved</div>
            <div class="text-[15px] font-bold text-emerald-500 dark:text-emerald-400" data-cp-dashboard-count="resolved_tickets">
                <span class="inline-block h-4 w-8 animate-pulse rounded bg-bgray-200 dark:bg-darkblack-500"></span>
            </div>
        </a>
        <a href="{{ route('customer.tickets.index', ['priority' => 'urgent']) }}" class="rounded-lg border border-bgray-100 px-2 py-1.5 transition-colors duration-200 hover:bg-error-50/70 dark:border-darkblack-500 dark:hover:bg-error-500/15">
            <div class="text-[12px] font-medium text-error-300 dark:text-error-400">Urgent</div>
            <div class="text-[15px] font-bold text-error-300 dark:text-error-400" data-cp-dashboard-count="urgent_tickets">
                <span class="inline-block h-4 w-8 animate-pulse rounded bg-bgray-200 dark:bg-darkblack-500"></span>
            </div>
        </a>
    </div>
</div>
