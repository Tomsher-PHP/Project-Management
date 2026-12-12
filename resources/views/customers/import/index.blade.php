@extends('layouts.master')

@section('page-content')
    <!-- Page Header & Module Selector Card -->
    <div class="mb-6 rounded-lg border border-bgray-200 bg-white p-6 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600 sm:p-7">
        <div class="flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
            <div class="shrink-0 mt-1">
                <x-back-button :url="route('customers.index')" />
            </div>

            <!-- Module Selector -->
            <div class="flex w-full items-center gap-4">
                <label class="shrink-0 whitespace-nowrap text-md font-semibold text-bgray-700 dark:text-bgray-300">
                    Choose a Module :
                </label>
                <div class="min-w-0 flex-1 lg:w-80 lg:flex-none">
                    <select id="import-module-selector" name="module" onchange="if(this.value) { window.location.href = '{{ route('customers.import.index') }}?module=' + encodeURIComponent(this.value); }" class="tom-select-no-search w-full" placeholder="Select Import Module">
                        @foreach ($availableModules as $key => $module)
                            <option value="{{ $key }}" @selected($selectedModuleKey === $key)>
                                {{ $module['label'] }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- Selected Module Content Area -->
    <div class="w-full">
        @if ($selectedModule && !empty($selectedModule['view_partial']))
            @includeIf($selectedModule['view_partial'], [
                'module' => $selectedModule,
            ])
        @elseif ($selectedModule)
            <div class="rounded-lg border border-bgray-200 bg-white p-12 text-center dark:border-darkblack-400 dark:bg-darkblack-600">
                <h3 class="text-lg font-semibold text-bgray-900 dark:text-white">
                    {{ $selectedModule['label'] }}
                </h3>
                @if (!empty($selectedModule['description']))
                    <p class="mt-2 text-sm text-bgray-600 dark:text-bgray-300">
                        {{ $selectedModule['description'] }}
                    </p>
                @endif
            </div>
        @else
            <div class="rounded-lg border border-bgray-200 bg-white p-12 text-center dark:border-darkblack-400 dark:bg-darkblack-600">
                <p class="text-base font-medium text-bgray-600 dark:text-bgray-300">
                    No import module is currently selected. Please choose a module from the dropdown above.
                </p>
            </div>
        @endif
    </div>
@endsection
