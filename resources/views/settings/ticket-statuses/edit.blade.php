@extends('layouts.master')

@section('page-content')
    <div class="mb-6 flex flex-wrap items-center gap-3">
        <x-back-button :url="route('settings.ticket-statuses.index')" label="Back" />
    </div>

    <div class="rounded-lg bg-white p-6 dark:bg-darkblack-600">
        <h2 class="mb-4 text-xl font-semibold text-bgray-900 dark:text-bgray-300">Edit Ticket Status</h2>

        <form action="{{ route('settings.ticket-statuses.update', $ticketStatus->id) }}" method="POST" class="space-y-6">
            @csrf
            @method('PUT')
            <div class="grid gap-6 md:grid-cols-2">
                @include('settings.ticket-statuses._form-fields', ['ticketStatus' => $ticketStatus])
            </div>
            <div class="flex justify-end gap-3 border-t border-bgray-200 pt-4 dark:border-darkblack-400">
                <a href="{{ route('settings.ticket-statuses.index') }}" class="rounded-lg border border-bgray-300 bg-white px-4 py-2 text-sm text-bgray-700 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300">Cancel</a>
                <button type="submit" class="rounded-lg bg-success-300 px-4 py-2 text-sm text-white hover:bg-success-400">Update Ticket Status</button>
            </div>
        </form>
    </div>

    @push('scripts')
        @vite('resources/js/settings/ticket-statuses.js')
    @endpush
@endsection
