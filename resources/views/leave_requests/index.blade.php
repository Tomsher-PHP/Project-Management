@extends('layouts.master')
@section('page-content')

    <!-- Page starts -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            @if (!$isPendingPage)
                @can('leave_request.create')
                    <x-button.create-button :href="route('leave-requests.create')" label="Apply Leave" />
                @endcan
            @endif
            <x-filters.button />
            <x-filters.list-search />
        </div>
    </div>

    @php
        // Employee filter
        $employeeFilterOptions = collect($employees ?? [])->map(function ($employee) {
            return (object) [
                'id' => (string) $employee->id,
                'name' => $employee->name,
            ];
        });

        // Leave Type filter
        $leaveTypeFilterOptions = collect($leaveTypes ?? [])->map(function ($leaveType) {
            return (object) [
                'id' => (string) $leaveType->id,
                'name' => $leaveType->name,
            ];
        });

        // Added By filter
        $addedByFilterOptions = collect($users ?? [])->map(function ($user) {
            return (object) [
                'id' => (string) $user->id,
                'name' => $user->name,
            ];
        });

        // Day Type filter
        $dayTypeFilterOptions = [
            'full_day' => 'Full Day',
            'half_day' => 'Half Day',
        ];

        // Status filter
        $statusFilterOptions = collect([
            (object) [
                'id' => 'pending',
                'name' => 'Pending',
            ],
            (object) [
                'id' => 'approved',
                'name' => 'Approved',
            ],
            (object) [
                'id' => 'rejected',
                'name' => 'Rejected',
            ],
            (object) [
                'id' => 'cancelled',
                'name' => 'Cancelled',
            ],
        ]);
    @endphp

    <!-- Filter drawer -->
    <x-filters.drawer>
        <x-filters.multi-select name="user_id" label="Employee" :options="$employeeFilterOptions" />
        <x-filters.multi-select name="leave_type_id" label="Leave Type" :options="$leaveTypeFilterOptions" />
        <x-filters.multi-select name="added_by" label="Added By" :options="$addedByFilterOptions" />
        <x-filters.select name="type" label="Day Type" :options="$dayTypeFilterOptions" />
        <x-filters.multi-select name="status" label="Status" :options="$statusFilterOptions" />
        <x-filters.input-search name="requested_from_date" label="From Date" />
        <x-filters.input-search name="requested_to_date" label="To Date" />
    </x-filters.drawer>
    <!-- Filter drawer end -->

    <!-- Validation errors -->
    @if ($errors->any())
        <div class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-800 dark:bg-red-900/20 dark:text-red-400">
            <ul class="list-disc pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Success message -->
    @if (session('success'))
        <div class="mb-5 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">
            {{ session('success') }}
        </div>
    @endif

    <!-- Info message -->
    @if (session('info'))
        <div class="mb-5 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-700 dark:border-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
            {{ session('info') }}
        </div>
    @endif

    <!-- Warning message -->
    @if (session('warning'))
        <div class="mb-5 rounded-lg border border-yellow-200 bg-yellow-50 px-4 py-3 text-sm text-yellow-800 dark:border-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400">
            {{ session('warning') }}
        </div>
    @endif

    <!-- Leave Requests -->
    <div class="2xl:flex 2xl:space-x-[48px]">
        <section class="mb-6 2xl:mb-0 2xl:flex-1">
            <!-- List table -->
            <div class="w-full rounded-lg bg-white px-[24px] py-[20px] dark:bg-darkblack-600">
                <div class="flex flex-col space-y-5">
                    <div class="table-content w-full overflow-x-auto">
                        <table class="w-full min-w-[1200px]">
                            <thead>
                                <tr class="border-b border-bgray-300 dark:border-darkblack-400">
                                    <th class="px-6 py-5 text-left xl:px-0">
                                        <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">
                                            #
                                        </span>
                                    </th>

                                    <!-- Employee -->
                                    <th class="px-6 py-5 xl:px-0">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <x-sorting.sortable-column column="user.name" label="Employee" />
                                        </div>
                                    </th>

                                    <!-- Leave Type -->
                                    <th class="px-6 py-5 xl:px-0">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <x-sorting.sortable-column column="leaveType.name" label="Leave Type" />
                                        </div>
                                    </th>

                                    <!-- Added By -->
                                    <th class="px-6 py-5 xl:px-0">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <x-sorting.sortable-column column="addedBy.name" label="Added By" />
                                        </div>
                                    </th>

                                    <!-- Day Type -->
                                    <th class="px-6 py-5 xl:px-0">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <div class="flex w-full items-center space-x-2.5">
                                                <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">
                                                    Day Type
                                                </span>
                                            </div>
                                        </div>
                                    </th>

                                    <!-- Half Day -->
                                    <th class="px-6 py-5 xl:px-0">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">
                                                Half Day
                                            </span>
                                        </div>
                                    </th>

                                    <!-- From Date -->
                                    <th class="px-6 py-5 xl:px-0">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <x-sorting.sortable-column column="requested_from_date" label="From Date" />
                                        </div>
                                    </th>

                                    <!-- To Date -->
                                    <th class="px-6 py-5 xl:px-0">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <x-sorting.sortable-column column="requested_to_date" label="To Date" />
                                        </div>
                                    </th>

                                    <!-- Return To Work Date -->
                                    <th class="px-6 py-5 xl:px-0">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <x-sorting.sortable-column column="return_to_work_date" label="Return To Work Date" />
                                        </div>
                                    </th>

                                    <!-- Days -->
                                    <th class="px-6 py-5 xl:px-0">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <x-sorting.sortable-column column="duration" label="Days" />
                                        </div>
                                    </th>

                                    <!-- Status -->
                                    <th class="px-6 py-5 xl:px-0">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <x-sorting.sortable-column column="status" label="Status" />
                                        </div>
                                    </th>

                                    <!-- Actions -->
                                    <th class="px-6 py-5 xl:px-0">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">
                                                Actions
                                            </span>
                                        </div>
                                    </th>
                                </tr>
                            </thead>

                            <tbody>
                                @php
                                    $startNumber = ($leaveRequests->currentPage() - 1) * $leaveRequests->perPage();
                                @endphp

                                @forelse ($leaveRequests as $leaveRequest)
                                    @php
                                        // CURRENT USER
                                        $authUserId = (int) auth()->id();

                                        // Super Admin
                                        $isSuperAdmin = (bool) auth()->user()?->is_super_admin;

                                        // REQUESTER
                                        $isOwnRequest = (int) $leaveRequest->user_id === $authUserId;

                                        $assignedTo = $leaveRequest->assigned_to ?? [];

                                        if (is_string($assignedTo)) {
                                            $assignedTo = json_decode($assignedTo, true) ?? [];
                                        }

                                        if (!is_array($assignedTo)) {
                                            $assignedTo = [];
                                        }

                                        // Extract assigned user IDs.
                                        $assignedUserIds = collect($assignedTo)
                                            ->map(function ($assignedUser) {
                                                if (is_array($assignedUser)) {
                                                    return $assignedUser['id'] ?? ($assignedUser['user_id'] ?? null);
                                                }

                                                return $assignedUser;
                                            })
                                            ->filter(fn($id) => is_numeric($id))
                                            ->map(fn($id) => (int) $id)
                                            ->values()
                                            ->all();

                                        // Is current user assigned to this leave?
                                        $isAssignedToMe = in_array($authUserId, $assignedUserIds, true);

                                        /*
                                         * ============================================
                                         * MANAGEMENT PERMISSION
                                         * ============================================
                                         *
                                         * Super Admin:
                                         *     Can manage every leave.
                                         *
                                         * Normal user:
                                         *     Can manage own leave.
                                         *
                                         * Assigned user:
                                         *     Can manage the leave assigned to them.
                                         */

                                        $canManageLeave = $isSuperAdmin || $isOwnRequest || $isAssignedToMe;

                                        /*
                                         * ============================================
                                         * APPROVAL PERMISSION
                                         * ============================================
                                         *
                                         * Super Admin: Can approve/reject everything.
                                         *
                                         * Assigned user: Can approve/reject another employee's leave.
                                         *
                                         * Requester: Cannot approve/reject their own leave.
                                         */

                                        $canApproveReject = $isSuperAdmin || ($isAssignedToMe && !$isOwnRequest);

                                        // STATUS
                                        $status = strtolower($leaveRequest->status ?? '');

                                        // Users who have already acknowledged the current decision.
                                        $notifiedBy = $leaveRequest->notified_by ?? [];

                                        if (is_string($notifiedBy)) {
                                            $notifiedBy = json_decode($notifiedBy, true) ?? [];
                                        }

                                        if (!is_array($notifiedBy)) {
                                            $notifiedBy = [];
                                        }

                                        $notifiedBy = array_values(array_unique(array_map(
                                            'intval',
                                            array_filter($notifiedBy, 'is_numeric')
                                        )));

                                        // Approved, rejected and cancelled leaves require acknowledgement.
                                        $requiresAcknowledgement = in_array(
                                            $status,
                                            ['approved', 'rejected', 'cancelled'],
                                            true
                                        );

                                        // The decision maker does not need to acknowledge their own action.
                                        $decisionById = (int) match ($leaveRequest->status) {
                                            'approved' => $leaveRequest->approved_by,
                                            'rejected' => $leaveRequest->rejected_by,
                                            'cancelled' => $leaveRequest->cancelled_by,
                                            default => 0,
                                        };

                                        $leaveApplicantId = (int) $leaveRequest->user_id;

                                        // Only assigned users other than the applicant and decision maker
                                        // are required to acknowledge the current decision.
                                        $requiredAcknowledgementUserIds = $requiresAcknowledgement
                                            ? array_values(array_unique(array_filter(
                                                $assignedUserIds,
                                                fn ($id) => $id > 0
                                                    && $id !== $leaveApplicantId
                                                    && $id !== $decisionById
                                            )))
                                            : [];

                                        $pendingAcknowledgementUserIds = array_values(array_diff(
                                            $requiredAcknowledgementUserIds,
                                            $notifiedBy
                                        ));

                                        $pendingAcknowledgementCount = count($pendingAcknowledgementUserIds);
                                        $isAcknowledgementPending = $pendingAcknowledgementCount > 0;

                                        // Overall pending status is visible to the applicant and assigned users.
                                        $showAcknowledgementPending = $isAcknowledgementPending
                                            && ($isOwnRequest || $isAssignedToMe);

                                        // Only users with an outstanding acknowledgement can perform the action.
                                        $canNotify = in_array($authUserId, $pendingAcknowledgementUserIds, true);

                                        $statusClasses = match ($status) {
                                            'approved' => 'text-green-700',
                                            'rejected' => 'text-red-700',
                                            'cancelled' => 'text-gray-700',
                                            default => 'text-red-700',
                                        };

                                        // DAY TYPE
                                        $dayType = $leaveRequest->type === 'half_day' ? 'Half Day' : 'Full Day';

                                        // HALF DAY TYPE
                                        $halfDayType = $leaveRequest->type === 'half_day'
                                            ? ($leaveRequest->half_day_type ? ucfirst(str_replace('_', ' ', $leaveRequest->half_day_type)) : '-')
                                            : '-';

                                        // DATES
                                        $fromDate = $leaveRequest->requested_from_date
                                            ? \Carbon\Carbon::parse($leaveRequest->requested_from_date)->format('d M Y')
                                            : '-';

                                        $toDate = $leaveRequest->requested_to_date
                                            ? \Carbon\Carbon::parse($leaveRequest->requested_to_date)->format('d M Y')
                                            : '-';

                                        $returnToWorkDate = $leaveRequest->return_to_work_date
                                            ? \Carbon\Carbon::parse($leaveRequest->return_to_work_date)->format('d M Y')
                                            : '-';

                                        // DURATION
                                        $duration = $leaveRequest->duration !== null
                                            ? rtrim(rtrim(number_format((float) $leaveRequest->duration, 2, '.', ''), '0'), '.')
                                            : '-';

                                        // DISPLAY STATUS
                                        $displayStatus = $status ? ucfirst($status) : '-';

                                        // STATUS ACTION DETAILS
                                        $statusActionBy = match ($status) {
                                            'approved' => $leaveRequest->approvedBy?->name,
                                            'rejected' => $leaveRequest->rejectedBy?->name,
                                            'cancelled' => $leaveRequest->cancelledBy?->name,
                                            default => null,
                                        };

                                        $statusActionAt = match ($status) {
                                            'approved' => $leaveRequest->approved_at,
                                            'rejected' => $leaveRequest->rejected_at,
                                            'cancelled' => $leaveRequest->cancelled_at,
                                            default => null,
                                        };

                                        $showStatusDetails = $requiresAcknowledgement;
                                    @endphp

                                    <tr class="border-b border-bgray-300 dark:border-darkblack-400 {{ config('assets.classes.table_row_hover') }}">
                                        <!-- # -->
                                        <td class="px-6 py-5 xl:px-0">
                                            <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">
                                                {{ $startNumber + $loop->iteration }}
                                            </span>
                                        </td>

                                        <!-- Employee -->
                                        <td class="px-6 py-5 xl:px-0">
                                            <div class="flex w-full items-center">
                                                <span class="block rounded-md px-4 py-1.5 text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">
                                                    {{ $leaveRequest->user?->name ?? '--' }}
                                                </span>
                                            </div>
                                        </td>

                                        <!-- Leave Type -->
                                        <td class="px-6 py-5 xl:px-0">
                                            <div class="flex w-full items-center">
                                                <span class="block rounded-md px-4 py-1.5 text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">
                                                    {{ $leaveRequest->leaveType?->name ?? '--' }}
                                                </span>
                                            </div>
                                        </td>

                                        <!-- Added By -->
                                        <td class="px-6 py-5 xl:px-0">
                                            <div class="flex min-w-[160px] flex-col items-start gap-1 px-4">

                                                <!-- Added By Name -->
                                                <span class="text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">
                                                    {{ $leaveRequest->addedBy?->name ?? '--' }}
                                                </span>

                                                <!-- Submitted Date & Time -->
                                                @if ($leaveRequest->submitted_at)
                                                    <span class="whitespace-nowrap text-xs leading-5 text-bgray-500 dark:text-bgray-300">
                                                        @appDateTime($leaveRequest->submitted_at)
                                                    </span>
                                                @endif

                                            </div>
                                        </td>

                                        <!-- Day Type -->
                                        <td class="px-6 py-5 xl:px-0">
                                            <div class="flex w-full items-center">
                                                <span class="block rounded-md px-4 py-1.5 text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">
                                                    {{ $dayType }}
                                                </span>
                                            </div>
                                        </td>

                                        <!-- Half Day -->
                                        <td class="px-6 py-5 xl:px-0">
                                            <div class="flex w-full items-center">
                                                <span class="block rounded-md px-4 py-1.5 text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">
                                                    {{ $halfDayType }}
                                                </span>
                                            </div>
                                        </td>

                                        <!-- From Date -->
                                        <td class="px-6 py-5 xl:px-0">
                                            <div class="flex w-full items-center">
                                                <span class="block rounded-md px-4 py-1.5 text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">
                                                    {{ $fromDate }}
                                                </span>
                                            </div>
                                        </td>

                                        <!-- To Date -->
                                        <td class="px-6 py-5 xl:px-0">
                                            <div class="flex w-full items-center">
                                                <span class="block rounded-md px-4 py-1.5 text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">
                                                    {{ $toDate }}
                                                </span>
                                            </div>
                                        </td>

                                        <!-- Return to Work Date -->
                                        <td class="px-6 py-5 xl:px-0">
                                            <div class="flex w-full items-center">
                                                <span class="block rounded-md px-4 py-1.5 text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">
                                                    {{ $returnToWorkDate }}
                                                </span>
                                            </div>
                                        </td>

                                        <!-- Days -->
                                        <td class="px-6 py-5 xl:px-0">
                                            <div class="flex w-full items-center">
                                                <span class="block rounded-md px-4 py-1.5 text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">
                                                    {{ $duration }}
                                                </span>
                                            </div>
                                        </td>

                                        <!-- Status -->
                                        <td class="px-6 py-5 xl:px-0">
                                            <div class="flex min-w-[180px] flex-col items-start gap-1 px-4">

                                                <!-- Leave Status -->
                                                <span class="inline-flex text-sm font-semibold leading-[22px] {{ $statusClasses }}">
                                                    {{ $displayStatus }}
                                                </span>

                                                <!-- Status Action Details -->
                                                @if ($showStatusDetails)
                                                    <div class="flex flex-col gap-0.5 text-xs leading-5 text-bgray-500 dark:text-bgray-300">

                                                        <!-- Action By -->
                                                        <span>
                                                            By:
                                                            <span class="font-medium text-bgray-700 dark:text-bgray-200">
                                                                {{ $statusActionBy ?? '--' }}
                                                            </span>
                                                        </span>

                                                        <!-- Action Date -->
                                                        <span class="whitespace-nowrap">
                                                            @if ($statusActionAt)
                                                                @appDateTime($statusActionAt)
                                                            @else
                                                                --
                                                            @endif
                                                        </span>

                                                    </div>
                                                @endif

                                                <!-- Acknowledgement Pending -->
                                                @if ($showAcknowledgementPending)
                                                    <div class="mt-1 flex flex-col items-start gap-1">
                                                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-md border border-yellow-200 bg-yellow-50 px-2 py-1 text-[11px] font-medium text-yellow-700 dark:border-yellow-800 dark:bg-yellow-200/20 dark:text-yellow-400">
                                                            <svg
                                                                xmlns="http://www.w3.org/2000/svg"
                                                                class="h-3.5 w-3.5 shrink-0"
                                                                viewBox="0 0 24 24"
                                                                fill="none"
                                                                stroke="currentColor"
                                                                stroke-width="2"
                                                                stroke-linecap="round"
                                                                stroke-linejoin="round"
                                                            >
                                                                <circle cx="12" cy="12" r="10" />
                                                                <path d="M12 6v6l4 2" />
                                                            </svg>

                                                            Acknowledgement Pending ({{ $pendingAcknowledgementCount }})
                                                        </span>

                                                        @if ($canNotify)
                                                            <span class="text-[11px] font-medium text-yellow-700 dark:text-yellow-400">
                                                                Awaiting your acknowledgement
                                                            </span>
                                                        @endif
                                                    </div>
                                                @endif

                                            </div>
                                        </td>


                                        <!-- Actions -->
                                        <td class="px-4 py-3 text-right">
                                            <div class="relative inline-flex" data-leave-row-dropdown>

                                                <!-- Three-dot trigger -->
                                                <button
                                                    type="button"
                                                    data-leave-row-menu-trigger
                                                    aria-label="{{ $canNotify ? 'Acknowledgement pending - Open actions' : 'Leave request actions' }}"
                                                    aria-expanded="false"
                                                    title="{{ $canNotify ? 'Acknowledgement Pending' : 'Actions' }}"
                                                    class="relative flex h-8 w-8 items-center justify-center rounded-full border transition
                                                        {{ $canNotify
                                                            ? 'border-yellow-300 bg-yellow-50 text-yellow-700 hover:bg-yellow-100 dark:border-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400'
                                                            : 'border-bgray-200 bg-white text-bgray-700 hover:border-success-200 hover:text-success-400 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300 dark:hover:border-success-900/40 dark:hover:text-success-300'
                                                        }}"
                                                >
                                                    <svg xmlns="http://www.w3.org/2000/svg"
                                                        class="h-4.5 w-4.5"
                                                        viewBox="0 0 20 20"
                                                        fill="currentColor">
                                                        <path d="M10 3.75a1.5 1.5 0 110 3 1.5 1.5 0 010-3zm0 5.75a1.5 1.5 0 110 3 1.5 1.5 0 010-3zm0 5.75a1.5 1.5 0 110 3 1.5 1.5 0 010-3z" />
                                                    </svg>

                                                    @if ($canNotify)
                                                        <span class="absolute -right-0.5 -top-0.5 h-2.5 w-2.5 rounded-full border border-white bg-yellow-500 dark:border-darkblack-500"></span>
                                                    @endif
                                                </button>

                                                <!-- Dropdown menu -->
                                                <div
                                                    data-leave-row-menu
                                                    class="hidden z-[9999] min-w-[210px] overflow-hidden rounded-xl border border-bgray-200 bg-white py-1 shadow-lg dark:border-darkblack-400 dark:bg-darkblack-500"
                                                >

                                                    {{-- ============================================= --}}
                                                    {{-- 1. VIEW - AVAILABLE ON BOTH PAGES --}}
                                                    {{-- ============================================= --}}

                                                    @can('leave_request.view')
                                                        <a
                                                            href="{{ route('leave-requests.show', $leaveRequest) }}"
                                                            class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm font-medium text-bgray-700 transition hover:bg-bgray-100 dark:text-bgray-300 dark:hover:bg-darkblack-400"
                                                        >
                                                            <svg xmlns="http://www.w3.org/2000/svg"
                                                                class="h-4 w-4"
                                                                viewBox="0 0 20 20"
                                                                fill="currentColor">
                                                                <path d="M10 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z" />
                                                                <path fill-rule="evenodd"
                                                                    d="M.664 10.59a1.651 1.651 0 010-1.186A10.004 10.004 0 0110 3c4.257 0 7.893 2.66 9.336 6.41.147.381.146.804 0 1.186A10.004 10.004 0 0110 17c-4.257 0-7.893-2.66-9.336-6.41zM14 10a4 4 0 11-8 0 4 4 0 018 0z"
                                                                    clip-rule="evenodd" />
                                                            </svg>

                                                            <span>View</span>
                                                        </a>
                                                    @endcan


                                                    {{-- ============================================= --}}
                                                    {{-- 2. EDIT PENDING LEAVE --}}
                                                    {{-- ============================================= --}}

                                                    @if (!$isPendingPage && $status === 'pending' && ($isOwnRequest || $isAssignedToMe))
                                                        @can('leave_request.edit')
                                                            <a
                                                                href="{{ route('leave-requests.edit', $leaveRequest) }}"
                                                                class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm font-medium text-bgray-700 transition hover:bg-bgray-100 dark:text-bgray-300 dark:hover:bg-darkblack-400"
                                                            >
                                                                <svg xmlns="http://www.w3.org/2000/svg"
                                                                    class="h-4 w-4"
                                                                    viewBox="0 0 20 20"
                                                                    fill="currentColor">
                                                                    <path d="M17.414 2.586a2 2 0 00-2.828 0L7 10.172V13h2.828l7.586-7.586a2 2 0 000-2.828z" />
                                                                    <path fill-rule="evenodd"
                                                                        d="M2 5a2 2 0 012-2h6a1 1 0 110 2H4v11h11v-6a1 1 0 112 0v6a2 2 0 01-2 2H4a2 2 0 01-2-2V5z"
                                                                        clip-rule="evenodd" />
                                                                </svg>

                                                                <span>Edit</span>
                                                            </a>
                                                        @endcan
                                                    @endif


                                                    {{-- ============================================= --}}
                                                    {{-- 3 & 4. APPROVE / REJECT - BOTH PAGES --}}
                                                    {{-- ============================================= --}}

                                                    @if ($status === 'pending' && $canApproveReject)
                                                        @can('leave_request.edit')

                                                            {{-- Approve Leave --}}
                                                            <a
                                                                href="{{ route('leave-requests.edit', [
                                                                    'leaveRequest' => $leaveRequest->id,
                                                                    'approved_mode' => 1,
                                                                    'action' => 'approve',
                                                                ]) }}"
                                                                class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm font-medium text-success-500 transition hover:bg-bgray-100 dark:hover:bg-darkblack-400"
                                                            >
                                                                <svg xmlns="http://www.w3.org/2000/svg"
                                                                    class="h-4 w-4"
                                                                    viewBox="0 0 20 20"
                                                                    fill="currentColor">
                                                                    <path fill-rule="evenodd"
                                                                        d="M16.707 5.293a1 1 0 010 1.414l-7.5 7.5a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8.5 12.086l6.793-6.793a1 1 0 011.414 0z"
                                                                        clip-rule="evenodd" />
                                                                </svg>

                                                                <span>Approve</span>
                                                            </a>

                                                            {{-- Reject Leave --}}
                                                            <a
                                                                href="{{ route('leave-requests.edit', [
                                                                    'leaveRequest' => $leaveRequest->id,
                                                                    'approved_mode' => 1,
                                                                    'action' => 'reject',
                                                                ]) }}"
                                                                class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm font-medium text-error-300 transition hover:bg-red-50 dark:hover:bg-darkblack-400"
                                                            >
                                                                <svg xmlns="http://www.w3.org/2000/svg"
                                                                    class="h-4 w-4"
                                                                    viewBox="0 0 20 20"
                                                                    fill="currentColor">
                                                                    <path fill-rule="evenodd"
                                                                        d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                                                        clip-rule="evenodd" />
                                                                </svg>

                                                                <span>Reject</span>
                                                            </a>

                                                        @endcan
                                                    @endif


                                                    {{-- ============================================= --}}
                                                    {{-- 5. CANCEL PENDING LEAVE --}}
                                                    {{-- ============================================= --}}
                                                    @if ($status === 'pending' && ($isOwnRequest || $isAssignedToMe))
                                                        @can('leave_request.cancel')
                                                            <button
                                                                type="button"
                                                                onclick="openCancelModalFromButton(this)"
                                                                data-cancel-id="{{ $leaveRequest->id }}"
                                                                data-cancel-employee="{{ $leaveRequest->user?->name ?? 'Employee' }}"
                                                                data-cancel-leave-type="{{ $leaveRequest->leaveType?->name ?? 'Leave' }}"
                                                                data-cancel-day-type="{{ $dayType }}"
                                                                data-cancel-half-day="{{ $halfDayType }}"
                                                                data-cancel-from-date="{{ $leaveRequest->requested_from_date }}"
                                                                data-cancel-to-date="{{ $leaveRequest->requested_to_date }}"
                                                                data-cancel-duration="{{ $leaveRequest->duration ?? '-' }}"
                                                                data-cancel-status="{{ $leaveRequest->status ?? '-' }}"
                                                                class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm font-medium text-error-300 transition hover:bg-red-50 dark:hover:bg-darkblack-400"
                                                            >
                                                                <svg xmlns="http://www.w3.org/2000/svg"
                                                                    class="h-4 w-4"
                                                                    viewBox="0 0 20 20"
                                                                    fill="currentColor">
                                                                    <path fill-rule="evenodd"
                                                                        d="M10 18a8 8 0 100-16 8 8 0 000 16zM7 7a1 1 0 011.414 0L10 8.586 11.586 7a1 1 0 111.414 1.414L11.414 10l1.586 1.586a1 1 0 01-1.414 1.414L10 11.414l-1.586 1.586A1 1 0 017 11.586L8.586 10 7 8.414a1 1 0 010-1.414z"
                                                                        clip-rule="evenodd" />
                                                                </svg>

                                                                <span>Cancel</span>
                                                            </button>
                                                        @endcan
                                                    @endif


                                                    {{-- ============================================= --}}
                                                    {{-- 6. ACKNOWLEDGE DECISION --}}
                                                    {{-- ============================================= --}}

                                                    @if ($canNotify)
                                                        <form
                                                            method="POST"
                                                            action="{{ route('leave-requests.notify', $leaveRequest) }}"
                                                        >
                                                            @csrf

                                                            <button
                                                                type="submit"
                                                                class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm font-medium text-bgray-700 transition hover:bg-bgray-100 dark:text-bgray-300 dark:hover:bg-darkblack-400"
                                                            >
                                                                <svg xmlns="http://www.w3.org/2000/svg"
                                                                    class="h-4 w-4"
                                                                    viewBox="0 0 20 20"
                                                                    fill="currentColor">
                                                                    <path fill-rule="evenodd"
                                                                        d="M16.707 5.293a1 1 0 010 1.414l-7.5 7.5a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8.5 12.086l6.793-6.793a1 1 0 011.414 0z"
                                                                        clip-rule="evenodd" />
                                                                </svg>

                                                                <span>Acknowledge Decision</span>
                                                            </button>
                                                        </form>
                                                    @endif


                                                    {{-- ============================================= --}}
                                                    {{-- 7. REQUEST LEAVE CHANGE --}}
                                                    {{-- ============================================= --}}

                                                    @if (!$isPendingPage && $status === 'approved' && $isOwnRequest)
                                                        @can('leave_change_request.create')

                                                            @php
                                                                $hasPendingLeaveChange = $leaveRequest->changeRequests()
                                                                    ->where('status', 'pending')
                                                                    ->exists();
                                                            @endphp

                                                            @unless ($hasPendingLeaveChange)
                                                                <a
                                                                    href="{{ route('leave-change-requests.create', $leaveRequest) }}"
                                                                    class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm font-medium text-bgray-700 transition hover:bg-bgray-100 dark:text-bgray-300 dark:hover:bg-darkblack-400"
                                                                >
                                                                    <svg xmlns="http://www.w3.org/2000/svg"
                                                                        class="h-4 w-4"
                                                                        viewBox="0 0 20 20"
                                                                        fill="currentColor">
                                                                        <path d="M4 4a2 2 0 012-2h5a1 1 0 110 2H6v12h9v-5a1 1 0 112 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2V4z" />
                                                                        <path d="M14 2a1 1 0 011 1v2h2a1 1 0 110 2h-2v2a1 1 0 11-2 0V7h-2a1 1 0 110-2h2V3a1 1 0 011-1z" />
                                                                    </svg>

                                                                    <span>Request Leave Change</span>
                                                                </a>
                                                            @endunless

                                                        @endcan
                                                    @endif


                                                    {{-- ============================================= --}}
                                                    {{-- 8. REQUEST LEAVE CANCELLATION --}}
                                                    {{-- ============================================= --}}

                                                    @if (!$isPendingPage && $status === 'approved' && $isOwnRequest)
                                                        @can('leave_cancellation_request.create')

                                                            @php
                                                                $hasPendingCancellation = $leaveRequest->cancellationRequests()
                                                                    ->where('status', 'pending')
                                                                    ->exists();
                                                            @endphp

                                                            @unless ($hasPendingCancellation)
                                                                <button
                                                                    type="button"
                                                                    onclick="openLeaveCancellationRequestModal(this)"
                                                                    data-cancel-id="{{ $leaveRequest->id }}"
                                                                    data-cancel-employee="{{ $leaveRequest->user?->name ?? 'Employee' }}"
                                                                    data-cancel-leave-type="{{ $leaveRequest->leaveType?->name ?? 'Leave' }}"
                                                                    data-cancel-from-date="{{ $leaveRequest->approved_from_date ?? $leaveRequest->requested_from_date }}"
                                                                    data-cancel-to-date="{{ $leaveRequest->approved_to_date ?? $leaveRequest->requested_to_date }}"
                                                                    data-cancel-duration="{{ $leaveRequest->duration ?? '-' }}"
                                                                    data-cancel-status="{{ $leaveRequest->status ?? '-' }}"
                                                                    class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm font-medium text-bgray-700 transition hover:bg-bgray-100 dark:text-bgray-300 dark:hover:bg-darkblack-400"
                                                                >
                                                                    <svg xmlns="http://www.w3.org/2000/svg"
                                                                        class="h-4 w-4"
                                                                        viewBox="0 0 20 20"
                                                                        fill="currentColor">
                                                                        <path fill-rule="evenodd"
                                                                            d="M10 2a8 8 0 100 16 8 8 0 000-16zm1 4a1 1 0 10-2 0v4a1 1 0 001 1h3a1 1 0 100-2h-2V6z"
                                                                            clip-rule="evenodd" />
                                                                    </svg>

                                                                    <span>Request Leave Cancellation</span>
                                                                </button>
                                                            @endunless

                                                        @endcan
                                                    @endif

                                                </div>
                                            </div>
                                        </td>


                                    </tr>
                                @empty
                                    <x-table-no-data col-span="12" message="No leave requests found." />
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <x-pagination :paginator="$leaveRequests" :per-page="$perPage" />
                </div>
            </div>
        </section>
    </div>

    <!-- Page ends -->

    <!-- Cancel Leave Modal -->
    <div id="cancelLeaveModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="cancelLeaveModalLabel" aria-hidden="true">
        <div class="flex min-h-screen items-center justify-center px-4">

            <!-- Overlay -->
            <div class="fixed inset-0 bg-black/50" onclick="closeCancelModal()"></div>

            <!-- Modal -->
            <form id="cancelLeaveForm" method="POST" class="relative z-10 w-full max-w-lg rounded-xl bg-white shadow-xl dark:bg-darkblack-600">
                @csrf

                <!-- Header -->
                <div class="flex items-center justify-between border-b border-bgray-200 px-6 py-4 dark:border-darkblack-400">
                    <h3 id="cancelLeaveModalLabel" class="text-lg font-semibold text-bgray-900 dark:text-white">
                        Cancel Leave
                    </h3>

                    <button type="button" onclick="closeCancelModal()" class="text-bgray-500 transition hover:text-bgray-700 dark:text-bgray-400 dark:hover:text-white" aria-label="Close">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 0L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                        </svg>
                    </button>
                </div>

                <!-- Body -->
                <div class="px-6 py-5">
                    <div class="space-y-4">

                        <!-- Employee -->
                        <div>
                            <p class="text-xs font-medium uppercase text-bgray-500">
                                Employee
                            </p>
                            <p id="cancelEmployee" class="mt-1 text-sm font-medium text-bgray-900 dark:text-white"></p>
                        </div>

                        <!-- Leave Type -->
                        <div>
                            <p class="text-xs font-medium uppercase text-bgray-500">
                                Leave Type
                            </p>
                            <p id="cancelLeaveType" class="mt-1 text-sm font-medium text-bgray-900 dark:text-white"></p>
                        </div>

                        <!-- Day Type / Half Day -->
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <p class="text-xs font-medium uppercase text-bgray-500">
                                    Day Type
                                </p>
                                <p id="cancelDayType" class="mt-1 text-sm font-medium text-bgray-900 dark:text-white"></p>
                            </div>

                            <div>
                                <p class="text-xs font-medium uppercase text-bgray-500">
                                    Half Day
                                </p>
                                <p id="cancelHalfDay" class="mt-1 text-sm font-medium text-bgray-900 dark:text-white"></p>
                            </div>
                        </div>

                        <!-- From Date / To Date -->
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <p class="text-xs font-medium uppercase text-bgray-500">
                                    From Date
                                </p>
                                <p id="cancelFromDate" class="mt-1 text-sm font-medium text-bgray-900 dark:text-white"></p>
                            </div>

                            <div>
                                <p class="text-xs font-medium uppercase text-bgray-500">
                                    To Date
                                </p>
                                <p id="cancelToDate" class="mt-1 text-sm font-medium text-bgray-900 dark:text-white"></p>
                            </div>
                        </div>

                        <!-- Duration / Status -->
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <p class="text-xs font-medium uppercase text-bgray-500">
                                    Duration
                                </p>
                                <p id="cancelDuration" class="mt-1 text-sm font-medium text-bgray-900 dark:text-white"></p>
                            </div>

                            <div>
                                <p class="text-xs font-medium uppercase text-bgray-500">
                                    Status
                                </p>
                                <p id="cancelStatus" class="mt-1 text-sm font-medium text-bgray-900 dark:text-white"></p>
                            </div>
                        </div>
                    </div>

                    <!-- Cancellation Reason -->
                    <div class="mt-6">
                        <label for="cancellation_reason" class="mb-2 block text-sm font-medium text-bgray-700 dark:text-bgray-300">
                            Cancellation Reason
                            <span class="text-danger-400">*</span>
                        </label>

                        <textarea
                            name="cancellation_reason"
                            id="cancellation_reason"
                            rows="4"
                            required
                            maxlength="2000"
                            placeholder="Enter the reason for cancelling this leave request..."
                            class="w-full rounded-lg border border-bgray-300 bg-white px-4 py-3 text-sm text-bgray-900 outline-none transition focus:border-success-300 focus:ring-1 focus:ring-success-300 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white dark:placeholder:text-bgray-500"
                        ></textarea>

                        <p class="mt-1 text-xs text-bgray-500">
                            Maximum 2000 characters.
                        </p>
                    </div>

                    <!-- Confirmation -->
                    <div class="mt-6 rounded-lg border border-yellow-200 bg-yellow-50 px-4 py-3 text-sm text-yellow-800 dark:border-yellow-800">
                        Are you sure you want to cancel this leave request?
                    </div>
                </div>

                <!-- Footer -->
                <div class="flex justify-end gap-3 border-t border-bgray-200 px-6 py-4 dark:border-darkblack-400">
                    <button type="button" onclick="closeCancelModal()" class="rounded-lg border border-bgray-300 px-4 py-2 text-sm font-medium text-bgray-700 transition hover:bg-bgray-50 dark:border-darkblack-400 dark:text-bgray-300 dark:hover:bg-darkblack-500">
                        Close
                    </button>

                    <button type="submit" class="rounded-lg bg-error-300 px-4 py-2 text-sm font-medium text-white transition hover:bg-error-600">
                        Cancel Leave
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Leave cancellation modal --}}
    <div id="leaveCancellationRequestModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
        <div class="fixed inset-0 bg-black/50" onclick="closeLeaveCancellationRequestModal()"></div>

        <div class="relative flex min-h-full items-center justify-center p-4">
            <div class="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl dark:bg-gray-800">

                <div class="mb-5 flex items-center justify-between">
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
                        Request Leave Cancellation
                    </h2>

                    <button type="button" onclick="closeLeaveCancellationRequestModal()" class="text-gray-500 hover:text-gray-700">
                        &times;
                    </button>
                </div>

                <div class="mb-4 rounded-lg bg-amber-50 p-4 text-sm text-amber-800">
                    This request must be approved before your approved leave is cancelled.
                </div>

                <div class="mb-4 space-y-2 text-sm">
                    <p>
                        <strong>Employee:</strong>
                        <span id="cancellationRequestEmployee">--</span>
                    </p>
                    <p>
                        <strong>Leave type:</strong>
                        <span id="cancellationRequestLeaveType">--</span>
                    </p>
                    <p>
                        <strong>From:</strong>
                        <span id="cancellationRequestFromDate">--</span>
                    </p>
                    <p>
                        <strong>To:</strong>
                        <span id="cancellationRequestToDate">--</span>
                    </p>
                </div>

                <form id="leaveCancellationRequestForm" method="POST" action="">
                    @csrf

                    <label for="cancellation_request_reason" class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-200">
                        Reason for cancellation
                    </label>

                    <textarea
                        id="cancellation_request_reason"
                        name="reason"
                        rows="4"
                        required
                        maxlength="2000"
                        class="w-full rounded-lg border border-gray-300 p-3 text-sm dark:border-gray-600 dark:bg-gray-700 dark:text-white"
                        placeholder="Please explain why you need to cancel this leave."
                    ></textarea>

                    <div class="mt-5 flex justify-end gap-3">
                        <button type="button" onclick="closeLeaveCancellationRequestModal()" class="rounded-lg border border-gray-300 px-4 py-2 text-sm">
                            Close
                        </button>

                        <button type="submit" class="rounded-lg bg-success-300 px-3 py-2 text-xs font-semibold text-white transition hover:bg-success-400">
                            Submit Request
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>


<script>
    /*
    |--------------------------------------------------------------------------
    | Cancel Leave Modal
    |--------------------------------------------------------------------------
    */

    function openCancelModalFromButton(button) {
        const id = button.dataset.cancelId;

        document.getElementById('cancelEmployee').textContent =
            button.dataset.cancelEmployee || '--';

        document.getElementById('cancelLeaveType').textContent =
            button.dataset.cancelLeaveType || '--';

        document.getElementById('cancelDayType').textContent =
            button.dataset.cancelDayType || '--';

        document.getElementById('cancelHalfDay').textContent =
            button.dataset.cancelHalfDay || '--';

        document.getElementById('cancelFromDate').textContent =
            button.dataset.cancelFromDate || '--';

        document.getElementById('cancelToDate').textContent =
            button.dataset.cancelToDate || '--';

        document.getElementById('cancelDuration').textContent =
            button.dataset.cancelDuration || '--';

        document.getElementById('cancelStatus').textContent =
            button.dataset.cancelStatus || '--';

        document.getElementById('cancelLeaveForm').action =
            "{{ url('leave-requests') }}/" + id + "/cancel";

        document.getElementById('cancelLeaveModal').classList.remove('hidden');

        document.getElementById('cancelLeaveModal')
            .setAttribute('aria-hidden', 'false');

        document.body.classList.add('overflow-hidden');
    }

    function closeCancelModal() {
        document.getElementById('cancelLeaveModal').classList.add('hidden');

        document.getElementById('cancelLeaveModal')
            .setAttribute('aria-hidden', 'true');

        document.body.classList.remove('overflow-hidden');
    }


    /*
    |--------------------------------------------------------------------------
    | Leave Cancellation Request Modal
    |--------------------------------------------------------------------------
    */

    function openLeaveCancellationRequestModal(button) {
        const id = button.dataset.cancelId;

        document.getElementById('cancellationRequestEmployee').textContent =
            button.dataset.cancelEmployee || '--';

        document.getElementById('cancellationRequestLeaveType').textContent =
            button.dataset.cancelLeaveType || '--';

        document.getElementById('cancellationRequestFromDate').textContent =
            button.dataset.cancelFromDate || '--';

        document.getElementById('cancellationRequestToDate').textContent =
            button.dataset.cancelToDate || '--';

        document.getElementById('leaveCancellationRequestForm').action =
            "{{ url('leave-cancellation-requests') }}/" + id;

        document.getElementById('leaveCancellationRequestModal')
            .classList.remove('hidden');

        document.getElementById('leaveCancellationRequestModal')
            .setAttribute('aria-hidden', 'false');

        document.body.classList.add('overflow-hidden');
    }

    function closeLeaveCancellationRequestModal() {
        document.getElementById('leaveCancellationRequestModal')
            .classList.add('hidden');

        document.getElementById('leaveCancellationRequestModal')
            .setAttribute('aria-hidden', 'true');

        document.body.classList.remove('overflow-hidden');
    }


    /*
    |--------------------------------------------------------------------------
    | Modal Escape Key
    |--------------------------------------------------------------------------
    */

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeCancelModal();
            closeLeaveCancellationRequestModal();
            closeAllLeaveRowMenus();
        }
    });


    /*
    |--------------------------------------------------------------------------
    | Leave Request Row Dropdowns
    |--------------------------------------------------------------------------
    */

    function closeAllLeaveRowMenus(exceptDropdown = null) {
        document.querySelectorAll('[data-leave-row-dropdown]').forEach((dropdown) => {
            if (exceptDropdown && dropdown === exceptDropdown) {
                return;
            }

            const menu = dropdown.querySelector('[data-leave-row-menu]');

            if (menu) {
                menu.classList.add('hidden');

                menu.style.position = '';
                menu.style.top = '';
                menu.style.left = '';
                menu.style.right = '';
                menu.style.bottom = '';
                menu.style.width = '';
                menu.style.minWidth = '';
                menu.style.visibility = '';
            }

            dropdown.querySelector('[data-leave-row-menu-trigger]')
                ?.setAttribute('aria-expanded', 'false');
        });
    }


    /*
    |--------------------------------------------------------------------------
    | Position Dropdown
    |--------------------------------------------------------------------------
    */

    function positionLeaveRowMenu(trigger, menu) {
        if (!trigger || !menu) {
            return;
        }

        const triggerRect = trigger.getBoundingClientRect();

        const viewportWidth =
            window.innerWidth || document.documentElement.clientWidth || 0;

        const viewportHeight =
            window.innerHeight || document.documentElement.clientHeight || 0;

        const gutter = 8;

        menu.style.position = 'fixed';
        menu.style.right = 'auto';
        menu.style.bottom = 'auto';
        menu.style.top = '0px';
        menu.style.left = '0px';
        menu.style.minWidth = `${Math.round(Math.max(155, triggerRect.width + 115))}px`;
        menu.style.width = 'max-content';

        const menuRect = menu.getBoundingClientRect();

        const menuWidth = menuRect.width;
        const menuHeight = menuRect.height;

        // Align menu to the right of the trigger.
        let left = triggerRect.right - menuWidth;
        let top = triggerRect.bottom + 4;

        // Prevent horizontal overflow.
        if (left < gutter) {
            left = gutter;
        }

        if (left + menuWidth > viewportWidth - gutter) {
            left = Math.max(gutter, viewportWidth - menuWidth - gutter);
        }

        // Open upward if there is insufficient space below.
        if (top + menuHeight > viewportHeight - gutter) {
            top = triggerRect.top - menuHeight - 4;
        }

        // Prevent vertical overflow.
        if (top < gutter) {
            top = gutter;
        }

        menu.style.left = `${Math.round(left)}px`;
        menu.style.top = `${Math.round(top)}px`;
    }


    /*
    |--------------------------------------------------------------------------
    | Bind Dropdown Events
    |--------------------------------------------------------------------------
    */

    let leaveRowMenusBound = false;

    function bindLeaveRowMenus() {
        if (leaveRowMenusBound) {
            return;
        }

        document.addEventListener('click', function (event) {

            // Make sure the click target supports closest().
            if (!(event.target instanceof Element)) {
                return;
            }

            /*
             * Three-dot button click
             */
            const trigger = event.target.closest('[data-leave-row-menu-trigger]');

            if (trigger) {
                event.preventDefault();

                const dropdown = trigger.closest('[data-leave-row-dropdown]');
                const menu = dropdown?.querySelector('[data-leave-row-menu]');

                if (!dropdown || !menu) {
                    return;
                }

                const shouldOpen = menu.classList.contains('hidden');

                // Close other dropdowns.
                closeAllLeaveRowMenus(dropdown);

                if (shouldOpen) {

                    // Temporarily display the menu for measuring.
                    menu.style.position = 'fixed';
                    menu.style.top = '0px';
                    menu.style.left = '0px';
                    menu.style.right = 'auto';
                    menu.style.bottom = 'auto';
                    menu.style.visibility = 'hidden';

                    menu.classList.remove('hidden');

                    // Calculate its correct viewport position.
                    window.requestAnimationFrame(() => {
                        positionLeaveRowMenu(trigger, menu);

                        menu.style.visibility = '';
                    });

                    trigger.setAttribute('aria-expanded', 'true');

                } else {
                    closeAllLeaveRowMenus();
                }

                return;
            }


            /*
             * Click on a dropdown action.
             * Close the dropdown without preventing the action.
             */
            const menuItem = event.target.closest(
                '[data-leave-row-menu] a, [data-leave-row-menu] button'
            );

            if (menuItem) {
                closeAllLeaveRowMenus();
                return;
            }


            /*
             * Click outside the dropdown.
             */
            if (!event.target.closest('[data-leave-row-dropdown]')) {
                closeAllLeaveRowMenus();
            }
        });


        /*
         * Close dropdowns on scroll.
         */
        window.addEventListener('scroll', function () {
            closeAllLeaveRowMenus();
        }, true);


        /*
         * Close dropdowns on resize.
         */
        window.addEventListener('resize', function () {
            closeAllLeaveRowMenus();
        });


        leaveRowMenusBound = true;
    }


    /*
    |--------------------------------------------------------------------------
    | INITIALISE LEAVE ROW DROPDOWNS
    |--------------------------------------------------------------------------
    */

    bindLeaveRowMenus();

</script>

@endsection
