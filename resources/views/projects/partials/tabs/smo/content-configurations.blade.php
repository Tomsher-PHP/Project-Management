@php
    // Required: $project, $configurations, $platforms, $contentTypes
    // Collections should contain SmoPlatform / SmoContentType models with id and name.
    $canManageSmo = !$project->trashed() && auth()->user()->can('project_smo.manage_configurations') && auth()->user()->can('update', $project) && auth()->user()->can('project.edit');
    $weekdayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    $ordinalNames = [1 => '1st', 2 => '2nd', 3 => '3rd', 4 => '4th'];
@endphp

<div data-smo-configurations
    data-existing-configurations="{{ $configurations->map(fn ($configuration) => [
        'id' => $configuration->id,
        'platform_id' => $configuration->smo_platform_id,
        'content_type_id' => $configuration->smo_content_type_id,
    ])->values()->toJson() }}"
    class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            {{-- <h3 class="text-lg font-bold text-bgray-900 dark:text-white">Content Configuration</h3>
            <p class="mt-1 text-sm text-bgray-500 dark:text-bgray-300">Configure recurring monthly posting requirements for each social media platform.</p> --}}
        </div>
        @if ($canManageSmo)
            <button type="button" data-smo-add data-target="#create-smo-configuration-modal" data-module="SMO Content Configuration" data-url="{{ route('projects.smo.configurations.store', $project) }}" data-method="POST" @disabled(!($setting?->is_enabled ?? false) || !$activePeriod) class="modal-open inline-flex items-center gap-2 rounded-lg bg-success-300 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50 disabled:cursor-not-allowed">
                <span aria-hidden="true">+</span> Add Configuration
            </button>
        @endif
    </div>

    @if (!($setting?->is_enabled ?? false))
        <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">Enable SMO Management in Settings before adding or activating configurations.</p>
    @endif
    @if ($activePeriod)
        <div class="rounded-lg border border-bgray-200 p-3 text-sm dark:border-darkblack-400">
            <span class="font-semibold">Active timeline:</span> {{ $activeTimeline?->name ?? 'Active timeline' }}
            <span class="text-bgray-500"> · {{ $activePeriod[0]->format('d M Y') }} – {{ $activePeriod[1]->format('d M Y') }}</span>
        </div>
    @else
        <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">Activate exactly one timeline with valid dates before adding or regenerating configurations.</p>
    @endif

    <div class="grid gap-3 sm:grid-cols-3">
        @foreach ([
            ['Configured Platforms', $configurations->where('is_active', true)->pluck('smo_platform_id')->unique()->count()],
            ['Active Configurations', $configurations->where('is_active', true)->count()],
            ['Monthly Publishing Target', $configurations->where('is_active', true)->sum('monthly_target')],
        ] as [$label, $value])
            <div class="rounded-xl border border-bgray-200 p-4 dark:border-darkblack-400">
                <p class="text-sm text-bgray-500 dark:text-bgray-300">{{ $label }}</p>
                <p class="mt-1 text-2xl font-bold text-bgray-900 dark:text-white">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="rounded-lg bg-bgray-100 p-3 text-sm text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-300">
        These rules repeat within the active timeline. Set an independent monthly target for each platform and content type. Changing a recurring type updates only eligible blank future posts.
    </div>

    @if ($configurations->where('is_active', true)->isNotEmpty())
        <div class="flex flex-wrap gap-2">
            @foreach ($configurations->where('is_active', true)->groupBy('smo_platform_id') as $platformConfigurations)
                <span class="rounded-lg border border-bgray-200 px-3 py-2 text-sm dark:border-darkblack-400">
                    {{ $platformConfigurations->first()->platform?->name ?? 'Platform' }}:
                    <strong>{{ $platformConfigurations->sum('monthly_target') }}</strong> posts/month
                </span>
            @endforeach
        </div>
    @endif

    <div class="overflow-x-auto rounded-xl border border-bgray-200 dark:border-darkblack-400">
        <table class="w-full min-w-[800px] text-left text-sm">
            <thead class="bg-bgray-100 text-bgray-600 dark:bg-darkblack-500 dark:text-bgray-300">
                <tr>
                    @foreach (['Content Type', 'Platform', 'Monthly Target', 'Scheduling Method', 'Posting Days', 'Status'] as $heading)
                        <th scope="col" class="px-4 py-3 font-semibold">{{ $heading }}</th>
                    @endforeach
                    @if ($canManageSmo)<th scope="col" class="px-4 py-3 text-right font-semibold">Actions</th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-bgray-200 dark:divide-darkblack-400">
                @forelse ($configurations as $configuration)
                    @php
                        $rules = $configuration->schedule_rules ?? [];
                        $isFixed = $configuration->schedule_type === 'fixed_dates';
                        $dayLabels = $isFixed
                            ? collect($rules['days'] ?? [])->sort()->map(fn ($day) => str_pad($day, 2, '0', STR_PAD_LEFT))->values()
                            : collect($rules['weekdays'] ?? [])->sort()->map(fn ($day) => $weekdayNames[$day] ?? $day)->values();
                        $occurrences = collect($rules['occurrences'] ?? [])->sort()->map(fn ($n) => $ordinalNames[$n] ?? $n)->implode(', ');
                        $editData = [
                            'id' => $configuration->id,
                            'content_type_id' => $configuration->smo_content_type_id,
                            'platform_id' => $configuration->smo_platform_id,
                            'monthly_target' => $configuration->monthly_target,
                            'schedule_type' => $configuration->schedule_type,
                            'schedule_rules' => $rules,
                            'is_active' => $configuration->is_active,
                        ];
                    @endphp
                    <tr class="text-bgray-700 dark:text-bgray-300">
                        <td class="px-4 py-4 font-semibold text-bgray-900 dark:text-white">{{ $configuration->contentType?->name ?? '—' }}</td>
                        <td class="px-4 py-4">{{ $configuration->platform?->name ?? '—' }}</td>
                        <td class="px-4 py-4"><span class="font-semibold">{{ $configuration->monthly_target }}</span> / month</td>
                        <td class="px-4 py-4">{{ $isFixed ? 'Fixed Dates' : 'Recurring Weekdays' }}</td>
                        <td class="px-4 py-4">
                            <div class="flex max-w-[280px] flex-wrap gap-1">
                                @foreach ($dayLabels as $day)
                                    <span class="rounded bg-bgray-100 px-2 py-1 text-xs dark:bg-darkblack-500">{{ $day }}</span>
                                @endforeach
                                @if ($isFixed && !empty($rules['last_day']))
                                    <span class="rounded bg-bgray-100 px-2 py-1 text-xs dark:bg-darkblack-500">Last day</span>
                                @endif
                            </div>
                            @if (!$isFixed)<p class="mt-1 text-xs text-bgray-500">Occurrences: {{ $occurrences }}</p>@endif
                        </td>
                        <td class="px-4 py-4">
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $configuration->is_active ? 'bg-green-100 text-green-700' : 'bg-bgray-100 text-bgray-600' }}">{{ $configuration->is_active ? 'Active' : 'Inactive' }}</span>
                        </td>
                        @if ($canManageSmo)
                            <td class="px-4 py-4 text-right">
                                <div class="flex items-center justify-end gap-2">

                                    {{-- Edit --}}
                                    <button
                                        type="button"
                                        data-smo-edit
                                        data-target="#edit-smo-configuration-modal"
                                        data-module="SMO Content Configuration"
                                        data-method="PATCH"
                                        data-url="{{ route('projects.smo.configurations.update', [$project, $configuration]) }}"
                                        data-config="{{ json_encode($editData) }}"
                                        data-update-url="{{ route('projects.smo.configurations.update', [$project, $configuration]) }}"
                                        class="modal-open rounded-lg border border-bgray-200 px-3 py-1.5 text-sm font-semibold dark:border-darkblack-400">
                                        Edit
                                    </button>

                                    {{-- Delete --}}
                                    <button
                                        type="button"
                                        data-smo-extra-open
                                        data-target="#delete-smo-configuration-modal"
                                        data-module="Delete Configuration"
                                        data-method="DELETE"
                                        data-url="{{ route('projects.smo.configurations.destroy', [$project, $configuration]) }}"
                                        class="modal-open rounded-lg border border-red-200 px-3 py-1.5 text-sm font-semibold text-red-600">
                                        Delete
                                    </button>
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $canManageSmo ? 7 : 6 }}" class="px-4 py-12 text-center text-bgray-500">No content configurations found. Add a configuration to begin.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($canManageSmo)
        @foreach ([false, true] as $isEdit)
            <x-form-modal
                :modalId="$isEdit ? 'edit-smo-configuration-modal' : 'create-smo-configuration-modal'"
                module="SMO Content Configuration"
                :formId="$isEdit ? 'projectSmoConfigurationEditForm' : 'projectSmoConfigurationCreateForm'"
                :action="$isEdit ? '' : route('projects.smo.configurations.store', $project)"
                :method="$isEdit ? 'PATCH' : 'POST'"
                :button="$isEdit ? 'Update Configuration' : 'Save Configuration'"
                maxWidth="max-w-5xl"
            >
                <div class="rounded-lg bg-bgray-100 p-3 text-sm dark:bg-darkblack-500" style="grid-column: 1 / -1;">
                    @if ($activePeriod)
                        <span class="font-semibold">Active Timeline:</span>
                        {{ $activeTimeline?->name ?? 'Active timeline' }} · {{ $activePeriod[0]->format('d M Y') }} – {{ $activePeriod[1]->format('d M Y') }}
                    @else
                        <span class="text-bgray-500">No active timeline with valid dates. You can deactivate an existing configuration, but cannot generate allocations until a timeline is active.</span>
                    @endif
                </div>

                <fieldset class="min-w-0" style="grid-column: 1 / -1;">
                    <legend class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">
                        Social Media Platforms <x-red-star />
                    </legend>
                    <div class="flex flex-wrap gap-2" data-smo-platforms>
                        @foreach ($platforms as $platform)
                            <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-bgray-200 px-3 py-2 text-sm dark:border-darkblack-400">
                                <input type="checkbox" value="{{ $platform->id }}" data-smo-platform
                                    data-master-active="{{ (int) $platform->is_active }}"
                                    data-name="{{ $platform->name }}"
                                    class="h-4 w-4 rounded border-bgray-400 text-success-300 focus:ring-0">
                                {{ $platform->name }}{{ !$platform->is_active ? ' (Inactive)' : '' }}
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-2 text-xs text-bgray-500">Select platforms, then add one or more content types with independent monthly schedules.</p>
                </fieldset>

                <div class="min-w-0 space-y-4" style="grid-column: 1 / -1;">
                    <div data-smo-platform-cards class="space-y-4"></div>
                    <p data-smo-empty class="rounded-lg border border-dashed border-bgray-300 p-5 text-center text-sm text-bgray-500">Select a platform to configure its monthly schedule.</p>
                    <div data-smo-status-wrap @class(['hidden' => !$isEdit])>
                        <label class="inline-flex items-center gap-2 text-sm font-semibold">
                            <input type="checkbox" data-smo-active checked class="h-5 w-5 cursor-pointer rounded border border-bgray-400 text-success-300 focus:ring-0">
                            Active configuration
                        </label>
                        <p class="mt-1 text-xs text-bgray-500">Deactivate a configuration without deleting its posting history.</p>
                    </div>
                    <p class="text-sm text-bgray-600 dark:text-bgray-300">Total active monthly posts: <strong data-smo-total>0</strong></p>
                    @if ($isEdit)
                        <div class="mt-3">
                            <label class="mb-2 block text-sm font-semibold">Reason for Requirement Change <x-red-star/></label>
                            <textarea name="change_reason" required maxlength="2000" rows="2" class="w-full rounded-lg border border-bgray-300 p-2 dark:border-darkblack-400 dark:bg-darkblack-500"></textarea>
                        </div>
                    @endif
                    <p data-smo-error role="alert" class="hidden whitespace-pre-line rounded-lg bg-red-50 p-3 text-sm text-red-700"></p>
                </div>
            </x-form-modal>
        @endforeach

        <template data-smo-group-template>
            <section data-smo-platform-group class="space-y-3 rounded-xl border border-bgray-200 p-4 dark:border-darkblack-400">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h4 data-smo-group-name class="text-base font-bold text-bgray-900 dark:text-white"></h4>
                    <span class="rounded-lg bg-bgray-100 px-3 py-1 text-xs font-semibold dark:bg-darkblack-500">
                        <span data-smo-group-total>0</span> posts/month
                    </span>
                </div>
                <div data-smo-type-cards class="space-y-3"></div>
                <button type="button" data-smo-add-type class="rounded-lg border border-bgray-200 px-3 py-2 text-sm font-semibold text-success-400 dark:border-darkblack-400">
                    + Add Content Type
                </button>
            </section>
        </template>

        <template data-smo-card-template>
            <section data-smo-card class="rounded-lg border border-bgray-200 p-3 dark:border-darkblack-400">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <h5 data-smo-card-name class="text-sm font-semibold">Content Schedule</h5>
                    <button type="button" data-smo-remove class="text-xs font-semibold text-red-500">Remove Content Type</button>
                </div>
                <input type="hidden" data-field="smo_platform_id">
                <input type="hidden" data-field="is_active" value="1">
                <div class="mb-3">
                    <label class="mb-2 block text-sm font-semibold" data-smo-type-label>Content Type <x-red-star /></label>
                    <select required data-field="smo_content_type_id" class="tom-select-no-search w-full">
                        <option value="">Select Content Type</option>
                        @foreach ($contentTypes as $type)
                            <option value="{{ $type->id }}" data-master-active="{{ (int) $type->is_active }}" @disabled(!$type->is_active)>
                                {{ $type->name }}{{ !$type->is_active ? ' (Inactive)' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm font-semibold">Monthly Target <span class="text-red-500">*</span>
                        <input type="number" min="1" max="28" step="1" value="8" required data-field="monthly_target" class="mt-1.5 w-full rounded-lg border border-bgray-200 bg-transparent px-3 py-2 dark:border-darkblack-400">
                    </label>
                    <label class="block text-sm font-semibold">Scheduling Method <span class="text-red-500">*</span>
                        <select data-field="schedule_type" class="mt-1.5 w-full rounded-lg border border-bgray-200 bg-transparent px-3 py-2 dark:border-darkblack-400 dark:bg-darkblack-500">
                            <option value="fixed_dates">Fixed Monthly Dates</option>
                            <option value="recurring_weekdays">Recurring Weekdays</option>
                        </select>
                    </label>
                </div>
                <fieldset data-smo-fixed class="mt-4">
                    <legend class="text-sm font-semibold">Monthly Posting Days</legend>
                    <p class="mb-2 text-xs text-bgray-500">Select dates that exist in every month, or choose the last day.</p>
                    <div class="grid grid-cols-4 gap-1.5 sm:grid-cols-7">
                        @for ($day = 1; $day <= 28; $day++)
                            <label class="flex cursor-pointer items-center justify-center gap-1 rounded border border-bgray-200 py-2 text-xs dark:border-darkblack-400"><input type="checkbox" class="h-4 w-4 rounded border-bgray-400 text-success-300 focus:ring-0" data-rule="days" value="{{ $day }}"><span class="text-xs">{{ str_pad($day, 2, '0', STR_PAD_LEFT) }}</span></label>
                        @endfor
                    </div>
                    <label class="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" data-rule="last_day" value="1"> Last day of month</label>
                    <input type="hidden" data-rule="last_day_default" value="0">
                </fieldset>
                <fieldset data-smo-weekdays class="mt-4 hidden" disabled>
                    <legend class="text-sm font-semibold">Posting Weekdays</legend>
                    <p class="mb-2 text-xs text-bgray-500">Select weekdays and which occurrences to use in every month.</p>
                    <div class="grid grid-cols-4 gap-1.5 sm:grid-cols-7">
                        @foreach ($weekdayNames as $day => $name)
                            <label class="flex cursor-pointer items-center justify-center gap-1 rounded border border-bgray-200 py-2 text-xs dark:border-darkblack-400"><input type="checkbox" data-rule="weekdays" value="{{ $day }}" class="h-4 w-4 rounded border-bgray-400 text-success-300 focus:ring-0"><span class="text-xs">{{ $name }}</span></label>
                        @endforeach
                    </div>
                    <p class="mb-2 mt-4 text-sm font-semibold">Occurrences in each month</p>
                    <div class="flex flex-wrap gap-3">
                        @foreach ($ordinalNames as $n => $label)
                            <label class="inline-flex items-center gap-1.5 text-sm"><input type="checkbox" data-rule="occurrences" value="{{ $n }}"> {{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="mt-4 flex items-center justify-between text-sm"><span class="text-bgray-500">Selected posting days</span><strong data-smo-count>0 / 8</strong></div>
                <p data-smo-feedback aria-live="polite" class="mt-2 rounded-lg p-2 text-xs"></p>
            </section>
        </template>
    @endif
    @include('projects.partials.tabs.smo.additional-requirements')

    @if ($canManageSmo)

        <x-form-modal
            modalId="delete-smo-configuration-modal"
            module="Delete Configuration"
            formId="projectSmoConfigurationDeleteForm"
            action=""
            method="DELETE"
            button="Delete Configuration"
            maxWidth="max-w-xl">

            <div style="grid-column: 1 / -1;">

                <p class="mb-3 text-sm text-bgray-700 dark:text-bgray-300">
                    Are you sure you want to remove this configuration?
                </p>

                <div class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">

                    Unused future posting allocations will be removed.
                    Existing prepared posts and historical allocations
                    will be preserved by deactivating the configuration
                    instead of deleting it.

                </div>

                <label class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">

                    Reason for Removal <x-red-star />

                </label>

                <textarea
                    name="change_reason"
                    rows="3"
                    maxlength="2000"
                    required
                    class="w-full rounded-lg border border-gray-300 p-2 focus:border-success-300 focus:ring-0 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400">
                </textarea>

            </div>

            <p
                data-smo-extra-error
                role="alert"
                class="hidden whitespace-pre-line rounded-lg bg-red-50 p-3 text-sm text-red-700"
                style="grid-column: 1 / -1;">
            </p>

        </x-form-modal>

    @endif
</div>
