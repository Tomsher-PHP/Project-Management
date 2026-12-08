@props([
    'notifications' => collect(),
    'unreadCount' => 0,
    'isMobile' => false,
])

@php
    $dropdownClass = $isMobile
        ? 'right-0 top-[56px] w-[calc(100vw-1rem)] max-w-[400px]'
        : 'right-0 top-[68px] w-[400px] max-w-[calc(100vw-2rem)]';
@endphp

<div class="notification-popup-wrapper">
    <div data-cp-notification-outside class="fixed left-0 top-0 z-30 hidden h-full w-full"></div>

    <div data-cp-notification-box style="filter: drop-shadow(12px 12px 40px rgba(0, 0, 0, 0.08));" class="absolute {{ $dropdownClass }} z-40 hidden rounded-lg bg-white dark:bg-darkblack-600">
        <div class="relative w-full pb-[68px] pt-[58px]">
            <!-- Header -->
            <div class="absolute left-0 top-0 flex h-[58px] w-full items-center justify-between px-6">
                <h3 class="text-xl font-bold text-bgray-900 dark:text-white">
                    Notifications
                </h3>
                <span data-cp-notification-dropdown-count class="rounded-full bg-bgray-100 px-2.5 py-0.5 text-xs font-semibold text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-300 {{ $unreadCount > 0 ? '' : 'hidden' }}">
                    {{ $unreadCount > 99 ? '99+' : $unreadCount }} unread
                </span>
            </div>

            <!-- Notification List -->
            <ul data-cp-notification-list class="scroll-style-1 h-[335px] w-full overflow-y-scroll">
                @forelse ($notifications as $notification)
                    @php
                        $isUnread = $notification->read_at === null;
                    @endphp
                    <li data-cp-notification-dropdown-item data-notification-id="{{ $notification->id }}" data-is-read="{{ $isUnread ? '0' : '1' }}" data-has-action="{{ $notification->safe_action_url ? '1' : '0' }}" class="border-b border-bgray-200 dark:border-darkblack-400">
                        <button type="button" data-cp-notification-item-trigger data-notification-id="{{ $notification->id }}" class="w-full py-4 pl-6 pr-[50px] text-left transition hover:bg-bgray-100 dark:hover:bg-darkblack-500 {{ $isUnread ? 'bg-success-50/40 dark:bg-darkblack-500/70' : '' }}">
                            <div class="noti-item">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="mb-1 text-sm font-medium text-bgray-600 dark:text-bgray-50">
                                        <strong class="text-bgray-900 dark:text-white">{{ $notification->title }}</strong>
                                        {{ $notification->message }}
                                    </p>
                                    @if ($isUnread)
                                        <span data-cp-notification-unread-dot class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-success-300" aria-label="Unread"></span>
                                    @endif
                                </div>
                                <span class="text-xs font-medium text-bgray-700 dark:text-bgray-300">
                                    {{ $notification->created_at?->diffForHumans() }}
                                </span>
                            </div>
                        </button>
                    </li>
                @empty
                    <li data-cp-notification-empty class="py-4 pl-6 text-sm text-bgray-700 dark:text-bgray-300">
                        No notifications
                    </li>
                @endforelse
            </ul>

            <!-- Footer -->
            <div class="absolute bottom-0 left-0 flex h-[68px] w-full items-center justify-between px-6">
                <div>
                    <button type="button" data-cp-notification-mark-all class="flex items-center space-x-2 disabled:cursor-not-allowed disabled:opacity-50 {{ $unreadCount > 0 ? '' : 'hidden' }}">
                        <span>
                            <svg width="22" height="12" viewBox="0 0 22 12" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M6 6L11 11L21 1M1 6L6 11M11 6L16 1" stroke="#0CAF60" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </span>
                        <span class="text-sm font-semibold text-success-300">
                            Mark all as read
                        </span>
                    </button>
                </div>
                <div>
                    <a href="{{ route('customer.notifications.index') }}" class="text-sm font-semibold text-bgray-600 transition-colors duration-200 hover:text-blue-600 dark:text-bgray-50">
                        View all
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
