@php
    $activeGroup = $filters['summary_group'] ?? null;
    $cards = [
        ['key' => 'total', 'label' => 'Total Tickets', 'count' => $summary['total'] ?? 0],
        ['key' => \App\Models\TicketStatus::TYPE_OPEN, 'label' => 'Open', 'count' => $summary[\App\Models\TicketStatus::TYPE_OPEN] ?? 0],
        ['key' => \App\Models\TicketStatus::TYPE_IN_PROGRESS, 'label' => 'In Progress', 'count' => $summary[\App\Models\TicketStatus::TYPE_IN_PROGRESS] ?? 0],
        ['key' => \App\Models\TicketStatus::TYPE_AWAITING_CUSTOMER, 'label' => 'Awaiting Customer', 'count' => $summary[\App\Models\TicketStatus::TYPE_AWAITING_CUSTOMER] ?? 0],
        ['key' => \App\Models\TicketStatus::TYPE_ON_HOLD, 'label' => 'On Hold', 'count' => $summary[\App\Models\TicketStatus::TYPE_ON_HOLD] ?? 0],
        ['key' => \App\Models\TicketStatus::TYPE_RESOLVED, 'label' => 'Resolved', 'count' => $summary[\App\Models\TicketStatus::TYPE_RESOLVED] ?? 0],
        ['key' => \App\Models\TicketStatus::TYPE_CLOSED, 'label' => 'Closed', 'count' => $summary[\App\Models\TicketStatus::TYPE_CLOSED] ?? 0],
        ['key' => \App\Models\TicketStatus::TYPE_CANCELLED, 'label' => 'Cancelled', 'count' => $summary[\App\Models\TicketStatus::TYPE_CANCELLED] ?? 0],
    ];
@endphp

<div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
    @foreach ($cards as $card)
        @php
            $isActive = ($card['key'] === 'total' && empty($activeGroup)) || ($activeGroup === $card['key']);
        @endphp
        <button
            type="button"
            data-ticket-summary-card="{{ $card['key'] }}"
            class="flex flex-col items-start rounded-lg border px-3.5 py-2.5 text-left transition {{ $isActive ? 'border-success-300 bg-white ring-1 ring-success-300 dark:border-success-300 dark:bg-darkblack-600' : 'border-bgray-200 bg-white hover:border-bgray-300 dark:border-darkblack-400 dark:bg-darkblack-600 dark:hover:border-bgray-500' }}"
        >
            <span class="text-xs font-medium text-bgray-600 dark:text-bgray-300">{{ $card['label'] }}</span>
            <span class="mt-1 text-lg font-bold text-bgray-900 dark:text-white">{{ $card['count'] }}</span>
        </button>
    @endforeach
</div>
