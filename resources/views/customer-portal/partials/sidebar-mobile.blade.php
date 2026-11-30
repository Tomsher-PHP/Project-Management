@php
    $isDashboardActive = request()->routeIs('customer.dashboard');
    $isProjectsActive = request()->routeIs('customer.projects.*');
    $isTicketsActive = request()->routeIs('customer.tickets.*');
    $unreadTicketsCount = (int) ($cpUnreadTicketsCount ?? 0);
    $sidebarItemActiveClass = 'text-success-400 dark:text-success-300';
    $sidebarItemInactiveClass = 'text-bgray-900 dark:text-white';
@endphp

<aside class="relative hidden w-[96px] border-r border-bgray-200 bg-white dark:border-darkblack-500 dark:bg-black sm:block">
    <div class="sidebar-wrapper-collapse relative top-0 z-30 w-full">
        <div class="sidebar-header sticky top-0 z-20 flex h-[84px] w-full items-center justify-center border-b border-r border-bgray-200 bg-white dark:border-darkblack-500 dark:bg-darkblack-600">
            <a href="{{ route('customer.dashboard') }}">
                <img src="{{ asset(config('assets.icons.logo_short')) }}" class="block h-8 w-auto dark:hidden" alt="{{ config('app.name', 'Project Management') }}" />
                <img src="{{ asset(config('assets.icons.logo_short')) }}" class="hidden h-8 w-auto dark:block" alt="{{ config('app.name', 'Project Management') }}" />
            </a>
        </div>
        <div class="sidebar-body w-full pt-[14px]">
            <div class="flex flex-col items-center">
                <div class="nav-wrapper mb-[36px]">
                    <div class="item-wrapper mb-5">
                        <ul class="mt-2.5 flex flex-col items-center justify-center">
                            <li class="item px-[43px] py-[11px] {{ $isDashboardActive ? $sidebarItemActiveClass : $sidebarItemInactiveClass }}">
                                <a href="{{ route('customer.dashboard') }}" title="Dashboard">
                                    <span class="item-ico">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M3 9.75L12 3l9 6.75V21a1 1 0 01-1 1H4a1 1 0 01-1-1V9.75z" />
                                            <path d="M9 22V12h6v10" />
                                        </svg>
                                    </span>
                                </a>
                            </li>
                            <li class="item px-[43px] py-[11px] {{ $isProjectsActive ? $sidebarItemActiveClass : $sidebarItemInactiveClass }}">
                                <a href="{{ route('customer.projects.index') }}" title="Projects">
                                    <span class="item-ico">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z" />
                                        </svg>
                                    </span>
                                </a>
                            </li>
                            <li class="item relative px-[43px] py-[11px] {{ $isTicketsActive ? $sidebarItemActiveClass : $sidebarItemInactiveClass }}">
                                <a href="{{ route('customer.tickets.index') }}" title="Tickets" class="relative inline-flex">
                                    <span class="item-ico">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" />
                                        </svg>
                                    </span>
                                    <span data-cp-sidebar-unread-badge class="absolute -right-2.5 -top-2 inline-flex min-w-[18px] items-center justify-center rounded-full bg-success-300 px-1 py-0.5 text-[10px] font-semibold leading-none text-white {{ $unreadTicketsCount > 0 ? '' : 'hidden' }}">
                                        {{ $unreadTicketsCount }}
                                    </span>
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</aside>
