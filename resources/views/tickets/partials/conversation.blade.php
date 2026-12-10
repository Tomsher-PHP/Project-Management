<div class="rounded-lg border border-bgray-200 bg-white p-6 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
    <h2 class="mb-4 text-base font-semibold text-bgray-900 dark:text-white">Conversation History</h2>

    @if ($messages->isEmpty())
        <p class="text-sm text-bgray-600 dark:text-bgray-300">No conversation messages yet.</p>
    @else
        <div class="max-h-[600px] space-y-4 overflow-y-auto pr-1" data-ticket-conversation-scroll>
            @foreach ($messages as $message)
                @include('tickets.partials.conversation-message', ['message' => $message])
            @endforeach
        </div>

        @if ($messages->hasPages())
            <div class="mt-4 border-t border-bgray-200 pt-4 dark:border-darkblack-400">
                {{ $messages->links() }}
            </div>
        @endif
    @endif
</div>
