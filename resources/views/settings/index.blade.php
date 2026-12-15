@extends('layouts.master')

@section('page-content')
    <!-- Page starts -->

    <!-- write your code here-->
    @if ($hasSettingsAccess)
        <div class="flex flex-wrap items-center gap-5 dark:bg-darkblack-700">

            @can('role.view')
                <a href="{{ route('roles.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Roles
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('shift.view')
                <a href="{{ route('settings.shifts.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <circle cx="12" cy="12" r="8" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v5l3 2" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Shifts
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('department.view')
                <a href="{{ route('settings.departments.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 20h16" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 20V8h10v12" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 12h4M10 16h4" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Departments
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('designation.view')
                <a href="{{ route('settings.designations.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h9" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h9" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17h9" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h.01M4 12h.01M4 17h.01" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Designations
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('technology.view')
                <a href="{{ route('settings.technologies.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h10v10H7z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 10h4M10 14h4" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 10h1M4 14h1M19 10h1M19 14h1" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Technologies
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('industry.view')
                <a href="{{ route('settings.industries.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <circle cx="12" cy="12" r="8" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 12h16" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4a12 12 0 010 16" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4a12 12 0 000 16" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Industries
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('project_settings.view')
                @php
                    $projectSettingsRoute = route('settings.project-categories.index');
                @endphp
                <a href="{{ $projectSettingsRoute }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 12h10" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 17h7" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 14l3 3-3 3" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Project Settings
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('server_hosting.view')
                <a href="{{ route('settings.hosting-providers.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Server & Hosting
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('task_settings.view')
                <a href="{{ route('settings.task-statuses.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 6h10M10 12h10M10 18h3" />
                                    <rect stroke-linecap="round" stroke-linejoin="round" x="3" y="4" width="4" height="4" rx="1" />
                                    <rect stroke-linecap="round" stroke-linejoin="round" x="3" y="10" width="4" height="4" rx="1" />
                                    <rect stroke-linecap="round" stroke-linejoin="round" x="3" y="16" width="4" height="4" rx="1" />
                                    <circle stroke-linecap="round" stroke-linejoin="round" cx="18" cy="18" r="3" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M18 13.5v1.5M18 21v1.5M13.5 18h1.5M21 18h1.5M14.8 14.8l1 1M21.2 21.2l-1-1M21.2 14.8l-1 1M14.8 21.2l1-1" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Task Settings
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('kpi.view')
                <a href="{{ route('settings.kpis.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <circle cx="12" cy="12" r="3" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 12h1" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 12h1" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v1" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 19v1" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 7l.7-.7" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.3 17.7L7 17" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17l.7.7" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.3 6.3L7 7" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                KPIs
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('checklist_template.view')
                <a href="{{ route('settings.checklists.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Checklists
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('appraisal_settings.view')
                <a href="{{ route('settings.appraisal.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6m3 6V7m3 10v-3M5 20h14M7 4h10a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Appraisals
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('meeting_settings.view')
                <a href="{{ route('settings.meeting-types.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 12.5v2.5l1.5 1.5" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Meeting Settings
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('leave_types.view')
                <a href="{{ route('settings.leave-types.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 5h14a2 2 0 012 2v12a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2z" />
                                </svg>
                            </div>

                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Leave Settings
                            </h3>

                        </div>
                    </div>
                </a>
            @endcan

            @can('report_settings.manage')
                <a href="{{ route('settings.daily-work-reports.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 5h14a2 2 0 012 2v12a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 16l2 2 4-4" />
                                </svg>
                            </div>

                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Report Settings
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            {{-- @can('company_expenses.view')
                <a href="{{ route('settings.expense-payment-modes.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-6h6M3 6h18v12H3z" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Company Expense
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan --}}

            @can('broadcast_settings.view')
                <a href="{{ route('settings.broadcast-categories.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Broadcast Settings
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('smo_settings.view')
                <a href="{{ route('settings.smo-platforms.index') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle cx="6" cy="12" r="3" />
                                    <circle cx="18" cy="5" r="3" />
                                    <circle cx="18" cy="19" r="3" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.6 10.5l6.8-4M8.6 13.5l6.8 4" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">SMO Settings</h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('data_sync_settings.view')
                <a href="{{ route('settings.data-sync.index') }}" class="block group transition duration-300" title="Manage API connections and synchronization settings.">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Data Sync
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('ticket_settings.view')
                <a href="{{ route('settings.ticket-categories.index') }}" class="block group transition duration-300" title="Manage ticket categories and ticket workflow statuses.">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Ticket Settings
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan

            @can('configuration.view')
                <a href="{{ route('settings.configurations.edit') }}" class="block group transition duration-300">
                    <div class="mx-auto max-w-[200px] min-w-[200px] rounded-lg bg-white dark:bg-darkblack-600 p-3 aspect-square hover:shadow-lg hover:-translate-y-1 transition duration-300 cursor-pointer">
                        <div class="flex flex-col items-center justify-center text-center h-full">
                            <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-blue-100 dark:bg-blue-900 shrink-0">
                                <svg class="h-8 w-8 text-blue-600 dark:text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                            </div>
                            <h3 class="mt-2 text-md font-semibold text-bgray-900 dark:text-white">
                                Configurations
                            </h3>
                        </div>
                    </div>
                </a>
            @endcan



        </div>
    @else
        <div class="rounded-xl border border-dashed border-bgray-300 bg-white px-6 py-10 text-center dark:border-darkblack-400 dark:bg-darkblack-600">
            <h3 class="text-xl font-semibold text-red-500 dark:text-red-400">No Settings Access</h3>
            <p class="mt-2 text-md text-bgray-600 dark:text-bgray-300">
                You do not have permission to view any settings sections. Please contact your administrator if you need access.
            </p>
        </div>
    @endif
    <!-- write your code here-->
    <!-- Page ends -->
@endsection
