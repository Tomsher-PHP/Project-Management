@php
    $ticketStatusColor = $ticket['status']['color'] ?? '#6B7280';
    $ticketStatusName = $ticket['status']['name'] ?? '—';
    $statusOptions = $ticket['status_options'] ?? [];
    $canChangeStatus = ($ticket['can_manage_status'] ?? false) && !empty($statusOptions);
@endphp

<div class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-lg border border-bgray-200 bg-white px-6 py-4 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
    <div class="flex min-w-0 flex-1 items-start gap-3">
        <div class="shrink-0 pt-0.5">
            <x-back-button :url="route('tickets.index')" />
        </div>

        <div class="min-w-0 flex-1">
            <span class="text-sm font-semibold text-bgray-600 dark:text-bgray-300">{{ $ticket['ticket_number'] }}</span>
            <h1 class="mt-0.5 text-lg font-bold text-bgray-900 dark:text-white">{{ $ticket['subject'] }}</h1>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <div class="flex items-center gap-2">
            @if ($canChangeStatus)
                <div class="relative min-w-[154px] shrink-0 sm:min-w-[172px]" data-ticket-header-dropdown>
                    <button type="button" class="relative flex h-9 w-full items-center justify-between gap-2 rounded-md px-3 text-xs font-semibold text-white shadow-sm transition duration-200" data-ticket-header-trigger style="border: 1px solid {{ $ticketStatusColor }}; background-color: {{ $ticketStatusColor }};">
                        <span class="flex min-w-0 items-center gap-1.5">
                            <span class="shrink-0 uppercase tracking-[0.12em] text-[10px]/none text-white/80">Status :</span>
                            <span class="truncate whitespace-nowrap">{{ $ticketStatusName }}</span>
                        </span>
                        <span class="shrink-0">
                            <svg width="18" height="18" viewBox="0 0 21 21" fill="none" xmlns="http://www.w3.org/2000/svg" class="text-white">
                                <path d="M5.58203 8.3186L10.582 13.3186L15.582 8.3186" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </span>
                    </button>
                    <div class="absolute right-0 top-11 z-20 hidden min-w-[200px] w-full overflow-hidden rounded-md border border-bgray-200 bg-white shadow-lg dark:border-darkblack-400 dark:bg-darkblack-500" data-ticket-header-menu>
                        <ul class="max-h-72 overflow-y-auto py-1">
                            @foreach ($statusOptions as $statusOption)
                                <li>
                                    <button type="button" class="flex w-full items-center justify-between px-4 py-2 text-left text-sm font-semibold text-bgray-900 transition hover:bg-bgray-100 dark:text-white hover:dark:bg-darkblack-600" data-ticket-header-status-option data-status-id="{{ $statusOption['id'] }}" data-status-name="{{ $statusOption['name'] }}" data-status-type="{{ $statusOption['type'] ?? '' }}" data-requires-reason="{{ $statusOption['requires_reason'] ? '1' : '0' }}" data-requires-confirmation="{{ $statusOption['requires_confirmation'] ? '1' : '0' }}" data-confirmation-message="{{ $statusOption['confirmation_message'] ?? '' }}">
                                        <span class="flex items-center gap-2">
                                            <span class="inline-flex h-3 w-3 shrink-0 rounded-md" style="background-color: {{ $statusOption['color'] }}"></span>
                                            <span>{{ $statusOption['name'] }}</span>
                                        </span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @else
                <span class="inline-flex h-9 items-center gap-1.5 whitespace-nowrap rounded-md px-3 text-xs font-semibold text-white" style="border: 1px solid {{ $ticketStatusColor }}; background-color: {{ $ticketStatusColor }};">
                    <span class="uppercase tracking-[0.12em] text-[10px]/none text-white/80">Status :</span>
                    <span>{{ $ticketStatusName }}</span>
                </span>
            @endif
        </div>

        @if ($ticket['can_edit'])
            <x-edit-button action="javascript:void(0)" data-ticket-edit-trigger="{{ $ticket['id'] }}" title="Edit ticket" aria-label="Edit ticket" />
        @endif
    </div>
</div>
