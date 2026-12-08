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
        @include('customer-portal.projects.partials.summary-cards', [
            'summary' => $summary,
            'filters' => $filters,
        ])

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
