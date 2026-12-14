<div
    id="task-activity-modal"
    class="fixed inset-0 z-[70] hidden items-center justify-center overflow-y-auto px-4 py-6"
    role="dialog"
    aria-modal="true"
    aria-label="Task Activity"
>
    {{-- Modal Overlay --}}
    <div
        data-task-activity-overlay
        class="fixed inset-0 bg-gray-500 opacity-75 dark:bg-bgray-900 dark:opacity-60"
    ></div>

    {{-- Modal Container --}}
    <div
        class="relative z-10 flex min-h-[420px] max-h-[85vh] w-full max-w-4xl flex-col overflow-hidden rounded-[8px] bg-white shadow-2xl dark:border dark:border-darkblack-400 dark:bg-darkblack-600"
    >
        <div
            id="task-activity-modal-content"
            class="flex min-h-0 flex-1 flex-col overflow-hidden"
        ></div>
    </div>
</div>
