@php
    $filterParams = request()->except(['columns', 'page', 'per_page']);

    $renderHiddenInput = function ($name, $value) use (&$renderHiddenInput) {
        if (is_array($value)) {
            $isList = array_is_list($value);

            foreach ($value as $nestedKey => $nestedValue) {
                $nextName = $name . ($isList ? '[]' : '[' . $nestedKey . ']');
                $renderHiddenInput($nextName, $nestedValue);
            }

            return;
        }

        if ($value !== null && $value !== '') {
            echo '<input type="hidden" name="' . e($name) . '" value="' . e((string) $value) . '">';
        }
    };
@endphp

<div class="fixed inset-0 z-[80] hidden overflow-y-auto" data-customer-export-modal aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="customer-export-modal-title">
    <div class="fixed inset-0 bg-gray-500/70 dark:bg-bgray-900/70" data-customer-export-close></div>

    <div class="relative flex min-h-full items-center justify-center p-4 sm:p-6">
        <div class="relative z-10 w-full max-w-3xl overflow-hidden rounded-[8px] bg-white shadow-xl dark:bg-darkblack-600" data-customer-export-dialog>
            <div class="flex items-center justify-between border-b border-bgray-200 px-5 py-4 dark:border-darkblack-400">
                <div>
                    <h3 id="customer-export-modal-title" class="text-lg font-bold text-bgray-900 dark:text-white">Export Customers</h3>
                    <p class="mt-1 text-sm text-bgray-600 dark:text-bgray-300">Select the columns to include in the Excel export.</p>
                </div>
                <button type="button" data-customer-export-close class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-bgray-100 text-bgray-700 transition hover:text-error-300 dark:bg-darkblack-500 dark:text-bgray-300" aria-label="Close export modal">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <path d="M18 6L6 18M6 6L18 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                </button>
            </div>

            <form method="GET" action="{{ route('customers.export') }}" data-customer-export-form class="flex flex-col">
                @foreach ($filterParams as $key => $value)
                    @php
                        $renderHiddenInput($key, $value);
                    @endphp
                @endforeach

                <div class="max-h-[70vh] space-y-6 overflow-y-auto p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-bgray-200 bg-bgray-50 px-4 py-3 dark:border-darkblack-400 dark:bg-darkblack-500">
                        <span class="text-xs font-medium text-bgray-600 dark:text-bgray-300">
                            Mandatory columns remain selected and locked.
                        </span>
                        <div class="flex items-center gap-2">
                            <button type="button" data-customer-export-select-all class="rounded-md border border-bgray-300 bg-white px-3 py-1.5 text-xs font-semibold text-bgray-700 transition hover:border-success-300 hover:text-success-400 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-300 dark:hover:border-success-300 dark:hover:text-success-300">
                                Select All
                            </button>
                            <button type="button" data-customer-export-deselect-all class="rounded-md border border-bgray-300 bg-white px-3 py-1.5 text-xs font-semibold text-bgray-700 transition hover:border-error-300 hover:text-error-300 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-300 dark:hover:border-error-300 dark:hover:text-error-300">
                                Deselect All
                            </button>
                        </div>
                    </div>

                    @foreach ($exportColumnGroups as $groupKey => $group)
                        <div>
                            <h4 class="mb-3 text-sm font-bold uppercase tracking-wide text-bgray-700 dark:text-bgray-300">
                                {{ $group['label'] }}
                            </h4>

                            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($group['columns'] as $columnKey => $column)
                                    @php
                                        $isMandatory = !empty($column['mandatory']);
                                        $checkboxId = 'export_col_' . $columnKey;
                                    @endphp

                                    <label for="{{ $checkboxId }}" class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2.5 text-sm transition {{ $isMandatory ? 'cursor-not-allowed border-bgray-200 bg-bgray-50 text-bgray-700 dark:border-darkblack-400 dark:bg-darkblack-500/70 dark:text-bgray-200' : 'cursor-pointer border-bgray-200 bg-white text-bgray-800 hover:border-success-300 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300 dark:hover:border-success-300' }}">
                                        <span class="flex min-w-0 items-center gap-2.5">
                                            <input id="{{ $checkboxId }}" type="checkbox" name="columns[]" value="{{ $columnKey }}" checked @disabled($isMandatory) @if ($isMandatory) data-mandatory="true" @endif class="h-4 w-4 rounded border-bgray-300 text-success-300 focus:ring-success-300 disabled:cursor-not-allowed disabled:opacity-70 dark:border-darkblack-400 dark:bg-darkblack-600">
                                            <span class="truncate font-medium">{{ $column['heading'] }}</span>
                                        </span>

                                        @if ($isMandatory)
                                            <span class="inline-flex shrink-0 items-center gap-1 rounded bg-bgray-200 px-1.5 py-0.5 text-[11px] font-semibold text-bgray-600 dark:bg-darkblack-400 dark:text-bgray-300" title="Mandatory column">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 11h14a1 1 0 011 1v8a1 1 0 01-1 1H5a1 1 0 01-1-1v-8a1 1 0 011-1z" />
                                                </svg>
                                                <span>Locked</span>
                                            </span>
                                        @endif
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-bgray-200 px-5 py-4 dark:border-darkblack-400">
                    <button type="button" data-customer-export-close class="rounded-lg border border-bgray-300 bg-white px-5 py-2 text-sm font-semibold text-bgray-700 transition hover:bg-bgray-100 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-50">
                        Cancel
                    </button>
                    <button type="submit" data-customer-export-submit class="inline-flex items-center gap-2 rounded-lg bg-success-300 px-5 py-2 text-sm font-semibold text-white transition hover:bg-success-400 disabled:cursor-not-allowed disabled:opacity-60">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 12l-4-4m4 4l4-4" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 20h16" />
                        </svg>
                        <span data-customer-export-submit-label>Export</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
