<div class="space-y-6">

    <!-- Module Overview & Template Card -->
    <div class="rounded-lg border border-bgray-200 bg-white p-6 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-xl font-bold text-bgray-900 dark:text-white">
                    {{ $module['label'] ?? 'Customer Mapping Import' }}
                </h3>

                @if (!empty($module['description']))
                    <p class="mt-1 text-sm text-bgray-600 dark:text-bgray-300">
                        {{ $module['description'] }}
                    </p>
                @endif

                <!-- Minimal Single-Row Import Steps -->
                <div class="mt-2.5 flex items-center gap-3 text-xs text-bgray-600 dark:text-bgray-300 flex-wrap">
                    <span class="inline-flex items-center gap-1.5 font-medium">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-success-50 text-[11px] font-bold text-success-500 ring-1 ring-inset ring-success-500/20 dark:bg-darkblack-500 dark:text-success-400">1</span>
                        Download Template
                    </span>
                    <svg class="h-3 w-3 text-bgray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                    <span class="inline-flex items-center gap-1.5 font-medium">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-success-50 text-[11px] font-bold text-success-500 ring-1 ring-inset ring-success-500/20 dark:bg-darkblack-500 dark:text-success-400">2</span>
                        Fill Mapping Details
                    </span>
                    <svg class="h-3 w-3 text-bgray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                    <span class="inline-flex items-center gap-1.5 font-medium">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-success-50 text-[11px] font-bold text-success-500 ring-1 ring-inset ring-success-500/20 dark:bg-darkblack-500 dark:text-success-400">3</span>
                        Upload &amp; Import
                    </span>
                </div>
            </div>

            <!-- Template Download Action -->
            <div class="flex-shrink-0">
                @if (!empty($module['has_template']))
                    <a href="{{ route('customers.import.template', $module['key']) }}" class="inline-flex items-center gap-2 rounded-lg border border-success-300 bg-success-300 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition duration-200 hover:border-success-400 hover:bg-success-400 focus:outline-none focus:ring-2 focus:ring-success-300 dark:border-success-400 dark:bg-success-400 dark:hover:bg-success-500">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 12l-4-4m4 4l4-4" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 20h16" />
                        </svg>
                        <span>Download Excel Template</span>
                    </a>
                @else
                    <span class="inline-flex items-center gap-1.5 rounded-md border border-bgray-300 bg-bgray-100 px-3 py-1.5 text-xs font-medium text-bgray-700 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300">
                        No template available
                    </span>
                @endif
            </div>
        </div>

        <!-- Import Instructions Accordion -->
        @php
            $mappingColumns = [
                [
                    'name' => 'api_key_id',
                    'requirement' => 'Required',
                    'reference' => 'api_clients.key_id',
                    'notes' => 'Exact Key ID of the external application. Do not use the API secret.',
                ],
                [
                    'name' => 'pms_customer_code',
                    'requirement' => 'Required',
                    'reference' => 'customers.customer_code',
                    'notes' => 'Existing PMS customer code. Only existing PMS customers can be mapped.',
                ],
                [
                    'name' => 'Customer Name',
                    'requirement' => 'Optional',
                    'reference' => 'User reference only',
                    'notes' => 'Optional reference column; existing customer details will not be modified.',
                ],
                [
                    'name' => 'external_code',
                    'requirement' => 'Conditional',
                    'reference' => 'data_sync_entity_mappings.external_code',
                    'notes' => 'Either external_code or external_id is required. Both can also be provided.',
                ],
                [
                    'name' => 'external_id',
                    'requirement' => 'Conditional',
                    'reference' => 'data_sync_entity_mappings.external_id',
                    'notes' => 'Either external_code or external_id is required. Both can also be provided.',
                ],
            ];
        @endphp

        <div class="mt-5 rounded-xl border border-bgray-200 bg-bgray-50/50 dark:border-darkblack-400 dark:bg-darkblack-500/40 overflow-hidden">
            <button type="button" id="import-instructions-toggle" onclick="toggleInstructionsAccordion()" aria-expanded="false" aria-controls="import-instructions-content" class="flex w-full items-center justify-between gap-4 px-5 py-4 text-left transition hover:bg-bgray-100/70 dark:hover:bg-darkblack-500/70">
                <div class="flex items-start gap-3">
                    <div class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-success-50 text-success-500 dark:bg-darkblack-400 dark:text-success-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h4 class="text-sm font-bold text-bgray-900 dark:text-white">
                                Import Instructions &amp; Column Reference
                            </h4>
                            <span class="inline-flex items-center rounded-md bg-success-50 px-2 py-0.5 text-[11px] font-semibold text-success-600 dark:bg-darkblack-400 dark:text-success-400">
                                5 Columns
                            </span>
                        </div>
                        <p class="text-xs text-bgray-700 dark:text-bgray-300 mt-0.5">
                            Review import rules, how to find the API Key ID, and required Excel columns before uploading.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-bgray-300 bg-white px-3 py-1.5 text-xs font-semibold text-bgray-700 shadow-2xs transition hover:bg-bgray-50 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300 dark:hover:bg-darkblack-400">
                        <span id="import-instructions-toggle-text">Expand</span>
                        <svg id="import-instructions-toggle-icon" class="h-3.5 w-3.5 transition-transform duration-200" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                        </svg>
                    </span>
                </div>
            </button>

            <div id="import-instructions-content" class="hidden border-t border-bgray-200 bg-white dark:border-darkblack-400 dark:bg-darkblack-600">
                <div class="p-5 space-y-5">
                    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                        <!-- Step-by-Step Instructions -->
                        <div>
                            <h5 class="text-xs font-bold uppercase tracking-wider text-bgray-800 dark:text-bgray-200 mb-3">
                                Instructions
                            </h5>
                            <ol class="list-decimal list-inside space-y-1.5 text-xs text-bgray-700 dark:text-bgray-300">
                                <li>Download the Customer Mapping Import Excel template.</li>
                                <li>Enter the API Key ID and existing PMS Customer Code.</li>
                                <li>Enter either the External Code or External ID. Both can also be provided.</li>
                                <li>Customer Name is optional and is used only for reference.</li>
                                <li>Multiple external applications can be included in the same Excel file.</li>
                                <li>Only existing PMS customers can be mapped.</li>
                                <li>Existing customer details and contacts will not be modified.</li>
                                <li>Conflicting mappings will not be overwritten.</li>
                                <li>Invalid rows will be reported separately during import processing.</li>
                            </ol>
                        </div>

                        <!-- Finding the API Key ID -->
                        <div class="rounded-lg border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-800/60 dark:bg-darkblack-500/70 h-fit">
                            <h5 class="text-xs font-bold uppercase tracking-wider text-amber-800 dark:text-amber-300">
                                Finding the API Key ID
                            </h5>
                            <p class="mt-2 text-xs text-bgray-700 dark:text-bgray-300">
                                Navigate to:
                            </p>
                            <p class="mt-1 text-xs font-semibold text-bgray-900 dark:text-white">
                                Settings &rarr; Data Sync &rarr; Inbound &rarr; API Clients &rarr; Key ID
                            </p>
                            <p class="mt-2 text-xs text-bgray-700 dark:text-bgray-300">
                                Use the exact Key ID of the external application. Do not use the API secret.
                            </p>
                        </div>
                    </div>

                    <!-- Column Reference Table -->
                    <div class="overflow-x-auto rounded-lg border border-bgray-200 dark:border-darkblack-400">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="border-b border-bgray-200 bg-bgray-50/80 dark:border-darkblack-400 dark:bg-darkblack-500/60 text-bgray-900 dark:text-white">
                                    <th class="py-3 px-4 font-bold uppercase tracking-wider text-[11px] whitespace-nowrap">Column Name</th>
                                    <th class="py-3 px-4 font-bold uppercase tracking-wider text-[11px] whitespace-nowrap">Requirement</th>
                                    <th class="py-3 px-4 font-bold uppercase tracking-wider text-[11px] whitespace-nowrap">Database Reference</th>
                                    <th class="py-3 px-4 font-bold uppercase tracking-wider text-[11px]">Notes</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-bgray-100 dark:divide-darkblack-400 text-bgray-700 dark:text-bgray-300">
                                @foreach ($mappingColumns as $col)
                                    <tr class="hover:bg-bgray-50/60 dark:hover:bg-darkblack-500/40">
                                        <td class="py-3 px-4 font-mono font-semibold text-bgray-900 dark:text-white whitespace-nowrap">
                                            {{ $col['name'] }}
                                        </td>
                                        <td class="py-3 px-4 whitespace-nowrap">
                                            @if ($col['requirement'] === 'Required')
                                                <span class="inline-flex items-center rounded-md bg-red-50 px-2 py-0.5 text-[11px] font-bold text-red-600 ring-1 ring-inset ring-red-600/20 dark:bg-darkblack-500 dark:text-red-400">
                                                    Required
                                                </span>
                                            @elseif ($col['requirement'] === 'Conditional')
                                                <span class="inline-flex items-center rounded-md bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700 ring-1 ring-inset ring-amber-700/20 dark:bg-darkblack-500 dark:text-amber-400">
                                                    Conditional
                                                </span>
                                            @else
                                                <span class="inline-flex items-center rounded-md bg-bgray-100 px-2 py-0.5 text-[11px] font-medium text-bgray-600 ring-1 ring-inset ring-bgray-300 dark:bg-darkblack-500 dark:text-bgray-400">
                                                    Optional
                                                </span>
                                            @endif
                                        </td>
                                        <td class="py-3 px-4 font-mono text-[11px] text-bgray-800 dark:text-bgray-300 whitespace-nowrap">
                                            {{ $col['reference'] }}
                                        </td>
                                        <td class="py-3 px-4 text-bgray-600 dark:text-bgray-300">
                                            {{ $col['notes'] }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Upload Form (Prepared for Upcoming Processing Integration) -->
        <form id="import-form" action="#" method="POST" enctype="multipart/form-data" onsubmit="return false;" class="mt-6">
            @csrf

            <!-- Upload Box (Drag and Drop) -->
            <div id="file-upload-box" class="border-2 border-dashed border-bgray-300 rounded-xl p-6 text-center cursor-pointer hover:border-success-300 transition dark:border-darkblack-400">
                <p id="file-upload-prompt" class="text-bgray-700 dark:text-bgray-300">
                    Drag and drop your Excel file here, or <span class="text-success-300 font-semibold">browse file</span>
                </p>
                <div id="file-chosen-container" class="hidden items-center justify-center gap-2">
                    <svg class="h-5 w-5 text-success-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <span id="file-chosen-name" class="font-semibold text-bgray-900 dark:text-white"></span>
                    <span class="text-xs text-success-500 ml-1 font-normal">(click to change)</span>
                </div>
                <input id="excel-file-input" type="file" name="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="hidden" required />
            </div>

            <div class="mt-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <p class="text-error-300 text-sm">Accepted format: .xlsx (maximum file size: 20 MB)</p>

                <button type="button" id="btn-start-import" class="inline-flex w-full sm:w-auto items-center justify-center gap-2 rounded-lg bg-success-300 px-6 py-2.5 text-sm font-bold text-white shadow-sm transition duration-200 hover:bg-success-400 focus:outline-none focus:ring-2 focus:ring-success-300 dark:bg-success-400 dark:hover:bg-success-500 disabled:opacity-50 disabled:cursor-not-allowed">
                    <svg id="btn-import-icon" xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                    </svg>
                    <svg id="btn-import-spinner" class="hidden animate-spin h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span id="btn-import-label">Import</span>
                </button>
            </div>

            @error('file')
                <p class="mt-2 text-xs font-medium text-red-500">
                    {{ $message }}
                </p>
            @enderror
        </form>
    </div>

    @push('scripts')
        @vite('resources/js/modules/projects/imports/project-imports.js')
        <script>
            function toggleInstructionsAccordion() {
                const content = document.getElementById('import-instructions-content');
                const toggleBtn = document.getElementById('import-instructions-toggle');
                const toggleText = document.getElementById('import-instructions-toggle-text');
                const toggleIcon = document.getElementById('import-instructions-toggle-icon');

                if (content) {
                    const isHidden = content.classList.contains('hidden');
                    if (isHidden) {
                        content.classList.remove('hidden');
                        if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'true');
                        if (toggleText) toggleText.textContent = 'Collapse';
                        if (toggleIcon) toggleIcon.classList.add('rotate-180');
                    } else {
                        content.classList.add('hidden');
                        if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'false');
                        if (toggleText) toggleText.textContent = 'Expand';
                        if (toggleIcon) toggleIcon.classList.remove('rotate-180');
                    }
                }
            }
        </script>
    @endpush
</div>
