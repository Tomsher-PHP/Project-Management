@php
    $isSystemStatus = isset($ticketStatus) && $ticketStatus->is_system;
    $isCurrentDefault = isset($ticketStatus) && $ticketStatus->is_default;
    $selectedType = old('type', $ticketStatus->type ?? \App\Models\TicketStatus::TYPE_OPEN);
    $isTypeLocked = $isSystemStatus || $isCurrentDefault;
    $isNonOpenType = $selectedType !== \App\Models\TicketStatus::TYPE_OPEN;
@endphp

<div>
    <label for="ticket_status_name" class="mb-2.5 block text-left text-sm font-medium text-bgray-700 dark:text-bgray-300">
        Name <x-red-star />
    </label>
    <input type="text"
        id="ticket_status_name"
        name="name"
        value="{{ old('name', $ticketStatus->name ?? '') }}"
        class="w-full rounded-lg border border-bgray-300 p-2 text-bgray-900 focus:border focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300">
</div>

<div>
    <label for="ticket_status_type" class="mb-2.5 flex items-center gap-1.5 text-left text-sm font-medium text-bgray-700 dark:text-bgray-300">
        <span>Type <x-red-star /></span>
        <span class="group relative inline-flex cursor-help">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-bgray-600 transition group-hover:text-success-300 dark:text-bgray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.852l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
            </svg>
            <span class="pointer-events-none absolute bottom-full right-0 z-20 mb-2 hidden w-64 rounded-lg bg-bgray-600 px-3 py-2.5 text-sm font-medium leading-6 text-white shadow-lg group-hover:block">
                Choose how this status behaves in the ticket lifecycle. System and default status types are locked.
            </span>
        </span>
    </label>
    <input type="hidden" name="type" value="{{ $selectedType }}" data-ticket-status-type-hidden @if (!$isTypeLocked) disabled @endif>
    <select name="type"
        id="ticket_status_type"
        data-sort="0"
        data-open-type="{{ \App\Models\TicketStatus::TYPE_OPEN }}"
        @disabled($isTypeLocked)
        class="tom-select-no-search w-full rounded-lg border border-bgray-300 p-2 text-bgray-800 focus:border focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300">
        @foreach ($types as $typeValue => $typeLabel)
            <option value="{{ $typeValue }}" @selected($selectedType === $typeValue)>{{ $typeLabel }}</option>
        @endforeach
    </select>
    <p data-type-helper class="mt-1 text-xs text-bgray-600 dark:text-bgray-300 {{ $isTypeLocked ? '' : 'hidden' }}">
        {{ $isSystemStatus ? 'System status types cannot be modified.' : 'The type of the current default status cannot be changed away from Open.' }}
    </p>
</div>

<div>
    <label for="ticket_status_color" class="mb-2.5 block text-left text-sm font-medium text-bgray-700 dark:text-bgray-300">
        Color
    </label>
    <input type="color"
        id="ticket_status_color"
        name="color"
        value="{{ old('color', $ticketStatus->color ?? '#3B82F6') }}"
        class="h-12 w-full rounded-lg border border-bgray-300 p-2 focus:border focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500">
</div>

<div>
    <label for="ticket_status_sort_order" class="mb-2.5 flex items-center gap-1.5 text-left text-sm font-medium text-bgray-700 dark:text-bgray-300">
        <span>Sort Order <x-red-star /></span>
        <span class="group relative inline-flex cursor-help">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-bgray-600 transition group-hover:text-success-300 dark:text-bgray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.852l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
            </svg>
            <span class="pointer-events-none absolute bottom-full right-0 z-20 mb-2 hidden w-56 rounded-lg bg-bgray-600 px-3 py-2.5 text-sm font-medium leading-6 text-white shadow-lg group-hover:block">
                Lower numbers appear earlier in ticket status lists and selection menus.
            </span>
        </span>
    </label>
    <input type="number"
        id="ticket_status_sort_order"
        name="sort_order"
        min="1"
        value="{{ old('sort_order', $ticketStatus->sort_order ?? $nextSortOrder ?? 1) }}"
        class="w-full rounded-lg border border-bgray-300 p-2 text-bgray-900 focus:border focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300">
</div>

<div class="flex flex-col justify-center gap-1.5 md:col-span-2">
    <input type="hidden" name="is_default" value="1" data-ticket-status-default-hidden @if (!$isCurrentDefault) disabled @endif>
    <label for="ticket_status_is_default" class="flex cursor-pointer items-center gap-2">
        <input type="checkbox"
            name="is_default"
            id="ticket_status_is_default"
            value="1"
            @checked(old('is_default', $isCurrentDefault))
            @disabled($isCurrentDefault || $isNonOpenType)
            class="h-5 w-5 cursor-pointer rounded border border-bgray-400 text-success-300 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:opacity-60 dark:border-darkblack-400 dark:bg-darkblack-600">
        <span class="flex items-center gap-1.5 text-sm font-semibold text-bgray-700 dark:text-bgray-300">
            <span>Set as Default</span>
            <span class="group relative inline-flex cursor-help">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-bgray-600 transition group-hover:text-success-300 dark:text-bgray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.852l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                </svg>
                <span class="pointer-events-none absolute bottom-full left-0 z-20 mb-2 hidden w-60 rounded-lg bg-bgray-600 px-3 py-2.5 text-sm font-medium leading-6 text-white shadow-lg group-hover:block">
                    Only active statuses with the Open type can be selected as the default ticket status.
                </span>
            </span>
        </span>
    </label>
    <p data-default-helper class="text-xs text-bgray-600 dark:text-bgray-300 {{ ($isCurrentDefault || $isNonOpenType) ? '' : 'hidden' }}">
        @if ($isCurrentDefault)
            The current default status cannot be unchecked directly. Select another active Open status as default first.
        @elseif ($isNonOpenType)
            Only statuses with the Open type can be selected as the default ticket status.
        @endif
    </p>
</div>
