<div class="fixed inset-0 z-[80] hidden overflow-y-auto" data-ticket-modal aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="ticket-modal-title">
    <div class="fixed inset-0 bg-gray-500/70 dark:bg-bgray-900/70" data-ticket-modal-close></div>

    <div class="relative flex min-h-full items-center justify-center p-4 sm:p-6">
        <div class="relative z-10 hidden w-full max-w-4xl rounded-xl bg-white px-8 py-7 text-center shadow-xl dark:bg-darkblack-600" data-ticket-modal-loading>
            <p class="text-sm font-medium text-bgray-800 dark:text-bgray-300">Loading ticket form...</p>
        </div>

        <div class="relative z-10 hidden w-full max-w-4xl" data-ticket-modal-content>
            @include('tickets.partials._form')
        </div>
    </div>
</div>
