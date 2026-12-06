@extends('customer-portal.layouts.app')

@section('title', 'Notifications')

@section('breadcrumbs')
    <div class="flex items-center gap-2 text-xs text-bgray-600 dark:text-bgray-300">
        <a href="{{ route('customer.dashboard') }}" class="hover:text-success-400">Dashboard</a>
        <span>/</span>
        <span class="font-semibold text-bgray-900 dark:text-white">Notifications</span>
    </div>
@endsection

@section('content')
    @php
        $timezone = $globalTimezone ?? config('app.timezone', 'UTC');
        $dateFormat = $globalDateFormat ?? 'M d, Y';
        $timeFormat = $globalTimeFormat ?? 'h:i A';

        $emptyMessages = [
            'all' => 'No notifications available.',
            'unread' => 'No unread notifications.',
            'read' => 'No read notifications.',
        ];
    @endphp

    <div
        class="space-y-6"
        data-cp-notifications-list-page
        data-active-filter="{{ $filter }}"
        data-first-page-url="{{ route('customer.notifications.index', array_filter(['filter' => $filter !== 'all' ? $filter : null])) }}"
    >
        <!-- Header & Actions -->
        <div class="flex flex-col gap-4 rounded-xl border border-bgray-200 bg-white p-5 dark:border-darkblack-400 dark:bg-darkblack-600 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold text-bgray-900 dark:text-white">Notifications</h1>
                <p class="mt-1 text-sm text-bgray-600 dark:text-bgray-300">
                    Stay updated on your projects and support tickets.
                </p>
            </div>

            <button
                type="button"
                data-cp-notification-mark-all
                class="inline-flex items-center justify-center rounded-lg border border-success-300 bg-success-50 px-4 py-2 text-xs font-semibold text-success-400 transition hover:bg-success-300 hover:text-white disabled:cursor-not-allowed disabled:opacity-50 dark:border-success-400/40 dark:bg-darkblack-500 dark:text-success-300 {{ $unreadCount > 0 ? '' : 'hidden' }}"
            >
                Mark all as read
            </button>
        </div>

        <!-- Filter Tabs -->
        <div class="flex flex-wrap items-center gap-2 border-b border-bgray-200 pb-3 dark:border-darkblack-400">
            @foreach (['all' => 'All', 'unread' => 'Unread', 'read' => 'Read'] as $key => $label)
                @php
                    $isActive = $filter === $key;
                    $tabUrl = $key === 'all'
                        ? route('customer.notifications.index')
                        : route('customer.notifications.index', ['filter' => $key]);
                @endphp
                <a
                    href="{{ $tabUrl }}"
                    class="rounded-lg px-4 py-2 text-xs font-semibold transition {{ $isActive ? 'bg-success-300 text-white' : 'bg-white text-bgray-700 hover:bg-bgray-50 dark:bg-darkblack-600 dark:text-bgray-300 dark:hover:bg-darkblack-500' }}"
                >
                    {{ $label }}
                    @if ($key === 'unread')
                        <span
                            data-cp-notification-tab-unread
                            class="ml-1.5 rounded-full bg-white/20 px-1.5 py-0.5 text-[10px] {{ $unreadCount > 0 ? '' : 'hidden' }}"
                        >
                            {{ $unreadCount > 99 ? '99+' : $unreadCount }}
                        </span>
                    @endif
                </a>
            @endforeach
        </div>

        <!-- Notification List -->
        <div
            data-cp-notifications-page-items
            class="space-y-3"
        >
            @forelse ($notifications as $notification)
                @php
                    $isUnread = $notification->read_at === null;
                    $isTicket = str_starts_with((string) $notification->type, 'ticket.');
                    $formattedTime = $notification->created_at
                        ? $notification->created_at->copy()->timezone($timezone)->format($dateFormat . ', ' . $timeFormat)
                        : '';
                    $referenceLabel = null;
                    if ($notification->reference instanceof \App\Models\Ticket) {
                        $referenceLabel = 'Ticket: ' . $notification->reference->ticket_number;
                    } elseif ($notification->reference instanceof \App\Models\Project) {
                        $referenceLabel = 'Project: ' . $notification->reference->project_code;
                    }
                @endphp

                <div
                    data-cp-notification-item
                    data-notification-id="{{ $notification->id }}"
                    data-is-read="{{ $isUnread ? '0' : '1' }}"
                    class="flex flex-col gap-4 rounded-xl border p-4 transition sm:flex-row sm:items-start sm:justify-between {{ $isUnread ? 'border-success-300/60 bg-success-50/40 dark:border-success-400/30 dark:bg-darkblack-500' : 'border-bgray-200 bg-white dark:border-darkblack-400 dark:bg-darkblack-600' }}"
                >
                    <div class="flex min-w-0 flex-1 items-start gap-3">
                        <div class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $isTicket ? 'bg-blue-50 text-blue-500 dark:bg-darkblack-400 dark:text-blue-400' : 'bg-success-50 text-success-400 dark:bg-darkblack-400 dark:text-success-300' }}">
                            @if ($isTicket)
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 8h10M7 12h6m-8 8l4-4h10a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            @else
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 7a2 2 0 012-2h5l2 2h7a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z" />
                                </svg>
                            @endif
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-sm font-bold text-bgray-900 dark:text-white">
                                    {{ $notification->title }}
                                </h2>
                                <span
                                    data-cp-notification-status-badge
                                    class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $isUnread ? 'bg-success-300 text-white' : 'bg-bgray-100 text-bgray-600 dark:bg-darkblack-400 dark:text-bgray-300' }}"
                                >
                                    {{ $isUnread ? 'Unread' : 'Read' }}
                                </span>
                                @if ($referenceLabel)
                                    <span class="rounded-md bg-bgray-100 px-2 py-0.5 text-[11px] font-medium text-bgray-700 dark:bg-darkblack-400 dark:text-bgray-300">
                                        {{ $referenceLabel }}
                                    </span>
                                @endif
                            </div>

                            <p class="mt-1 text-sm text-bgray-700 dark:text-bgray-300">
                                {{ $notification->message }}
                            </p>

                            <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-bgray-500 dark:text-bgray-400">
                                @if ($formattedTime)
                                    <span>{{ $formattedTime }}</span>
                                    <span>&bull;</span>
                                @endif
                                <span>{{ $notification->created_at?->diffForHumans() }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-2 sm:justify-end">
                        @if ($isUnread)
                            <button
                                type="button"
                                data-cp-notification-mark-single
                                data-notification-id="{{ $notification->id }}"
                                class="rounded-lg border border-bgray-300 bg-white px-3 py-1.5 text-xs font-semibold text-bgray-800 transition hover:border-success-300 hover:text-success-400 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-200 dark:hover:border-success-300"
                            >
                                Mark as read
                            </button>
                        @endif

                        @if ($notification->safe_action_url)
                            <button
                                type="button"
                                data-cp-notification-open
                                data-notification-id="{{ $notification->id }}"
                                class="rounded-lg bg-success-300 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-success-400"
                            >
                                View
                            </button>
                        @endif
                    </div>
                </div>
            @empty
                <div
                    data-cp-notifications-page-empty
                    class="rounded-xl border border-dashed border-bgray-300 bg-white px-6 py-12 text-center text-sm text-bgray-600 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-300"
                >
                    {{ $emptyMessages[$filter] ?? $emptyMessages['all'] }}
                </div>
            @endforelse
        </div>

        @if ($notifications->total() > 0)
            <div data-cp-notifications-pagination>
                <x-pagination :paginator="$notifications" :per-page="$perPage" />
            </div>
        @endif
    </div>
@endsection
