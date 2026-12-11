@php
    $tasks = $relatedTasks ?? collect();
    $canCreateTask = $ticket['can_create_task'] ?? false;
@endphp

<div class="rounded-lg border border-bgray-200 bg-white p-6 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <h2 class="text-base font-semibold text-bgray-900 dark:text-white">Related Tasks</h2>
            <span class="inline-flex min-w-[1.5rem] items-center justify-center rounded-full bg-bgray-100 px-2 py-0.5 text-xs font-semibold text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-300" data-ticket-related-tasks-count>
                {{ $tasks->count() }}
            </span>
        </div>

        @if ($canCreateTask)
            <button
                type="button"
                class="inline-flex h-8 items-center gap-1.5 rounded-md bg-success-300 px-3 text-xs font-semibold text-white shadow-sm transition duration-200 hover:bg-success-400"
                data-ticket-create-task-trigger
                data-task-create-open
                data-task-create-store-url="{{ route('tickets.tasks.store', $ticket['id']) }}"
                data-task-create-project-id="{{ $ticket['project']['id'] ?? '' }}"
                data-task-create-project-name="{{ $ticket['project']['name'] ?? '' }}"
                data-task-create-project-code="{{ $ticket['project']['project_code'] ?? '' }}"
                data-task-create-prefill-name="{{ $ticket['ticket_number'] }} - {{ $ticket['subject'] }}"
            >
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Create Task</span>
            </button>
            <template data-ticket-task-description-template>{!! $ticket['description'] !!}</template>
        @endif
    </div>

    @if ($tasks->isEmpty())
        <p class="text-sm text-bgray-600 dark:text-bgray-300">No related tasks found.</p>
    @else
        <ul class="space-y-3">
            @foreach ($tasks as $task)
                @php
                    $statusColor = $task->status?->color ?: '#6B7280';
                    $priorityKey = $task->priority ?: 'medium';
                    $priorityConfig = config('project_constants.task_priorities.' . $priorityKey)
                        ?? config('project_constants.task_priorities.medium', [
                            'label' => ucfirst((string) $priorityKey),
                            'bg_class' => 'bg-primary',
                            'bg_text' => 'text-white',
                        ]);
                    $dueDateLabel = \App\Providers\AppServiceProvider::formatAppDateTime($task->due_date_time, '—');
                @endphp

                <li>
                    <a
                        href="{{ route('tasks.edit', $task) }}"
                        class="block rounded-lg border border-bgray-200 p-3.5 transition duration-150 hover:border-success-300 hover:bg-bgray-50/70 dark:border-darkblack-400 dark:hover:border-success-300/60 dark:hover:bg-darkblack-500/50"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <span class="text-xs font-semibold text-bgray-600 dark:text-bgray-300">
                                {{ $task->code ?: 'TSK-' . str_pad((string) $task->id, 5, '0', STR_PAD_LEFT) }}
                            </span>
                            <span class="inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $priorityConfig['bg_class'] ?? 'bg-primary' }} {{ $priorityConfig['bg_text'] ?? 'text-white' }}">
                                {{ $priorityConfig['label'] ?? ucfirst((string) $priorityKey) }}
                            </span>
                        </div>

                        <p class="mt-1 line-clamp-2 text-sm font-semibold text-bgray-900 dark:text-white">
                            {{ $task->name }}
                        </p>

                        <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2">
                            @if ($task->status)
                                <span class="inline-flex items-center gap-1.5 rounded-full border border-bgray-200 px-2.5 py-0.5 text-[11px] font-semibold text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
                                    <span class="h-2 w-2 rounded-full" style="background-color: {{ $statusColor }}"></span>
                                    {{ $task->status->name }}
                                </span>
                            @else
                                <span class="inline-flex rounded-full bg-bgray-100 px-2.5 py-0.5 text-[11px] font-medium text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-300">
                                    No status
                                </span>
                            @endif

                            <span class="text-[11px] text-bgray-600 dark:text-bgray-300">
                                Due: {{ $dueDateLabel }}
                            </span>
                        </div>

                        <div class="mt-2.5 flex items-center gap-2 border-t border-bgray-100 pt-2 dark:border-darkblack-400">
                            @if ($task->currentAssignee)
                                <x-user-avatar :user="$task->currentAssignee" size="xs" />
                                <span class="truncate text-xs font-medium text-bgray-700 dark:text-bgray-300">
                                    {{ $task->currentAssignee->name }}
                                </span>
                            @else
                                <span class="text-xs font-medium text-bgray-500 dark:text-bgray-400">Unassigned</span>
                            @endif
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
