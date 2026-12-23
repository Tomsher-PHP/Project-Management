@extends('layouts.master')

@php
    $tabs = [
        [
            'key' => 'platforms',
            'label' => 'Social Media Platforms',
            'url' => route('settings.smo-platforms.index'),
            'permission' => 'smo_settings.view',
        ],
        [
            'key' => 'content-types',
            'label' => 'Content Types',
            'url' => route('settings.smo-content-types.index'),
            'permission' => 'smo_settings.view',
        ],
        [
            'key' => 'statuses',
            'label' => 'Statuses',
            'url' => route('settings.smo-statuses.index'),
            'permission' => 'smo_settings.view',
        ],
    ];
@endphp

@section('page-content')

    <div class="mb-6 flex flex-wrap items-center gap-3">

        <x-back-button :url="route('settings.index')" label="Back" />

        @can($createPermission)
            <x-button.create-button
                type="button"
                class="modal-open"
                data-target="#multi-step-modal"
                data-module="{{ $entityLabel }}"
                data-url="{{ $storeRoute }}"
                data-method="POST"
                data-sort_order="{{ $nextSortOrder }}"
                :label="$entityLabel" />
        @endcan

        <x-filters.button />

    </div>

    <div class="2xl:flex 2xl:space-x-[48px]">
        <section class="mb-6 2xl:mb-0 2xl:flex-1">

            <div class="w-full rounded-lg bg-white px-[24px] py-[20px] dark:bg-darkblack-600">

                <!-- Tabs -->
                <div class="mb-6 flex flex-wrap gap-3 border-b border-bgray-300 pb-4 dark:border-darkblack-400">

                    @foreach ($tabs as $tab)
                        @can($tab['permission'])
                            @php
                                $isActiveTab = $currentTab === $tab['key'];
                            @endphp

                            <a href="{{ $tab['url'] }}"
                                class="{{ $isActiveTab
                                    ? 'bg-success-300 text-white shadow-sm'
                                    : 'border border-bgray-200 bg-bgray-50 text-bgray-700 hover:border-success-300 hover:text-success-400 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-50 dark:hover:border-success-300 dark:hover:text-success-300' }}
                                    inline-flex items-center rounded-lg px-4 py-2 text-sm font-semibold transition duration-200">

                                {{ $tab['label'] }}

                            </a>
                        @endcan
                    @endforeach

                </div>

                <!-- Table -->
                <div class="flex flex-col space-y-5">

                    <div class="table-content w-full overflow-x-auto">

                        <table class="w-full relative">

                            <tr class="border-b border-bgray-300 dark:border-darkblack-400">

                                <td class="pr-6 py-5 whitespace-nowrap">
                                    <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">
                                        #
                                    </span>
                                </td>

                                <td class="px-6 py-5 whitespace-nowrap">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <x-sorting.sortable-column
                                            column="name"
                                            label="Name" />
                                    </div>
                                </td>

                                <td class="px-6 py-5 whitespace-nowrap">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <x-sorting.sortable-column
                                            column="sort_order"
                                            label="Sort Order" />
                                    </div>
                                </td>

                                <td class="px-6 py-5 whitespace-nowrap">
                                    <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">
                                        Is Active
                                    </span>
                                </td>

                                <td class="pl-6 py-5 whitespace-nowrap text-right">
                                    <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">
                                        Actions
                                    </span>
                                </td>

                            </tr>

                            @php
                                $startNumber = ($records->currentPage() - 1) * $records->perPage();
                            @endphp

                            @forelse ($records as $record)

                                <tr class="border-b border-bgray-300 dark:border-darkblack-400 {{ config('assets.classes.table_row_hover') }}">

                                    <!-- Serial Number -->
                                    <td class="pr-6 py-5 whitespace-nowrap">
                                        <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">
                                            {{ $startNumber + $loop->iteration }}
                                        </span>
                                    </td>

                                    <!-- Name, Code and Icon -->
                                    <td class="px-6 py-5 whitespace-nowrap">

                                        <div class="flex items-center gap-3">

                                            @if ($currentTab === 'platforms')

                                                <div class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-bgray-200 bg-white dark:border-darkblack-400">

                                                    @if ($record->icon)

                                                        <img
                                                            src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($record->icon) }}"
                                                            alt="{{ $record->name }}"
                                                            class="h-6 w-6 object-contain">

                                                    @else

                                                        <span class="text-sm font-semibold uppercase text-bgray-600">
                                                            {{ \Illuminate\Support\Str::substr($record->name, 0, 1) }}
                                                        </span>

                                                    @endif

                                                </div>

                                            @elseif ($currentTab === 'statuses')

                                                <span
                                                    class="inline-block h-3.5 w-3.5 shrink-0 rounded-full"
                                                    style="background-color: {{ preg_match('/^#[0-9a-fA-F]{6}$/', $record->color ?? '')
                                                        ? $record->color
                                                        : '#64748B' }}">
                                                </span>

                                            @endif

                                            <div>

                                                <p class="text-base font-semibold text-bgray-900 dark:text-white">
                                                    {{ $record->name }}
                                                </p>

                                                <p class="mt-1 text-sm font-medium text-bgray-700 dark:text-bgray-300">
                                                    {{ $record->code }}
                                                </p>

                                                @if ($currentTab === 'statuses' && $record->is_system)
                                                    <p class="mt-1 text-xs text-bgray-500 dark:text-bgray-400">
                                                        System Status
                                                    </p>
                                                @endif

                                            </div>

                                        </div>

                                    </td>

                                    <!-- Sort Order -->
                                    <td class="px-6 py-5 whitespace-nowrap">
                                        <div class="flex w-full items-center text-center">

                                            <span class="block rounded-md bg-success-50 px-4 py-1.5 text-sm font-semibold leading-[22px] text-success-400 dark:bg-darkblack-500 dark:text-bgray-50">
                                                {{ $record->sort_order }}
                                            </span>

                                        </div>
                                    </td>

                                    <!-- Status -->
                                    <td class="px-6 py-5 whitespace-nowrap">

                                        <div class="flex w-full items-center">

                                            <x-status-toggle
                                                :model="$record"
                                                :route="$toggleRoute"
                                                entity="{{ \Illuminate\Support\Str::snake($entityLabel) }}"
                                                :permission="$togglePermission" />

                                        </div>

                                    </td>

                                    <!-- Actions -->
                                    <td class="pl-6 py-5 whitespace-nowrap text-right">

                                        <div class="flex items-center justify-end space-x-3">

                                            @can($editPermission)

                                               @php
                                                    $editData = [
                                                        'data-name' => $record->name,
                                                        'data-code' => $record->code,
                                                        'data-sort_order' => (int) $record->sort_order,
                                                    ];

                                                    if ($currentTab === 'platforms') {

                                                        $editData['data-icon-url'] = $record->icon
                                                            ? \Illuminate\Support\Facades\Storage::disk('public')->url($record->icon)
                                                            : '';

                                                    } elseif ($currentTab === 'statuses') {

                                                        $editData['data-color'] = $record->color;
                                                    }
                                                @endphp

                                                <x-edit-button
                                                    action="javascript:void(0)"
                                                    class="edit-record"
                                                    data-modal="multi-step-modal"
                                                    data-url="{{ route($updateRouteName, $record->id) }}"
                                                    data-method="PUT"
                                                    data-module="{{ $entityLabel }}"
                                                    title="Edit {{ $entityLabel }}"
                                                    :attributes="new \Illuminate\View\ComponentAttributeBag($editData)" />

                                            @endcan

                                            @can($deletePermission)
                                                @unless ($currentTab === 'statuses' && $record->is_system)
                                                    <x-delete-form
                                                        :action="route($destroyRouteName, $record->id)" />
                                                @endunless
                                            @endcan
                                        </div>

                                    </td>

                                </tr>

                            @empty

                                <x-table-no-data
                                    :col-span="5"
                                    :message="'No ' . strtolower($entityPluralLabel) . ' found.'" />

                            @endforelse

                        </table>

                    </div>

                    <!-- Pagination -->
                    <x-pagination
                        :paginator="$records"
                        :per-page="$perPage" />

                </div>

            </div>

        </section>
    </div>

    <!-- Create / Edit Modal -->
    <x-form-modal
        modalId="multi-step-modal"
        :module="$entityLabel"
        formId="smoSettingsForm"
        :action="$storeRoute"
        :button="'Create ' . $entityLabel">

        <!-- Name -->
        <div>

            <label class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">
                Name <x-red-star />
            </label>

            <input
                type="text"
                name="name"
                maxlength="{{ $currentTab === 'statuses' ? 100 : 150 }}"
                class="w-full rounded-lg border border-gray-300 p-2 focus:border focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
                data-auto-code-source
                required>

        </div>

        <!-- Code -->
        <div>

            <label class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">
                Code <x-red-star />
            </label>

            <input
                type="text"
                name="code"
                maxlength="{{ $currentTab === 'statuses' ? 60 : 100 }}"
                class="w-full rounded-lg border border-gray-300 p-2 focus:border focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
                data-auto-code-target
                required>

            <p class="mt-1 text-xs text-bgray-500 dark:text-bgray-300">
                The code is assigned during creation and remains unchanged when editing.
            </p>

        </div>

        @if ($currentTab === 'platforms')
            <div>
                <label class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">
                    Platform Icon
                </label>

                <!-- Existing / Selected Icon Preview -->
                <div id="platform-icon-preview-wrapper" class="hidden mb-3">

                    <div class="flex items-center gap-3">

                        <div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-bgray-200 bg-white dark:border-darkblack-400">

                            <img
                                id="platform-icon-preview"
                                alt="Platform Icon"
                                class="h-5 w-5 object-contain">

                        </div>

                        <span
                            id="platform-icon-preview-label"
                            class="text-sm text-bgray-600 dark:text-bgray-300">
                            Current Icon
                        </span>

                    </div>

                </div>

                <!-- Upload Icon -->
                <input
                    type="file"
                    name="icon"
                    id="icon"
                    accept=".svg,.jpg,.jpeg,.png,.webp"
                    class="w-full rounded-lg border border-gray-300 p-2 text-sm focus:border-success-300 focus:ring-0 file:mr-4 file:rounded-md file:border-0 file:bg-success-50 file:px-4 file:py-2 file:text-sm file:font-medium file:text-success-400 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white">

                <p class="mt-2 text-xs text-bgray-600 dark:text-bgray-300">
                    Recommended: SVG or 128 × 128 px image.
                    Allowed formats: SVG, JPG, PNG and WEBP.
                    Maximum size: 1 MB.
                </p>

                <p class="mt-1 text-xs text-bgray-600 dark:text-bgray-300">
                    Leave empty when editing to retain the existing icon.
                </p>

            </div>
        @endif

        @if ($currentTab === 'statuses')

            <div>

                <label class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">
                    Status Color <x-red-star />
                </label>

                <div class="flex items-center gap-3">

                    <input
                        type="color"
                        name="color"
                        id="smo_status_color"
                        value="#64748B"
                        required
                        class="h-10 w-16 cursor-pointer rounded-lg border border-gray-300 bg-white p-1 dark:border-darkblack-400 dark:bg-darkblack-500">

                    <span
                        id="smo_status_color_value"
                        class="text-sm font-medium text-bgray-700 dark:text-bgray-300">

                        #64748B

                    </span>

                </div>

            </div>

        @endif
        <!-- Sort Order -->
        <div>

            <label class="mb-2.5 flex items-center gap-1.5 text-left text-sm text-bgray-700 dark:text-bgray-50">

                <span>Sort Order <x-red-star /></span>

                <span class="group relative inline-flex cursor-help">

                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        class="h-4 w-4 text-bgray-600 transition group-hover:text-success-300"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="1.8">

                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.852l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />

                    </svg>

                    <span class="pointer-events-none absolute bottom-full left-0 z-20 mb-2 hidden w-60 rounded-lg bg-bgray-600 px-3 py-2.5 text-sm font-medium leading-6 text-white shadow-lg group-hover:block">

                        Lower numbers appear earlier in lists and selection menus.

                    </span>

                </span>

            </label>

            <input
                type="number"
                name="sort_order"
                min="0"
                max="{{ $currentTab === 'statuses' ? 10000 : 4294967295 }}"
                class="w-full rounded-lg border border-gray-300 p-2 focus:border focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
                required>

        </div>

    </x-form-modal>

    <!-- Filters -->
    <x-filters.drawer>

        <x-filters.input-search
            name="search"
            :label="$entityLabel . ' Name'" />

        <x-filters.select
            name="status"
            label="Is Active"
            :options="[
                1 => 'Active',
                0 => 'Inactive',
            ]" />

    </x-filters.drawer>

    @if ($currentTab === 'platforms')
    <script>
        document.addEventListener('DOMContentLoaded', function () {

            const modal = document.getElementById('multi-step-modal');
            const iconInput = document.getElementById('icon');
            const preview = document.getElementById('platform-icon-preview');
            const previewWrapper = document.getElementById('platform-icon-preview-wrapper');
            const previewLabel = document.getElementById('platform-icon-preview-label');

            if (!modal || !iconInput || !preview || !previewWrapper || !previewLabel) {
                return;
            }

            let existingIconUrl = '';
            let objectUrl = null;

            function showPreview(url, label = 'Current Icon') {

                if (url) {
                    preview.src = url;
                    previewLabel.textContent = label;
                    previewWrapper.classList.remove('hidden');
                } else {
                    preview.removeAttribute('src');
                    previewWrapper.classList.add('hidden');
                }
            }

            function clearSelectedPreview() {
                if (objectUrl) {
                    URL.revokeObjectURL(objectUrl);
                    objectUrl = null;
                }
            }

            document.addEventListener('click', function (event) {

                const editButton = event.target.closest(
                    '.edit-record[data-modal="multi-step-modal"]'
                );

                const createButton = event.target.closest(
                    '.modal-open[data-target="#multi-step-modal"]'
                );

                // Edit Platform
                if (editButton) {

                    clearSelectedPreview();

                    existingIconUrl = editButton.dataset.iconUrl || '';

                    iconInput.value = '';

                    showPreview(existingIconUrl, 'Current Icon');
                }

                // Create Platform
                if (createButton) {

                    clearSelectedPreview();

                    existingIconUrl = '';

                    iconInput.value = '';

                    showPreview('');
                }
            });

            // Preview newly selected image
            iconInput.addEventListener('change', function () {

                clearSelectedPreview();

                const file = this.files[0];

                if (file) {

                    objectUrl = URL.createObjectURL(file);

                    showPreview(objectUrl, 'New Icon');

                } else {

                    showPreview(existingIconUrl, 'Current Icon');
                }
            });
        });
    </script>
@endif

@if ($currentTab === 'statuses')

    <script>
        document.addEventListener('DOMContentLoaded', function () {

            const colorInput = document.getElementById('smo_status_color');

            const colorLabel = document.getElementById(
                'smo_status_color_value'
            );

            if (!colorInput || !colorLabel) {
                return;
            }

            function setColor(color = '#64748B') {

                const validColor = /^#[0-9a-fA-F]{6}$/.test(color)
                    ? color
                    : '#64748B';

                colorInput.value = validColor;
                colorLabel.textContent = validColor.toUpperCase();
            }

            colorInput.addEventListener('input', function () {

                colorLabel.textContent = this.value.toUpperCase();

            });

            document.addEventListener('click', function (event) {

                const editButton = event.target.closest(
                    '.edit-record[data-modal="multi-step-modal"]'
                );

                const createButton = event.target.closest(
                    '.modal-open[data-target="#multi-step-modal"]'
                );

                if (editButton) {

                    const color = editButton.dataset.color || '#64748B';

                    setTimeout(() => setColor(color), 0);

                } else if (createButton) {

                    setTimeout(() => setColor(), 0);

                }

            });

        });
    </script>

@endif
@endsection