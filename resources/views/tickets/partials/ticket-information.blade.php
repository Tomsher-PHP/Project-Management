@php
    $priorityMeta = $ticket['priority']['meta'] ?? ['bg_class' => 'bg-primary', 'bg_text' => 'text-white'];
@endphp

<div class="rounded-lg border border-bgray-200 bg-white p-6 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
    <h2 class="mb-4 text-base font-semibold text-bgray-900 dark:text-white">Ticket Information</h2>

    <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <dt class="text-xs font-medium text-bgray-600 dark:text-bgray-300">Ticket Number</dt>
            <dd class="mt-1 text-sm font-semibold text-bgray-900 dark:text-white">{{ $ticket['ticket_number'] }}</dd>
        </div>

        <div>
            <dt class="text-xs font-medium text-bgray-600 dark:text-bgray-300">Customer</dt>
            <dd class="mt-1 text-sm font-semibold text-bgray-900 dark:text-white">{{ $ticket['customer']['name'] ?? '—' }}</dd>
        </div>

        <div>
            <dt class="text-xs font-medium text-bgray-600 dark:text-bgray-300">Project</dt>
            <dd class="mt-1 text-sm font-semibold text-bgray-900 dark:text-white">
                {{ $ticket['project']['name'] ?? '—' }}
                @if (! empty($ticket['project']['project_code']) && $ticket['project']['project_code'] !== '—')
                    <span class="text-xs font-medium text-bgray-600 dark:text-bgray-300">({{ $ticket['project']['project_code'] }})</span>
                @endif
            </dd>
        </div>

        <div>
            <dt class="text-xs font-medium text-bgray-600 dark:text-bgray-300">Category</dt>
            <dd class="mt-1 text-sm font-semibold text-bgray-900 dark:text-white">{{ $ticket['category']['name'] ?? '—' }}</dd>
        </div>

        <div>
            <dt class="text-xs font-medium text-bgray-600 dark:text-bgray-300">Priority</dt>
            <dd class="mt-1">
                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $priorityMeta['bg_class'] }} {{ $priorityMeta['bg_text'] }}">
                    {{ $ticket['priority']['label'] }}
                </span>
            </dd>
        </div>

        <div>
            <dt class="text-xs font-medium text-bgray-600 dark:text-bgray-300">Status</dt>
            <dd class="mt-1 flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-2 rounded-full border border-bgray-200 px-3 py-0.5 text-xs font-semibold text-bgray-800 dark:border-darkblack-400 dark:text-bgray-300">
                    <span class="h-2 w-2 rounded-full" style="background-color: {{ $ticket['status']['color'] ?? '#6B7280' }}"></span>
                    {{ $ticket['status']['name'] ?? '—' }}
                </span>
                @if ($ticket['can_manage_status'] ?? false)
                    <button type="button" data-ticket-status-trigger class="text-xs font-semibold text-success-400 transition hover:underline dark:text-success-300">
                        Change
                    </button>
                @endif
            </dd>
        </div>

        <div>
            <dt class="text-xs font-medium text-bgray-600 dark:text-bgray-300">Assigned To</dt>
            <dd class="mt-1 flex flex-wrap items-center gap-2 text-sm font-semibold text-bgray-900 dark:text-white">
                <span>{{ $ticket['assignee_name'] }}</span>
                @if ($ticket['can_manage_assignment'] ?? false)
                    <button type="button" data-ticket-assignment-trigger class="text-xs font-semibold text-success-400 transition hover:underline dark:text-success-300">
                        {{ ($ticket['is_assigned'] ?? false) ? 'Change' : 'Assign' }}
                    </button>
                @endif
            </dd>
        </div>

        <div>
            <dt class="text-xs font-medium text-bgray-600 dark:text-bgray-300">Created By</dt>
            <dd class="mt-1 text-sm font-semibold text-bgray-900 dark:text-white">
                {{ $ticket['created_by_name'] }}
                <span class="text-xs font-normal text-bgray-600 dark:text-bgray-300">({{ $ticket['created_by_type_label'] }})</span>
            </dd>
        </div>

        <div>
            <dt class="text-xs font-medium text-bgray-600 dark:text-bgray-300">Created Date</dt>
            <dd class="mt-1 text-sm font-semibold text-bgray-900 dark:text-white">{{ $ticket['created_at'] }}</dd>
        </div>

        <div>
            <dt class="text-xs font-medium text-bgray-600 dark:text-bgray-300">Last Updated</dt>
            <dd class="mt-1 text-sm font-semibold text-bgray-900 dark:text-white">{{ $ticket['last_internal_activity_at'] }}</dd>
        </div>
    </dl>
</div>
