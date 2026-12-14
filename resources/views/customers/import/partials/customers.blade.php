<div class="space-y-6">

    <!-- Module Overview & Template Card -->
    <div class="rounded-lg border border-bgray-200 bg-white p-6 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-xl font-bold text-bgray-900 dark:text-white">
                    {{ $module['label'] ?? 'Customers' }}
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
                        Fill Customer Details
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
            $customerColumns = [
                [
                    'name' => 'customer_code',
                    'new_req' => 'Leave blank',
                    'existing_req' => 'Required',
                    'reference' => 'customers.customer_code',
                    'notes' => 'Leave blank to create a new customer (auto-generated). Provide exact existing PMS customer code to update.',
                ],
                [
                    'name' => 'name',
                    'new_req' => 'Required',
                    'existing_req' => 'Optional',
                    'reference' => 'customers.name',
                    'notes' => 'Customer or company name (max 255 characters). Blank preserves existing value on update.',
                ],
                [
                    'name' => 'email',
                    'new_req' => 'Optional',
                    'existing_req' => 'Optional',
                    'reference' => 'customers.email',
                    'notes' => 'Valid customer email address (max 150 characters).',
                ],
                [
                    'name' => 'industry',
                    'new_req' => 'Optional',
                    'existing_req' => 'Optional',
                    'reference' => 'customers.industry_id',
                    'notes' => 'Existing active industry code (preferred) or exact unambiguous industry name.',
                ],
                [
                    'name' => 'customer_profile_grade',
                    'new_req' => 'Optional',
                    'existing_req' => 'Optional',
                    'reference' => 'customers.customer_profile_grade_id',
                    'notes' => 'Existing active profile grade code or exact grade name.',
                ],
                [
                    'name' => 'website',
                    'new_req' => 'Optional',
                    'existing_req' => 'Optional',
                    'reference' => 'customers.website',
                    'notes' => 'Valid website URL (max 255 characters).',
                ],
                [
                    'name' => 'registered_country',
                    'new_req' => 'Optional',
                    'existing_req' => 'Optional',
                    'reference' => 'customers.registered_country_id',
                    'notes' => 'Existing country code (e.g. AE) or exact country name.',
                ],
                [
                    'name' => 'emirate',
                    'new_req' => 'Optional',
                    'existing_req' => 'Optional',
                    'reference' => 'customers.emirate',
                    'notes' => 'Configured emirate key or display name (e.g. dubai or Dubai).',
                ],
                [
                    'name' => 'google_map_link',
                    'new_req' => 'Optional',
                    'existing_req' => 'Optional',
                    'reference' => 'customers.google_map_link',
                    'notes' => 'Valid HTTP(S) URL (max 255 characters).',
                ],
                [
                    'name' => 'company_address',
                    'new_req' => 'Optional',
                    'existing_req' => 'Optional',
                    'reference' => 'customers.company_address',
                    'notes' => 'Full company address text.',
                ],
                [
                    'name' => 'sales_person_email',
                    'new_req' => 'Required',
                    'existing_req' => 'Optional',
                    'reference' => 'customers.sales_person_id',
                    'notes' => 'Email address of an active, non-deleted PMS user.',
                ],
                [
                    'name' => 'new_to_company',
                    'new_req' => 'Optional',
                    'existing_req' => 'Optional',
                    'reference' => 'customers.new_to_company',
                    'notes' => 'Accepted values: Yes or No (case-insensitive). Proposed default for new customers: Yes.',
                ],
                [
                    'name' => 'is_active',
                    'new_req' => 'Optional',
                    'existing_req' => 'Optional',
                    'reference' => 'customers.is_active',
                    'notes' => 'Accepted values: Yes or No (case-insensitive). Default for new customers: Yes.',
                ],
                [
                    'name' => 'primary_contact_name',
                    'new_req' => 'Required',
                    'existing_req' => 'Conditional',
                    'reference' => 'customer_contacts.name',
                    'notes' => 'Primary contact full name (max 255). Required when creating a new customer or adding a primary contact.',
                ],
                [
                    'name' => 'primary_contact_email',
                    'new_req' => 'Conditional',
                    'existing_req' => 'Optional',
                    'reference' => 'customer_contacts.email',
                    'notes' => 'Valid email (max 150). At least one communication method is required when creating a primary contact.',
                ],
                [
                    'name' => 'primary_contact_designation',
                    'new_req' => 'Optional',
                    'existing_req' => 'Optional',
                    'reference' => 'customer_contacts.designation',
                    'notes' => 'Primary contact job title / designation (max 255).',
                ],
                [
                    'name' => 'primary_contact_landline',
                    'new_req' => 'Conditional',
                    'existing_req' => 'Optional',
                    'reference' => 'customer_contacts.landline',
                    'notes' => 'Landline number formatted as text (max 255). Satisfies communication method requirement.',
                ],
                [
                    'name' => 'primary_contact_mobile',
                    'new_req' => 'Conditional',
                    'existing_req' => 'Optional',
                    'reference' => 'customer_contacts.mobile',
                    'notes' => 'Mobile number formatted as text (max 255). Satisfies communication method requirement.',
                ],
                [
                    'name' => 'primary_contact_whatsapp',
                    'new_req' => 'Conditional',
                    'existing_req' => 'Optional',
                    'reference' => 'customer_contacts.whatsapp',
                    'notes' => 'WhatsApp number formatted as text (max 255). Satisfies communication method requirement.',
                ],
            ];

            $masterDataReferences = [
                ['field' => 'Industry', 'expected' => 'Existing industry code or exact industry name'],
                ['field' => 'Customer Profile Grade', 'expected' => 'Existing grade code or exact grade name'],
                ['field' => 'Registered Country', 'expected' => 'Existing country code or exact country name'],
                ['field' => 'Emirate', 'expected' => 'Configured emirate key or display name'],
                ['field' => 'Sales Person Email', 'expected' => 'Email address of an active PMS user'],
                ['field' => 'New to Company', 'expected' => 'Yes or No'],
                ['field' => 'Is Active', 'expected' => 'Yes or No'],
            ];
        @endphp

        <div class="mt-5 rounded-xl border border-bgray-200 bg-bgray-50/50 dark:border-darkblack-400 dark:bg-darkblack-500/40 overflow-hidden">
            <button type="button" id="import-instructions-toggle" onclick="toggleInstructionsAccordion()" aria-expanded="false" aria-controls="import-instructions-content" class="flex w-full items-center justify-between gap-4 px-5 py-4 text-left transition hover:bg-bgray-100/70 dark:hover:bg-darkblack-500/70">
                <div class="flex items-start gap-3">
                    <div class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-bgray-900 dark:bg-darkblack-400 dark:text-bgray-300">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h4 class="text-sm font-bold text-bgray-900 dark:text-white">
                                Import Instructions &amp; Column Reference
                            </h4>
                            <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold text-bgray-600 dark:bg-darkblack-400 dark:text-bgray-300">
                                19 Columns
                            </span>
                        </div>
                        <p class="text-xs text-bgray-700 dark:text-bgray-300 mt-0.5">
                            Review creation/update rules, master data references, primary contact rules, and Excel columns before uploading.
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
                        <!-- Creating & Updating Instructions -->
                        <div class="space-y-4">
                            <div>
                                <h5 class="text-xs font-bold uppercase tracking-wider text-bgray-800 dark:text-bgray-300 mb-2">
                                    Creating New Customers
                                </h5>
                                <ul class="list-disc list-inside space-y-1 text-xs text-bgray-700 dark:text-bgray-300">
                                    <li>Leave <code class="font-mono font-semibold">customer_code</code> empty.</li>
                                    <li>Enter <code class="font-mono font-semibold">name</code> and <code class="font-mono font-semibold">sales_person_email</code>.</li>
                                    <li>Enter <code class="font-mono font-semibold">primary_contact_name</code> and at least one primary contact communication method (email, landline, mobile, or WhatsApp).</li>
                                    <li>PMS will automatically generate the customer code.</li>
                                    <li>If <code class="font-mono font-semibold">new_to_company</code> or <code class="font-mono font-semibold">is_active</code> is empty, the default is <code class="font-mono font-semibold">Yes</code>.</li>
                                </ul>
                            </div>

                            <div>
                                <h5 class="text-xs font-bold uppercase tracking-wider text-bgray-800 dark:text-bgray-300 mb-2">
                                    Updating Existing Customers
                                </h5>
                                <ul class="list-disc list-inside space-y-1 text-xs text-bgray-700 dark:text-bgray-300">
                                    <li>Enter the exact existing PMS <code class="font-mono font-semibold">customer_code</code>.</li>
                                    <li>Enter only the fields that need to be updated; empty optional fields preserve existing values.</li>
                                    <li>Invalid or soft-deleted customer codes will be rejected.</li>
                                    <li>Existing customer codes cannot be changed through import.</li>
                                    <li>Duplicate customer codes within the same Excel file will be rejected after the first occurrence.</li>
                                </ul>
                            </div>

                            <div>
                                <h5 class="text-xs font-bold uppercase tracking-wider text-bgray-800 dark:text-bgray-300 mb-2">
                                    Primary Contact &amp; General Rules
                                </h5>
                                <ul class="list-disc list-inside space-y-1 text-xs text-bgray-700 dark:text-bgray-300">
                                    <li>Only the primary contact can be created or updated; existing secondary contacts are never modified or deleted.</li>
                                    <li>Empty primary contact fields preserve existing values during updates. If an existing customer has no primary contact, one can be created by supplying required details.</li>
                                    <li>Enter import data only in the <code class="font-mono font-semibold">Customer Upload</code> worksheet without changing column headings.</li>
                                    <li>Preserve customer codes and phone numbers as text, and do not include portal login credentials.</li>
                                    <li>Use generated customer codes from import results for future updates to avoid duplicates.</li>
                                </ul>
                            </div>
                        </div>

                        <!-- Master Data References -->
                        <div class="rounded-lg border border-bgray-200 dark:border-darkblack-400 dark:bg-darkblack-700 p-4 h-fit">
                            <h5 class="text-xs font-bold uppercase tracking-wider text-bgray-900 dark:text-white mb-3">
                                Master Data References
                            </h5>
                            <div class="overflow-x-auto rounded-md border border-bgray-200 dark:border-darkblack-400">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="border-b border-bgray-200 bg-bgray-50/80 dark:border-darkblack-400 dark:bg-darkblack-500/60 text-bgray-900 dark:text-white">
                                            <th class="py-2 px-3 font-bold uppercase tracking-wider text-[11px]">Field</th>
                                            <th class="py-2 px-3 font-bold uppercase tracking-wider text-[11px]">Expected Value</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-bgray-100 dark:divide-darkblack-400 text-bgray-700 dark:text-bgray-300">
                                        @foreach ($masterDataReferences as $ref)
                                            <tr>
                                                <td class="py-2 px-3 font-semibold text-bgray-900 dark:text-white whitespace-nowrap">{{ $ref['field'] }}</td>
                                                <td class="py-2 px-3">{{ $ref['expected'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <p class="mt-3 text-xs text-bgray-600 dark:text-bgray-300">
                                Invalid or ambiguous master data references will be rejected. Missing master data records will not be automatically created.
                            </p>
                        </div>
                    </div>

                    <!-- Column Reference Table -->
                    <div class="overflow-x-auto rounded-lg border border-bgray-200 dark:border-darkblack-400">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="border-b border-bgray-200 bg-bgray-50/80 dark:border-darkblack-400 dark:bg-darkblack-500/60 text-bgray-900 dark:text-white">
                                    <th class="py-3 px-4 font-bold uppercase tracking-wider text-[11px] whitespace-nowrap">Column Name</th>
                                    <th class="py-3 px-4 font-bold uppercase tracking-wider text-[11px] whitespace-nowrap">New Customer</th>
                                    <th class="py-3 px-4 font-bold uppercase tracking-wider text-[11px] whitespace-nowrap">Existing Customer</th>
                                    <th class="py-3 px-4 font-bold uppercase tracking-wider text-[11px] whitespace-nowrap">Database Reference</th>
                                    <th class="py-3 px-4 font-bold uppercase tracking-wider text-[11px]">Notes</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-bgray-100 dark:divide-darkblack-400 text-bgray-700 dark:text-bgray-300">
                                @foreach ($customerColumns as $col)
                                    <tr class="hover:bg-bgray-50/60 dark:hover:bg-darkblack-500/40">
                                        <td class="py-3 px-4 font-mono font-semibold text-bgray-900 dark:text-white whitespace-nowrap">
                                            {{ $col['name'] }}
                                        </td>
                                        <td class="py-3 px-4 whitespace-nowrap">
                                            @if ($col['new_req'] === 'Required')
                                                <span class="inline-flex items-center rounded-md bg-red-50 px-2 py-0.5 text-[11px] font-bold text-red-600 ring-1 ring-inset ring-red-600/20 dark:bg-darkblack-500 dark:text-red-400">
                                                    Required
                                                </span>
                                            @elseif ($col['new_req'] === 'Conditional')
                                                <span class="inline-flex items-center rounded-md bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700 ring-1 ring-inset ring-amber-700/20 dark:bg-darkblack-500 dark:text-amber-400">
                                                    Conditional
                                                </span>
                                            @else
                                                <span class="inline-flex items-center rounded-md bg-bgray-100 px-2 py-0.5 text-[11px] font-medium text-bgray-600 ring-1 ring-inset ring-bgray-300 dark:bg-darkblack-500 dark:text-bgray-300">
                                                    {{ $col['new_req'] }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="py-3 px-4 whitespace-nowrap">
                                            @if ($col['existing_req'] === 'Required')
                                                <span class="inline-flex items-center rounded-md bg-red-50 px-2 py-0.5 text-[11px] font-bold text-red-600 ring-1 ring-inset ring-red-600/20 dark:bg-darkblack-500 dark:text-red-400">
                                                    Required
                                                </span>
                                            @elseif ($col['existing_req'] === 'Conditional')
                                                <span class="inline-flex items-center rounded-md bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700 ring-1 ring-inset ring-amber-700/20 dark:bg-darkblack-500 dark:text-amber-400">
                                                    Conditional
                                                </span>
                                            @else
                                                <span class="inline-flex items-center rounded-md bg-bgray-100 px-2 py-0.5 text-[11px] font-medium text-bgray-600 ring-1 ring-inset ring-bgray-300 dark:bg-darkblack-500 dark:text-bgray-300">
                                                    {{ $col['existing_req'] }}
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

        <!-- Upload Form -->
        @if (session('success'))
            <div class="mt-4 rounded-lg border border-success-200 bg-success-50 p-3.5 text-xs font-medium text-success-700 dark:border-success-800 dark:bg-darkblack-500 dark:text-success-400">
                {{ session('success') }}
            </div>
        @endif

        @if (session('warning'))
            <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3.5 text-xs font-medium text-amber-800 dark:border-amber-800 dark:bg-darkblack-500 dark:text-amber-300">
                {{ session('warning') }}
            </div>
        @endif

        <form id="import-form" action="{{ route('customers.import.process', $module['key']) }}" method="POST" enctype="multipart/form-data" class="mt-6">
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
                <p class="text-error-300 text-sm">Accepted format: .xlsx (maximum file size: 20 MB, up to 5,000 data rows)</p>

                <button type="submit" id="btn-start-import" data-require-file="true" disabled class="inline-flex w-full sm:w-auto items-center justify-center gap-2 rounded-lg bg-success-300 px-6 py-2.5 text-sm font-bold text-white shadow-sm transition duration-200 hover:bg-success-400 focus:outline-none focus:ring-2 focus:ring-success-300 dark:bg-success-400 dark:hover:bg-success-500 disabled:opacity-50 disabled:cursor-not-allowed">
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

    <!-- Active / Recent Queued Import Status & Results Tracker -->
    @if (!empty($activeImport))
        @php
            $isFinished = in_array($activeImport->status, [\App\Services\ProjectImportTrackingManager::STATUS_COMPLETED, \App\Services\ProjectImportTrackingManager::STATUS_COMPLETED_WITH_ERRORS, \App\Services\ProjectImportTrackingManager::STATUS_FAILED, \App\Services\ProjectImportTrackingManager::STATUS_INTERRUPTED], true);
            $total = (int) ($activeImport->total_rows ?? 0);
            $processed = (int) ($activeImport->processed_rows ?? 0);
            $percent = $total > 0 ? min(100, round(($processed / $total) * 100)) : ($isFinished ? 100 : 0);
            $rowResults = is_array($activeImport->row_results ?? null) ? $activeImport->row_results : [];

            $createdCount = (int) ($activeImport->created_rows ?? collect($rowResults)->where('status', 'created')->count());
            $updatedCount = (int) ($activeImport->updated_rows ?? collect($rowResults)->where('status', 'updated')->count());
            $skippedCount = (int) ($activeImport->skipped_rows ?? collect($rowResults)->where('status', 'skipped')->count());
            $failedCount = (int) ($activeImport->failed_rows ?? 0);
        @endphp

        <div id="import-status-card" class="rounded-lg border border-bgray-200 bg-white p-6 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600 sm:p-8" data-import-id="{{ $activeImport->id }}" data-module-key="{{ $module['key'] }}" data-import-mode="customers" data-initial-status="{{ $activeImport->status }}" data-status-url="{{ route('customers.import.status', ['module' => $module['key'], 'import' => $activeImport->id]) }}">

            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-b border-bgray-200 pb-4 dark:border-darkblack-400">
                <div class="flex items-center gap-2 flex-wrap">
                    <h4 class="text-base font-bold text-bgray-900 dark:text-white">
                        <span id="import-title-text">{{ $isFinished ? 'Import Results' : 'Import Progress' }}</span>
                    </h4>
                    <span class="text-xs text-bgray-400">&bull;</span>
                    <span class="text-xs font-mono text-bgray-700 dark:text-bgray-300">{{ $activeImport->file_name }}</span>
                </div>

                <div class="flex items-center gap-2.5">
                    <span id="import-status-badge">
                        @if ($activeImport->status === \App\Services\ProjectImportTrackingManager::STATUS_PENDING)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-bold text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-darkblack-500 dark:text-amber-400">
                                <span class="h-1.5 w-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                Pending in Queue
                            </span>
                        @elseif ($activeImport->status === \App\Services\ProjectImportTrackingManager::STATUS_PROCESSING)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-bold text-blue-700 ring-1 ring-inset ring-blue-600/20 dark:bg-darkblack-500 dark:text-blue-400">
                                <svg class="animate-spin h-3.5 w-3.5 text-blue-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                </svg>
                                Processing Rows...
                            </span>
                        @elseif ($activeImport->status === \App\Services\ProjectImportTrackingManager::STATUS_COMPLETED)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-success-50 px-2.5 py-0.5 text-xs font-bold text-success-600 ring-1 ring-inset ring-success-600/20 dark:bg-darkblack-500 dark:text-success-400">
                                Completed Successfully
                            </span>
                        @elseif ($activeImport->status === \App\Services\ProjectImportTrackingManager::STATUS_COMPLETED_WITH_ERRORS)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-bold text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-darkblack-500 dark:text-amber-400">
                                Completed with Row Errors
                            </span>
                        @elseif ($activeImport->status === \App\Services\ProjectImportTrackingManager::STATUS_INTERRUPTED)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-bold text-red-600 ring-1 ring-inset ring-red-600/20 dark:bg-darkblack-500 dark:text-red-400">
                                Processing Interrupted
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-bold text-red-600 ring-1 ring-inset ring-red-600/20 dark:bg-darkblack-500 dark:text-red-400">
                                Failed
                            </span>
                        @endif
                    </span>

                    <button type="button" id="btn-refresh-import-status" class="inline-flex items-center gap-1.5 rounded-lg border border-bgray-300 bg-white px-2.5 py-1 text-xs font-semibold text-bgray-700 hover:bg-bgray-50 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300 transition" title="Refresh status">
                        Refresh
                    </button>
                </div>
            </div>

            <!-- Progress Bar Section -->
            <div id="import-progress-container" class="mt-4 {{ $isFinished ? 'hidden' : '' }}">
                <div class="flex items-center justify-between text-xs font-semibold text-bgray-600 dark:text-bgray-300 mb-1.5">
                    <span>Import Progress</span>
                    <span id="import-progress-percent">{{ $percent }}%</span>
                </div>
                <div class="w-full bg-bgray-200 rounded-full h-2 dark:bg-darkblack-500 overflow-hidden">
                    <div id="import-progress-bar" class="bg-success-400 h-2 rounded-full transition-all duration-300" style="width: {{ $percent }}%"></div>
                </div>
            </div>

            <!-- Summary Section & Download Actions -->
            <div id="import-summary-banner" class="mt-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 flex-wrap">
                <span id="import-summary-text" class="hidden"></span>

                <div class="flex items-center gap-2 flex-wrap">
                    <div class="flex items-center gap-1.5 rounded-lg border border-bgray-200 bg-bgray-50/70 px-3 py-1.5 dark:border-darkblack-400 dark:bg-darkblack-500">
                        <span class="text-xs text-bgray-700 dark:text-bgray-300 font-medium">Total:</span>
                        <span id="metric-total-rows" class="text-xs font-bold text-bgray-900 dark:text-white">{{ $activeImport->total_rows ?? '-' }}</span>
                    </div>
                    <div class="flex items-center gap-1.5 rounded-lg border border-bgray-200 bg-bgray-50/70 px-3 py-1.5 dark:border-darkblack-400 dark:bg-darkblack-500">
                        <span class="text-xs text-bgray-700 dark:text-bgray-300 font-medium">Processed:</span>
                        <span id="metric-processed-rows" class="text-xs font-bold text-bgray-900 dark:text-white">{{ $activeImport->processed_rows ?? 0 }}</span>
                    </div>
                    <div class="flex items-center gap-1.5 rounded-lg border border-success-200 bg-success-50/50 px-3 py-1.5 dark:border-darkblack-400 dark:bg-darkblack-500">
                        <span class="text-xs text-success-600 dark:text-success-400 font-medium">Created:</span>
                        <span id="metric-created-rows" class="text-xs font-bold text-success-600 dark:text-success-300">{{ $createdCount }}</span>
                    </div>
                    <div class="flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50/50 px-3 py-1.5 dark:border-darkblack-400 dark:bg-darkblack-500">
                        <span class="text-xs text-blue-600 dark:text-blue-400 font-medium">Updated:</span>
                        <span id="metric-updated-rows" class="text-xs font-bold text-blue-600 dark:text-blue-300">{{ $updatedCount }}</span>
                    </div>
                    <div class="flex items-center gap-1.5 rounded-lg border border-bgray-200 bg-bgray-50/70 px-3 py-1.5 dark:border-darkblack-400 dark:bg-darkblack-500">
                        <span class="text-xs text-bgray-600 dark:text-bgray-300 font-medium">Skipped:</span>
                        <span id="metric-skipped-rows" class="text-xs font-bold text-bgray-700 dark:text-bgray-300">{{ $skippedCount }}</span>
                    </div>
                    <div class="flex items-center gap-1.5 rounded-lg border border-red-200 bg-red-50/50 px-3 py-1.5 dark:border-darkblack-400 dark:bg-darkblack-500">
                        <span class="text-xs text-red-600 dark:text-red-400 font-medium">Failed:</span>
                        <span id="metric-failed-rows" class="text-xs font-bold text-red-600 dark:text-red-400">{{ $failedCount }}</span>
                    </div>
                </div>

                <!-- Download Actions -->
                <div class="flex items-center gap-2 flex-wrap" id="import-download-actions">
                    <a id="btn-download-failed" href="{{ route('customers.import.download.failed', ['module' => $module['key'], 'import' => $activeImport->id]) }}" class="{{ $failedCount > 0 ? 'inline-flex' : 'hidden' }} items-center gap-1.5 rounded-lg border border-red-300 bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-100 dark:border-red-800 dark:bg-darkblack-500 dark:text-red-400 transition">
                        <span>Download Failed Rows</span>
                    </a>

                    <a id="btn-download-results" href="{{ route('customers.import.download.results', ['module' => $module['key'], 'import' => $activeImport->id]) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-bgray-300 bg-white px-3 py-1.5 text-xs font-semibold text-bgray-700 hover:bg-bgray-50 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300 transition">
                        <span>Download All Results</span>
                    </a>
                </div>
            </div>

            <!-- File-level error message -->
            <div id="import-error-container" class="{{ !empty($activeImport->error_message) ? '' : 'hidden' }} mt-4 rounded-lg border border-red-200 bg-red-50 p-3.5 dark:border-red-900/50 dark:bg-darkblack-500">
                <div class="text-xs text-red-700 dark:text-red-300" id="import-error-text">
                    {{ $activeImport->error_message ?? '' }}
                </div>
            </div>

            <!-- Results Table Section -->
            <div id="import-results-section" class="mt-6 pt-5 border-t border-bgray-200 dark:border-darkblack-400 {{ !empty($rowResults) ? '' : 'hidden' }}">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-4">
                    <h5 class="text-sm font-bold text-bgray-900 dark:text-white">
                        Processed Row Outcomes
                    </h5>

                    <div class="flex items-center gap-1.5 bg-bgray-100 p-1 rounded-lg dark:bg-darkblack-500 text-xs flex-wrap" id="results-filter-bar">
                        <button type="button" class="filter-btn active rounded-md px-2.5 py-1 font-semibold text-bgray-900 bg-white shadow-sm dark:bg-darkblack-600 dark:text-white" data-filter="all">
                            All (<span id="filter-count-all">{{ count($rowResults) }}</span>)
                        </button>
                        <button type="button" class="filter-btn rounded-md px-2.5 py-1 font-semibold text-bgray-600 hover:text-bgray-900 dark:text-bgray-300 dark:hover:text-white" data-filter="created">
                            Created (<span id="filter-count-created">{{ $createdCount }}</span>)
                        </button>
                        <button type="button" class="filter-btn rounded-md px-2.5 py-1 font-semibold text-bgray-600 hover:text-bgray-900 dark:text-bgray-300 dark:hover:text-white" data-filter="updated">
                            Updated (<span id="filter-count-updated">{{ $updatedCount }}</span>)
                        </button>
                        <button type="button" class="filter-btn rounded-md px-2.5 py-1 font-semibold text-bgray-600 hover:text-bgray-900 dark:text-bgray-300 dark:hover:text-white" data-filter="skipped">
                            Skipped (<span id="filter-count-skipped">{{ $skippedCount }}</span>)
                        </button>
                        <button type="button" class="filter-btn rounded-md px-2.5 py-1 font-semibold text-bgray-600 hover:text-bgray-900 dark:text-bgray-300 dark:hover:text-white" data-filter="failed">
                            Failed (<span id="filter-count-failed">{{ $failedCount }}</span>)
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto rounded-lg border border-bgray-200 dark:border-darkblack-400">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-bgray-200 bg-bgray-50 text-[11px] uppercase tracking-wider text-bgray-700 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300">
                            <tr>
                                <th class="py-2.5 px-4 font-semibold">Row</th>
                                <th class="py-2.5 px-4 font-semibold">Customer Code</th>
                                <th class="py-2.5 px-4 font-semibold">Customer Name</th>
                                <th class="py-2.5 px-4 font-semibold">Email</th>
                                <th class="py-2.5 px-4 font-semibold">Primary Contact</th>
                                <th class="py-2.5 px-4 font-semibold">Status</th>
                                <th class="py-2.5 px-4 font-semibold">Message</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-bgray-100 dark:divide-darkblack-400 bg-white dark:bg-darkblack-600" id="import-row-results-body">
                            @foreach ($rowResults as $outcome)
                                @php $rowStatus = strtolower($outcome['status'] ?? 'unknown'); @endphp
                                <tr class="result-row hover:bg-bgray-50/50 dark:hover:bg-darkblack-500/50" data-row-status="{{ $rowStatus }}">
                                    <td class="py-2.5 px-4 font-mono font-bold text-bgray-800 dark:text-bgray-300">Row {{ $outcome['excel_row'] ?? '-' }}</td>
                                    <td class="py-2.5 px-4 font-mono text-bgray-900 dark:text-white">{{ $outcome['customer_code'] ?? '-' }}</td>
                                    <td class="py-2.5 px-4 text-bgray-900 dark:text-white font-medium">{{ $outcome['customer_name'] ?? '-' }}</td>
                                    <td class="py-2.5 px-4 text-bgray-900 dark:text-white">{{ $outcome['email'] ?? '-' }}</td>
                                    <td class="py-2.5 px-4 text-bgray-900 dark:text-white">{{ $outcome['primary_contact_name'] ?? '-' }}</td>
                                    <td class="py-2.5 px-4">{{ ucfirst($rowStatus) }}</td>
                                    <td class="py-2.5 px-4">{{ $outcome['message'] ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Bar -->
                <div class="mt-4 flex items-center justify-between text-xs text-bgray-600 dark:text-bgray-300">
                    <span id="pagination-info"></span>
                    <div class="flex items-center gap-2">
                        <button type="button" id="pagination-prev" class="rounded border border-bgray-300 px-2.5 py-1 hover:bg-bgray-50 disabled:opacity-50 dark:border-darkblack-400 dark:hover:bg-darkblack-500">Previous</button>
                        <span id="pagination-current-page" class="font-semibold"></span>
                        <button type="button" id="pagination-next" class="rounded border border-bgray-300 px-2.5 py-1 hover:bg-bgray-50 disabled:opacity-50 dark:border-darkblack-400 dark:hover:bg-darkblack-500">Next</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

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
