@extends('customer-portal.layouts.app')

@section('title', $project['name'])

@section('breadcrumbs')
    <ol class="flex flex-wrap items-center gap-2">
        <li>
            <a href="{{ route('customer.dashboard') }}" class="transition hover:text-bgray-900 dark:hover:text-white">
                Dashboard
            </a>
        </li>
        <li aria-hidden="true">/</li>
        <li>
            <a href="{{ $backUrl }}" class="transition hover:text-bgray-900 dark:hover:text-white">
                Projects
            </a>
        </li>
        <li aria-hidden="true">/</li>
        <li class="font-medium text-bgray-900 dark:text-white">{{ $project['name'] }}</li>
    </ol>
@endsection

@section('content')
    @php
        $tabsUrlTemplate = route('customer.projects.tabs.show', ['project' => $project['id'], 'tab' => '__TAB__']);
    @endphp

    <section class="space-y-6" data-cp-project-tabs data-project-id="{{ $project['id'] }}" data-default-tab="overview" data-force-initial-tab="overview" data-tabs-url-template="{{ $tabsUrlTemplate }}">
        <div id="cp-project-header">
            @include('customer-portal.projects.partials.header', [
                'project' => $project,
                'backUrl' => $backUrl,
            ])
        </div>

        <div class="rounded-[20px] bg-white px-4 py-4 shadow-sm dark:bg-darkblack-600 xl:px-5 xl:py-5">
            <div class="mb-4 flex flex-col gap-3 border-b border-bgray-200 pb-4 dark:border-darkblack-400 xl:flex-row xl:items-center xl:justify-between">
                <div class="min-w-0 flex-1 overflow-x-auto">
                    <div class="flex min-w-max items-center gap-5">
                        <button type="button" data-cp-project-tab-trigger="overview" class="border-b-2 border-success-300 pb-2.5 text-[15px] font-semibold text-bgray-700 transition dark:text-bgray-300">
                            Overview
                        </button>

                        <button type="button" data-cp-project-tab-trigger="timelines" class="border-b-2 border-transparent pb-2.5 text-[15px] font-semibold text-bgray-700 transition dark:text-bgray-300">
                            Timelines
                        </button>

                        <button type="button" data-cp-project-tab-trigger="history" class="border-b-2 border-transparent pb-2.5 text-[15px] font-semibold text-bgray-700 transition dark:text-bgray-300">
                            History
                        </button>

                        <button type="button" data-cp-project-tab-trigger="tickets" class="border-b-2 border-transparent pb-2.5 text-[15px] font-semibold text-bgray-700 transition dark:text-bgray-300">
                            Tickets
                        </button>
                    </div>
                </div>
            </div>

            <div data-cp-project-tab-panels>
                <div data-cp-project-tab-panel="overview" data-loaded="true">
                    @include('customer-portal.projects.partials.tabs.overview', [
                        'project' => $project,
                    ])
                </div>
                <div data-cp-project-tab-panel="timelines" data-loaded="false" class="hidden"></div>
                <div data-cp-project-tab-panel="history" data-loaded="false" class="hidden"></div>
                <div data-cp-project-tab-panel="tickets" data-loaded="false" class="hidden"></div>
            </div>
        </div>
    </section>

    @include('customer-portal.tickets.partials.ticket-form-modal')
@endsection
