@php
    $actionStyles = [
        'submit' => 'bg-success-300 text-white',
        'approve' => 'bg-success-300 text-white',
        'publish' => 'bg-success-300 text-white',
        'schedule' => 'border border-bgray-300 text-bgray-700 dark:border-darkblack-400 dark:text-white',
        'withdraw' => 'border border-bgray-300 text-bgray-700 dark:border-darkblack-400 dark:text-white',
        'request_changes' => 'border border-amber-300 text-amber-700 dark:text-amber-400',
        'reject' => 'border border-red-200 text-red-600 dark:text-red-400',
        'cancel' => 'border border-red-200 text-red-600 dark:text-red-400',
    ];
@endphp
<form method="POST"
    action="{{ route('projects.smo.posts.workflow', [$project, $post]) }}"
    data-smo-workflow-form class="space-y-1">
    @csrf
    @method('PATCH')
    <input type="hidden" name="workflow_version" value="{{ (int) $post->workflow_version }}">
    <input type="hidden" name="action" value="">
    
    <div class="flex flex-col gap-1">
        @foreach ($actions as $action)
            <button
                type="button"
                data-workflow-action="{{ $action }}"
                class="w-full rounded-md px-3 py-2 text-left text-sm font-medium transition hover:bg-bgray-100 disabled:cursor-not-allowed disabled:opacity-50 dark:hover:bg-darkblack-500
                    {{ in_array($action, ['reject', 'cancel'], true)
                        ? 'text-red-600 dark:text-red-400'
                        : (in_array($action, ['submit', 'approve', 'publish'], true)
                            ? 'text-success-400'
                            : 'text-bgray-700 dark:text-white') }}">

                {{ $action === 'submit' && in_array($post->statusCode(), ['changes_requested', 'rejected'], true)
                    ? 'Resubmit for Approval'
                    : \App\Services\ProjectSmoWorkflowService::ACTIONS[$action][0] }}

            </button>
        @endforeach
    </div>

    {{-- Reason-only confirmation for reject, request changes and cancel. --}}
    <div data-workflow-reason-panel class="hidden rounded-lg border border-bgray-200 bg-bgray-50 p-2.5 dark:border-darkblack-400 dark:bg-darkblack-500">
        <label for="smo-workflow-remarks-{{ $post->id }}" class="mb-1.5 block text-xs font-semibold text-bgray-700 dark:text-white">
            <span data-workflow-reason-label>Reason</span> <x-red-star />
        </label>
        <textarea id="smo-workflow-remarks-{{ $post->id }}" name="remarks" rows="3" maxlength="2000"
            class="w-full resize-y rounded-lg border border-bgray-300 bg-white p-2 text-sm focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-white"
            placeholder="Enter the reason"></textarea>
        <div class="mt-2 flex flex-wrap items-center justify-end gap-2">
            <button type="button" data-workflow-dismiss
                class="rounded border border-bgray-300 px-2.5 py-1.5 text-xs font-semibold dark:border-darkblack-400">
                Back
            </button>
            <button type="submit" data-workflow-confirm
                class="rounded bg-success-300 px-2.5 py-1.5 text-xs font-semibold text-white">
                Confirm
            </button>
        </div>
    </div>
    <p data-workflow-error role="alert" class="hidden whitespace-pre-line text-xs text-red-600 dark:text-red-400"></p>
</form>
