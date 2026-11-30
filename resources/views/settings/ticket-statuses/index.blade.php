@extends('layouts.master')

@section('page-content')
    <div class="mb-6 flex flex-wrap items-center gap-3">
        <x-back-button :url="route('settings.index')" label="Back" />

        @can('ticket_settings.create')
            <x-button.create-button type="button"
                class="modal-open"
                data-target="#multi-step-modal"
                data-module="Ticket Status"
                data-url="{{ route('settings.ticket-statuses.store') }}"
                data-method="POST"
                data-sort_order="{{ $nextSortOrder }}"
                data-color="#3B82F6"
                data-type="{{ \App\Models\TicketStatus::TYPE_OPEN }}"
                label="Ticket Status" />
        @endcan

        <x-filters.button />
    </div>

    <div class="2xl:flex 2xl:space-x-[48px]">
        <section class="mb-6 2xl:mb-0 2xl:flex-1">
            <div class="w-full rounded-lg bg-white px-[24px] py-[20px] dark:bg-darkblack-600">
                @include('settings.ticket-tabs', ['currentTab' => 'statuses'])

                <div class="mb-4">
                    <h2 class="text-lg font-semibold text-bgray-900 dark:text-bgray-300">Ticket Statuses</h2>
                    <p class="text-sm text-bgray-600 dark:text-bgray-300">Configure ticket statuses and manage ticket workflow classifications.</p>
                </div>

                <div class="flex flex-col space-y-5">
                    <div class="table-content w-full overflow-x-auto">
                        <table class="w-full">
                            <tr class="border-b border-bgray-300 dark:border-darkblack-400">
                                <td class="px-4 py-5 xl:px-0">
                                    <span class="text-base font-medium text-bgray-600 dark:text-bgray-300">#</span>
                                </td>
                                <td class="inline-block w-[240px] px-6 py-5 lg:w-auto xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <x-sorting.sortable-column column="name" label="Name" />
                                    </div>
                                </td>
                                <td class="px-6 py-5 xl:w-[120px] xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <x-sorting.sortable-column column="code" label="Code" />
                                    </div>
                                </td>
                                <td class="px-6 py-5 xl:w-[165px] xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <x-sorting.sortable-column column="type" label="Type" />
                                    </div>
                                </td>
                                <td class="px-6 py-5 xl:w-[130px] xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <x-sorting.sortable-column column="sort_order" label="Sort Order" />
                                    </div>
                                </td>
                                <td class="px-6 py-5 xl:w-[120px] xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <x-sorting.sortable-column column="is_default" label="Default" />
                                    </div>
                                </td>
                                <td class="px-6 py-5 xl:w-[120px] xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <span class="text-base font-medium text-bgray-600 dark:text-bgray-300">Status</span>
                                    </div>
                                </td>
                                <td class="px-6 py-5 xl:w-[130px] xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <span class="text-base font-medium text-bgray-600 dark:text-bgray-300">Actions</span>
                                    </div>
                                </td>
                            </tr>
                            @php
                                $startNumber = ($ticketStatuses->currentPage() - 1) * $ticketStatuses->perPage();
                            @endphp
                            @forelse ($ticketStatuses as $ticketStatus)
                                @php
                                    $isProtected = $ticketStatus->is_system || $ticketStatus->is_default;
                                @endphp
                                <tr class="border-b border-bgray-300 dark:border-darkblack-400 {{ config('assets.classes.table_row_hover') }}">
                                    <td class="px-4 py-5 xl:px-0">
                                        <span class="text-base font-medium text-bgray-600 dark:text-bgray-300">{{ $startNumber + $loop->iteration }}</span>
                                    </td>
                                    <td class="px-6 py-5 xl:px-0">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <span class="inline-flex h-3 w-3 shrink-0 rounded-full border border-bgray-200 dark:border-darkblack-400" style="background-color: {{ $ticketStatus->color ?: '#E5E7EB' }}"></span>
                                            <div class="flex flex-wrap items-center gap-2">
                                                <p class="text-base font-semibold text-bgray-900 dark:text-bgray-300">
                                                    {{ $ticketStatus->name }}
                                                </p>
                                                @if ($ticketStatus->is_system)
                                                    <span class="inline-flex rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-[0.08em] text-warning-600 dark:bg-warning-900/30 dark:text-warning-200">
                                                        System
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-5 xl:px-0">
                                        <span class="text-sm font-medium text-bgray-700 dark:text-bgray-300">
                                            {{ $ticketStatus->code ?: '--' }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-5 xl:px-0">
                                        <span class="inline-flex rounded-full bg-bgray-100 px-3 py-1 text-xs font-semibold text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-300">
                                            {{ $ticketStatus->type_label }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-5 xl:w-[130px] xl:px-0">
                                        <div class="flex w-full items-center">
                                            <span class="block rounded-md bg-success-50 px-4 py-1.5 text-sm font-semibold leading-[22px] text-success-400 dark:bg-darkblack-500 dark:text-bgray-300">{{ $ticketStatus->sort_order }}</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-5 xl:w-[120px] xl:px-0">
                                        @if ($ticketStatus->is_default)
                                            <span class="inline-flex rounded-full bg-success-50 px-2.5 py-1 text-xs font-bold uppercase tracking-[0.06em] text-success-400 dark:bg-darkblack-500 dark:text-success-300">
                                                Default
                                            </span>
                                        @else
                                            <span class="text-sm text-bgray-600 dark:text-bgray-300">--</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-5 xl:w-[120px] xl:px-0">
                                        <div class="flex w-full items-center" @if ($isProtected) title="{{ $ticketStatus->is_system ? 'System statuses cannot be deactivated.' : 'The default status cannot be deactivated.' }}" @endif>
                                            <x-status-toggle :model="$ticketStatus"
                                                route="settings.ticket-statuses.toggleStatus"
                                                entity="ticket_status"
                                                permission="ticket_settings.status_change" />
                                        </div>
                                    </td>
                                    <td class="px-6 py-5 xl:w-[130px] xl:px-0">
                                        <div class="flex w-full items-center space-x-2">
                                            @can('ticket_settings.edit')
                                                <x-edit-button action="javascript:void(0)"
                                                    class="edit-record"
                                                    data-modal="multi-step-modal"
                                                    data-url="{{ route('settings.ticket-statuses.update', $ticketStatus->id) }}"
                                                    data-name="{{ $ticketStatus->name }}"
                                                    data-type="{{ $ticketStatus->type }}"
                                                    data-color="{{ $ticketStatus->color }}"
                                                    data-sort_order="{{ $ticketStatus->sort_order }}"
                                                    data-is_default="{{ (int) $ticketStatus->is_default }}"
                                                    data-is_system="{{ (int) $ticketStatus->is_system }}"
                                                    data-is_active="{{ (int) $ticketStatus->is_active }}"
                                                    data-method="PUT"
                                                    data-module="Ticket Status"
                                                    title="Edit Ticket Status" />
                                            @endcan
                                            @can('ticket_settings.delete')
                                                @if (!$isProtected)
                                                    <x-delete-form :action="route('settings.ticket-statuses.destroy', $ticketStatus->id)" />
                                                @endif
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <x-table-no-data :col-span="8" message="No ticket statuses found." />
                            @endforelse
                        </table>
                    </div>
                    <x-pagination :paginator="$ticketStatuses" :per-page="$perPage" />
                </div>
            </div>
        </section>
    </div>

    <x-form-modal modalId="multi-step-modal"
        module="Ticket Status"
        formId="ticketStatusForm"
        action="{{ route('settings.ticket-statuses.store') }}"
        button="Create Ticket Status">
        @include('settings.ticket-statuses._form-fields')
    </x-form-modal>

    <x-filters.drawer>
        <x-filters.input-search name="search" label="Search Name or Code" />
        <div class="flex flex-col gap-2">
            <label for="filter_ticket_status_type" class="text-sm font-medium text-bgray-700 dark:text-bgray-300">
                Type
            </label>
            <select name="type" id="filter_ticket_status_type" class="tom-select-no-search w-full" data-sort="0">
                <option value="" {{ request()->filled('type') ? '' : 'selected' }}>All</option>
                @foreach ($types as $typeValue => $typeLabel)
                    <option value="{{ $typeValue }}" {{ request('type') === $typeValue ? 'selected' : '' }}>{{ $typeLabel }}</option>
                @endforeach
            </select>
        </div>
        <x-filters.select name="is_active" label="Status" :options="[
            1 => 'Active',
            0 => 'Inactive',
        ]" />
    </x-filters.drawer>

    @push('scripts')
        @vite('resources/js/settings/ticket-statuses.js')
    @endpush
@endsection
