@extends('customer-portal.layouts.app')

@section('title', 'Projects')

@section('breadcrumbs')
    <ol class="flex items-center gap-2">
        <li>
            <a href="{{ route('customer.dashboard') }}" class="transition hover:text-bgray-900 dark:hover:text-white">
                Dashboard
            </a>
        </li>
        <li aria-hidden="true">/</li>
        <li class="font-medium text-bgray-900 dark:text-white">Projects</li>
    </ol>
@endsection

@section('content')
    <div class="space-y-6">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-bgray-900 dark:text-white">
                    Projects
                </h1>
                <p class="mt-1 text-sm text-bgray-600 dark:text-bgray-300">
                    View your account's active and completed projects, current stages, and expected delivery dates.
                </p>
            </div>
        </div>

        @include('customer-portal.projects.partials.summary-cards', ['summary' => $summary])

        @include('customer-portal.projects.partials.filters', [
            'filters' => $filters,
            'filterOptions' => $filterOptions,
            'perPageOptions' => $perPageOptions,
        ])

        @include('customer-portal.projects.partials.list', [
            'projects' => $projects,
            'hasAnyProjects' => $hasAnyProjects,
            'filters' => $filters,
        ])
    </div>
@endsection
