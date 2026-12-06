@props([
    'notifications' => collect(),
    'unreadCount' => 0,
    'isMobile' => false,
])

@php
    $dropdownWidthClass = $isMobile
        ? 'right-0 top-[56px] w-[calc(100vw-1rem)] max-w-[360px]'
        : 'right-0 top-[56px] w-[360px] max-w-[calc(100vw-2rem)]';
@endphp

<div class="notification-wrapper">
    <div data-cp-notification-outside class="fixed left-0 top-0 z-30 hidden h-full w-full"></div>

    <div
        data-cp-notification-box
        style="filter: drop-shadow(12px 12px 40px rgba(0, 0, 0, 0.12));"
        class="absolute {{ $dropdownWidthClass }} z-40 hidden overflow-hidden rounded-xl border border-bgray-200 bg-white dark:border-darkblack-400 dark:bg-darkblack-600"
    >
        <!-- Header -->
        <div class="flex items-center justify-between border-b border-bgray-200 px-4 py-3 dark:border-darkblack-400">
            <div class="flex items-center gap-2">
                <h4 class="text-sm font-bold text-bgray-900 dark:text-white">Notifications</h4>
                <span
                    data-cp-notification-dropdown-count
                    class="rounded-full bg-bgray-100 px-2 py-0.5 text-[11px] font-semibold text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-300 {{ $unreadCount > 0 ? '' : 'hidden' }}"
                >
                    {{ $unreadCount > 99 ? '99+' : $unreadCount }} unread
                </span>
            </div>

            <button
                type="button"
                data-cp-notification-mark-all
                class="text-xs font-semibold text-success-400 transition hover:text-success-500 hover:underline disabled:cursor-not-allowed disabled:opacity-50 {{ $unreadCount > 0 ? '' : 'hidden' }}"
            >
                Mark all as read
            </button>
        </div>

        <!-- Notification List -->
        <ul
            data-cp-notification-list
            class="max-h-[340px] divide-y divide-bgray-100 overflow-y-auto dark:divide-darkblack-500"
        >
            @forelse ($notifications as $notification)
                @php
                    $isUnread = $notification->read_at === null;
                    $isTicket = str_starts_with((string) $notification->type, 'ticket.');
                @endphp
                <li
                    data-cp-notification-dropdown-item
                    data-notification-id="{{ $notification->id }}"
                    data-is-read="{{ $isUnread ? '0' : '1' }}"
                    data-has-action="{{ $notification->safe_action_url ? '1' : '0' }}"
                >
                    <button
                        type="button"
                        data-cp-notification-item-trigger
                        data-notification-id="{{ $notification->id }}"
                        class="flex w-full items-start gap-3 px-4 py-3 text-left transition hover:bg-bgray-50 dark:hover:bg-darkblack-500 {{ $isUnread ? 'bg-success-50/40 dark:bg-darkblack-500/70' : '' }}"
                    >
                        <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg {{ $isTicket ? 'bg-blue-50 text-blue-500 dark:bg-darkblack-400 dark:text-blue-400' : 'bg-success-50 text-success-400 dark:bg-darkblack-400 dark:text-success-300' }}">
                            @if ($isTicket)
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 8h10M7 12h6m-8 8l4-4h10a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            @else
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 7a2 2 0 012-2h5l2 2h7a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z" />
                                </svg>
                            @endif
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <p class="truncate text-xs font-semibold text-bgray-900 dark:text-white">
                                    {{ $notification->title }}
                                </p>
                                @if ($isUnread)
                                    <span data-cp-notification-unread-dot class="mt-1 h-2 w-2 shrink-0 rounded-full bg-success-300" aria-label="Unread"></span>
                                @endif
                            </div>
                            <p class="mt-0.5 line-clamp-2 text-xs text-bgray-700 dark:text-bgray-300">
                                {{ $notification->message }}
                            </p>
                            <p class="mt-1 text-[11px] text-bgray-500 dark:text-bgray-400">
                                {{ $notification->created_at?->diffForHumans() }}
                            </p>
                        </div>
                    </button>
                </li>
            @empty
                <li data-cp-notification-empty class="px-4 py-8 text-center text-xs text-bgray-600 dark:text-bgray-300">
                    You're all caught up.
                </li>
            @endforelse
        </ul>

        <!-- Footer -->
        <div class="border-t border-bgray-200 bg-bgray-50 px-4 py-2.5 text-center dark:border-darkblack-400 dark:bg-darkblack-500">
            <a
                href="{{ route('customer.notifications.index') }}"
                class="text-xs font-semibold text-success-400 transition hover:text-success-500 hover:underline"
            >
                View all notifications
            </a>
        </div>
    </div>
</div>
