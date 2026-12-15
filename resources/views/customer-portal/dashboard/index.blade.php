@extends('customer-portal.layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="space-y-6" data-cp-dashboard-root data-cp-dashboard-summary-url="{{ route('customer.dashboard.summary') }}">
        <!-- 1. Summary Tiles: Projects & Tickets -->
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            @include('customer-portal.dashboard.partials.project-counts')
            @include('customer-portal.dashboard.partials.ticket-counts')
        </div>

        <!-- 2. Main Analytics & Urgent Ticket Notifications -->
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
            <!-- Left / Main Charts Column -->
            <div class="space-y-6 xl:col-span-8">
                @include('customer-portal.dashboard.partials.projects-count')

                <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                    @include('customer-portal.dashboard.partials.projects-by-status')
                    @include('customer-portal.dashboard.partials.projects-by-service-type')
                </div>
            </div>

            <!-- Right Sidebar: Urgent Ticket Notifications -->
            <div class="xl:col-span-4">
                @include('customer-portal.dashboard.partials.urgent-tickets')
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset(config('assets.js.chart')) }}"></script>
    @vite('resources/js/customer-portal/dashboard/index.js')
@endpush
