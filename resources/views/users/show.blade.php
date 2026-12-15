@extends('layouts.master')
@section('page-content')
    <!-- layout start -->
    <div x-data="{ openEdit: false }" x-on:close-edit-modal.window="openEdit = false" x-cloak>
        @if ($currentLeaveBalances->isNotEmpty())
            @php
                $leavePeriodFrom = $currentLeaveBalances->min('valid_from');
                $leavePeriodTo = $currentLeaveBalances->max('valid_to');
            @endphp
            <div class="mb-6">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-bgray-700 dark:text-bgray-300">
                        Leave Summary
                    </h3>
                    @if ($leavePeriodFrom && $leavePeriodTo)
                        <span class="text-xs font-medium text-bgray-800 dark:text-bgray-300">
                            Allocated Period: {{ $leavePeriodFrom->format($globalDateFormat) }} - {{ $leavePeriodTo->format($globalDateFormat) }}
                        </span>
                    @endif
                </div>

                <div class="flex flex-nowrap gap-3 overflow-x-auto pb-1">
                    @foreach ($currentLeaveBalances as $balance)
                        @php
                            $leaveType = $balance->leaveType;
                            $titleColor = $leaveType?->color ?: null;
                            $formatLeaveCount = static fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
                            $remainingCount = $formatLeaveCount($balance->effective_remaining_balance ?? $balance->current_balance);
                            $usedCount = $formatLeaveCount($balance->used_balance);
                            $pendingCount = $formatLeaveCount($balance->pending_period_days ?? 0);
                            $monthlyEntitlement = (float) $balance->monthly_entitlement;
                            $monthlyEntitlementCount = $formatLeaveCount($monthlyEntitlement);
                            $monthlyRemainingCount = $formatLeaveCount($balance->monthly_remaining_balance ?? 0);
                        @endphp
                        <div class="min-w-[200px] flex-1 rounded-xl border border-bgray-200 bg-white p-3.5 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
                            <div class="flex items-start justify-between gap-2">
                                <h4 class="truncate text-sm font-bold text-bgray-900 dark:text-white" @if ($titleColor) style="color: {{ $titleColor }};" @endif title="{{ $leaveType?->name ?? '-' }}">
                                    {{ $leaveType?->name ?? '-' }}
                                </h4>
                                @if ($leaveType)
                                    <span class="shrink-0 text-[11px] font-medium {{ $leaveType->is_paid ? 'text-success-300 dark:text-success-300' : 'text-error-300 dark:text-error-300' }}">
                                        {{ $leaveType->is_paid ? 'Paid' : 'Unpaid' }}
                                    </span>
                                @endif
                            </div>

                            <div class="mt-3 flex items-baseline justify-between gap-2">
                                <div>
                                    <span class="text-2xl font-bold text-bgray-900 dark:text-white">
                                        {{ $remainingCount }}
                                    </span>
                                    <span class="ml-1 text-xs font-medium text-bgray-700 dark:text-bgray-300">
                                        remaining
                                    </span>
                                </div>
                                <div class="text-right text-xs text-bgray-700 dark:text-bgray-300">
                                    <span>Used: {{ $usedCount }}</span>
                                    @if ((float) ($balance->pending_period_days ?? 0) > 0)
                                        <span class="ml-1.5 text-warning-300 dark:text-warning-300">Pending: {{ $pendingCount }}</span>
                                    @endif
                                </div>
                            </div>

                            <div class="mt-2 border-t border-bgray-100 pt-2 text-[11px] text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
                                @if ($monthlyEntitlement > 0)
                                    <div class="flex items-center justify-between gap-2">
                                        <span>Monthly Eligible: {{ $monthlyEntitlementCount }}</span>
                                        <span class="font-semibold text-bgray-900 dark:text-white">
                                            Remaining: {{ $monthlyRemainingCount }}
                                        </span>
                                    </div>
                                @else
                                    <span>Monthly: 0</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 rounded-xl border border-bgray-200 bg-white shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600 xl:grid-cols-12">
            <!-- Sidebar -->
            <aside class="col-span-3 border-r border-bgray-200 dark:border-darkblack-400 xl:sticky xl:top-20 xl:self-start xl:max-h-[calc(100vh-6rem)] xl:overflow-y-auto">
                <!-- Sidebar Tabs -->

                <div class="px-4 py-6">
                    <!-- TOP ACTIONS -->
                    <div class="flex items-center justify-between mb-4">
                        <!-- BACK BUTTON -->
                        <x-back-button />

                        <!-- EDIT BUTTON (opens modal) -->
                        <x-modal-button @click="openEdit = true" />
                    </div>
                    <!-- user profile -->
                    <div class="col-span-12 xl:col-span-4">
                        <div class="rounded-xl p-6 text-center">
                            <x-user-avatar :user="$user" size="3xl" shape="square-md" class="mx-auto mb-4 !h-32 !w-32" />
                            <h4 class="col-span-full text-xl font-bold text-gray-800 mb-1 dark:border-darkblack-400 dark:text-white">
                                {{ $user->name }}
                            </h4>
                            <p class="text-gray-500 dark:text-white">
                                {{ $user->details?->designation?->name ?? '' }}
                            </p>
                        </div>
                    </div>
                    <!-- overview -->
                    <div class="tab active flex gap-x-4 rounded-lg p-4 transition-all" data-tab="overViewTab">
                        <div class="tab-icon inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-bgray-100 transition-all dark:bg-darkblack-500">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <ellipse cx="12" cy="17.5" rx="7" ry="3.5" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" />
                                <circle cx="12" cy="7" r="4" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" />
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-base font-bold text-bgray-900 dark:text-white">
                                Overview
                            </h4>
                            <p class="mt-0.5 text-sm font-medium text-bgray-700 dark:text-bgray-300">
                                Summary of user profile and organizational details
                            </p>
                        </div>
                    </div>
                    <!-- notifications -->
                    <div class="tab flex gap-x-4 rounded-lg p-4 transition-all" data-tab="notificationTab">
                        <div class="tab-icon inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-bgray-100 transition-all">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M11.0717 4.06949C8.26334 4.49348 6.01734 6.81294 5.67964 9.79403L5.33476 12.8385C5.24906 13.595 4.94246 14.3069 4.45549 14.88C3.42209 16.0964 4.26081 18 5.83014 18H18.1699C19.7392 18 20.5779 16.0964 19.5445 14.88C19.0575 14.3069 18.7509 13.595 18.6652 12.8385L18.4373 10.8267M15 20C14.5633 21.1652 13.385 22 12 22C10.615 22 9.43668 21.1652 9 20M20 5C20 6.65685 18.6569 8 17 8C15.3431 8 14 6.65685 14 5C14 3.34315 15.3431 2 17 2C18.6569 2 20 3.34315 20 5Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-base font-bold text-bgray-900 dark:text-white">
                                Notification manager
                            </h4>
                            <p class="mt-0.5 text-sm font-medium text-bgray-700 dark:text-bgray-300">
                                Manage user notifications and project-related alerts
                            </p>
                        </div>
                    </div>
                    <!-- general settings -->
                    <div data-tab="generalSettingsTab" class="tab group flex gap-x-4 rounded-lg p-4 transition-all">
                        <div class="tab-icon inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-bgray-100 transition-all">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M2 6H6M2 12H6M2 18H6M18 6L10 6M14 10L10 10M8 22H18C20.2091 22 22 20.2091 22 18V6C22 3.79086 20.2091 2 18 2H8C5.79086 2 4 3.79086 4 6V18C4 20.2091 5.79086 22 8 22Z" stroke-width="1.5" stroke-linecap="round" stroke="currentColor" />
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-base font-bold text-bgray-900 dark:text-white">
                                General Settings
                            </h4>
                            <p class="mt-0.5 text-sm font-medium text-bgray-700 dark:text-bgray-300">
                                Configure user preferences and account settings
                            </p>
                        </div>
                    </div>
                    <!-- change password -->
                    <div data-tab="changePasswordTab" class="tab group flex gap-x-4 rounded-lg p-4 transition-all">
                        <div class="tab-icon inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-bgray-100 transition-all">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M15 12H18M18 12C18 13.6569 16.6569 15 15 15H9C7.34315 15 6 13.6569 6 12V6C6 4.34315 7.34315 3 9 3H15C16.6569 3 18 4.34315 18 6V12Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-base font-bold text-bgray-900 dark:text-white">
                                Change Password
                            </h4>
                            <p class="mt-0.5 text-sm font-medium text-bgray-700 dark:text-bgray-300">
                                Update your account password
                            </p>
                        </div>
                    </div>
                    <!-- Shift Calendar Tab -->
                    <div data-tab="shiftCalendarTab" class="tab group flex gap-x-4 rounded-lg p-4 transition-all">
                        <div class="tab-icon inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-bgray-100 transition-all">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <rect x="3" y="4" width="18" height="18" rx="2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                <path d="M16 2V6M8 2V6M3 10H21" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-base font-bold text-bgray-900 dark:text-white">
                                Shift Calendar
                            </h4>
                            <p class="mt-0.5 text-sm font-medium text-bgray-700 dark:text-bgray-300">
                                View monthly shift schedule and assignments
                            </p>
                        </div>
                    </div>
                    <!-- KPI -->
                    <div data-tab="kpiTab" class="tab group flex gap-x-4 rounded-lg p-4 transition-all">
                        <div class="tab-icon inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-bgray-100 transition-all">
                            <!-- Icon -->
                            <svg width="24" height="24" fill="none" viewBox="0 0 24 24">
                                <path d="M4 19V10M10 19V5M16 19V13M22 19V3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-base font-bold text-bgray-900 dark:text-white">
                                KPI
                            </h4>
                            <p class="mt-0.5 text-sm font-medium text-bgray-700 dark:text-bgray-300">
                                Track performance and KPI metrics
                            </p>
                        </div>
                    </div>
                </div>

                @php
                    $profile = $user->profileCompletion();
                @endphp
                <!-- Progressbar -->
                <div class="px-8 pb-6">
                    <div class="rounded-xl bg-bgray-200 p-7 dark:bg-darkblack-500">
                        <div class="flex flex-row items-center space-x-3 md:flex-col md:space-x-0 2xl:flex-row 2xl:space-x-3">
                            <div class="progess-bar mb-0 flex justify-center md:mb-[13px] xl:mb-0">
                                <div class="bonus-per relative">
                                    <div class="bonus-outer">
                                        <div class="bonus-inner">
                                            <div class="number">
                                                <span class="text-sm font-medium text-bgray-900">{{ $profile['percentage'] }}%</span>
                                            </div>
                                        </div>
                                    </div>
                                    <svg xmlns="http://www.w3.org/2000/svg" width="80px" height="80px">
                                        @php
                                            $percentage = $profile['percentage'];
                                            $circumference = 2 * 3.1416 * 35; // r = 35
                                            $offset = $circumference - ($circumference * $percentage) / 100;
                                        @endphp

                                        <circle style="stroke-dashoffset: {{ $offset }};" cx="40" cy="40" r="35" stroke-linecap="round" />
                                    </svg>
                                </div>
                            </div>
                            <div class="flex flex-col items-start md:items-center xl:items-start">
                                <h4 class="text-base font-bold text-bgray-900 dark:text-white">
                                    Complete profile
                                </h4>
                                <span class="text-xs font-medium text-bgray-700 dark:text-darkblack-300">
                                    Complete your profile for accurate project allocation
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </aside>
            <!--Tab Content -->
            <div class="tab-content col-span-9 px-10 py-8">
                @include('users.partials.show-tabs.overview')
                @include('users.partials.show-tabs.notifications')
                @include('users.partials.show-tabs.general-settings')
                @include('users.partials.show-tabs.change-password')
                @include('users.partials.show-tabs.shift-calendar')
                @include('users.partials.show-tabs.kpi')
            </div>
        </div>

        <!-- edit user modal form -->
        @include('users.edit-user-modal', ['user' => $user])
    </div>

    @if ($errors->any())
        <script>
            localStorage.setItem('activeTab', 'overViewTab');
        </script>
    @endif
@endsection

@push('scripts')
    @vite('resources/js/modules/users/user-notification-settings.js')
    @vite('resources/js/modules/users/general-settings.js')
    @vite('resources/js/modules/users/change-password.js')
    @vite('resources/js/modules/users/user-shift.js')
    @vite('resources/js/modules/users/user-edit.js')
    @vite('resources/js/modules/users/user-edit-modal.js')
@endpush
