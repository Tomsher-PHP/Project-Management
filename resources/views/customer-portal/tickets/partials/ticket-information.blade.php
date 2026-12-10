@php
    $priorityMeta = $ticket['priority']['meta'] ?? ['bg_class' => 'bg-primary', 'bg_text' => 'text-white'];
@endphp

<div class="rounded-lg border border-bgray-200 bg-white p-6 dark:border-darkblack-400 dark:bg-darkblack-600">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b border-bgray-200 pb-4 dark:border-darkblack-400">
        <div class="min-w-0">
            <p class="text-sm font-medium text-bgray-700 dark:text-bgray-300">{{ $ticket['ticket_number'] }}</p>
            <h1 class="mt-1 text-lg font-bold text-bgray-900 dark:text-white">{{ $ticket['subject'] }}</h1>
        </div>

        <div class="flex items-center gap-2">
            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $priorityMeta['bg_class'] }} {{ $priorityMeta['bg_text'] }}">
                {{ $ticket['priority']['label'] }}
            </span>

            <span class="inline-flex w-fit items-center gap-2 rounded-full border border-bgray-200 px-3 py-1 text-xs font-semibold text-bgray-800 dark:border-darkblack-400 dark:text-bgray-300">
                <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $ticket['status']['color'] ?? '#CBD5E1' }}"></span>
                {{ $ticket['status']['name'] ?? '—' }}
            </span>
        </div>
    </div>

    <dl class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <dt class="text-xs font-medium text-bgray-700 dark:text-bgray-300">Project</dt>
            <dd class="mt-1 text-sm font-semibold text-bgray-900 dark:text-white">
                {{ $ticket['project']['name'] ?? '—' }}
                @if (!empty($ticket['project']['project_code']) && $ticket['project']['project_code'] !== '—')
                    <span class="text-xs font-medium text-bgray-600 dark:text-bgray-300">({{ $ticket['project']['project_code'] }})</span>
                @endif
            </dd>
        </div>

        <div>
            <dt class="text-xs font-medium text-bgray-700 dark:text-bgray-300">Category</dt>
            <dd class="mt-1 text-sm font-semibold text-bgray-900 dark:text-white">
                {{ $ticket['category']['name'] ?? '—' }}
            </dd>
        </div>

        <div>
            <dt class="text-xs font-medium text-bgray-700 dark:text-bgray-300">Created Date</dt>
            <dd class="mt-1 text-sm font-semibold text-bgray-900 dark:text-white">
                {{ $ticket['created_at'] }}
            </dd>
        </div>

        <div>
            <dt class="text-xs font-medium text-bgray-700 dark:text-bgray-300">Last Updated</dt>
            <dd class="mt-1 text-sm font-semibold text-bgray-900 dark:text-white">
                {{ $ticket['last_public_activity_at'] }}
            </dd>
        </div>
    </dl>
</div>
