@php
    $canEdit = auth()->user()->can('project.edit') && !$project->trashed() && !$project->is_system;
    $notificationTypes = $notificationTypes ?? config('project_constants.project_notification_types', []);
    $preferences = $preferences ?? $project->notificationPreferences()->get()->keyBy('notification_type');

    $stageTemplates = $stageTemplates ?? collect();
    $currentRoadmap = $currentRoadmap ?? collect();
    $canChangeStageTemplate = $canChangeStageTemplate ?? $project->project_stage_id === null && !$project->stageHistories()->exists();
    $allocatedTemplateName = $project->stage_template_name ?? ($project->stageTemplate?->name ?? 'Not Allocated');

    $initialPreviewItems = $currentRoadmap->isNotEmpty()
        ? $currentRoadmap
            ->map(
                fn($item) => [
                    'name' => $item->stage_name,
                    'color' => $item->stage_color ?: '#9CA3AF',
                ],
            )
            ->values()
            ->all()
        : (function () use ($stageTemplates, $project) {
            $selected = $stageTemplates->firstWhere('id', $project->stage_template_id);
            if (!$selected) {
                return [];
            }

            return $selected->items
                ->sortBy('sort_order')
                ->values()
                ->map(
                    fn($item) => [
                        'name' => $item->projectStage?->name ?? 'Unknown Stage',
                        'color' => $item->projectStage?->color ?: '#9CA3AF',
                    ],
                )
                ->all();
        })();

    $settingsTemplatesConfig = [
        'currentTemplateId' => $project->stage_template_id,
        'currentRoadmap' => $currentRoadmap
            ->map(
                fn($item) => [
                    'name' => $item->stage_name,
                    'color' => $item->stage_color ?: '#9CA3AF',
                ],
            )
            ->values()
            ->all(),
        'templates' => $stageTemplates
            ->mapWithKeys(function ($template) {
                return [
                    (string) $template->id => $template->items
                        ->sortBy('sort_order')
                        ->values()
                        ->map(function ($item) {
                            return [
                                'name' => $item->projectStage?->name ?? 'Unknown Stage',
                                'color' => $item->projectStage?->color ?: '#9CA3AF',
                            ];
                        })
                        ->all(),
                ];
            })
            ->all(),
    ];
@endphp

<div class="space-y-6">
    <!-- Stage Template Section -->
    <div class="rounded-xl border border-bgray-200 bg-white p-6 dark:border-darkblack-400 dark:bg-darkblack-600" data-project-stage-template-settings>
        <form id="project-stage-template-settings-form" action="{{ route('projects.settings.stage_template.update', $project) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="mb-6 flex flex-wrap items-center justify-between gap-3 border-b border-bgray-200 pb-4 dark:border-darkblack-400">
                <div>
                    <h3 class="text-xl font-bold text-gray-800 dark:text-white">
                        Stage Template
                    </h3>
                    <p class="mt-0.5 text-xs text-bgray-700 dark:text-bgray-300">
                        Manage the stage template and roadmap snapshot for this project.
                    </p>
                </div>

                <span class="inline-flex items-center gap-1.5 rounded-full bg-bgray-100 px-3 py-1 text-xs font-semibold text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-300">
                    <span>Current:</span>
                    <span class="text-bgray-900 dark:text-white">{{ $allocatedTemplateName }}</span>
                </span>
            </div>

            @if (!$canChangeStageTemplate)
                <div class="mb-5 flex items-start gap-3 rounded-lg border border-warning-200 bg-warning-50/70 p-3.5 text-xs text-warning-300 dark:border-warning-900/50 dark:bg-warning-900/20 dark:text-warning-200">
                    <svg xmlns="http://www.w3.org/2000/svg" class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                    </svg>
                    <span>
                        Stage template cannot be changed because stage work has already started for this project.
                    </span>
                </div>
            @endif

            <div class="space-y-4">
                <div>
                    <label for="settings_stage_template_id" class="mb-2 block text-sm font-medium text-bgray-800 dark:text-bgray-50">
                        Stage Template
                    </label>
                    @if ($canChangeStageTemplate)
                        <select id="settings_stage_template_id" name="stage_template_id" class="tom-select w-full" @disabled(!$canEdit)>
                            <option value="">Select Stage Template</option>
                            @foreach ($stageTemplates as $stageTemplate)
                                <option value="{{ $stageTemplate->id }}" @selected((int) $project->stage_template_id === (int) $stageTemplate->id)>
                                    {{ $stageTemplate->name }}{{ $stageTemplate->is_default ? ' (Default)' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-xs text-error-300" data-stage-template-settings-error></p>
                    @else
                        <select id="settings_stage_template_id" class="w-full cursor-not-allowed rounded-lg border border-bgray-300 bg-bgray-100 px-3 py-2 text-sm font-medium text-bgray-700 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300" disabled>
                            <option selected>{{ $allocatedTemplateName }}</option>
                        </select>
                    @endif
                </div>

                <div class="rounded-lg border border-bgray-200 bg-bgray-50/70 p-4 dark:border-darkblack-400 dark:bg-darkblack-500/40" data-settings-stage-roadmap-preview>
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-bgray-700 dark:text-bgray-300">
                            Stage Roadmap Preview
                        </span>
                        <span class="text-[11px] text-bgray-500 dark:text-bgray-300">
                            Read-only
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 {{ empty($initialPreviewItems) ? 'hidden' : '' }}" data-settings-stage-roadmap-items>
                        @foreach ($initialPreviewItems as $index => $item)
                            <span class="inline-flex items-center gap-2 rounded-full border border-bgray-200 bg-white px-3 py-1.5 text-xs font-semibold text-bgray-800 shadow-xs dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-300">
                                <span class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-bgray-100 text-[10px] font-bold text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-300">{{ $index + 1 }}</span>
                                <span class="inline-flex h-2.5 w-2.5 rounded-full border border-bgray-200 dark:border-darkblack-400" style="background-color: {{ $item['color'] }}"></span>
                                <span>{{ $item['name'] }}</span>
                            </span>
                        @endforeach
                    </div>

                    <p class="text-xs text-bgray-600 dark:text-bgray-300 {{ empty($initialPreviewItems) ? '' : 'hidden' }}" data-settings-stage-roadmap-empty>
                        {{ $canChangeStageTemplate ? 'Select a stage template to preview its ordered stages.' : 'No roadmap snapshot recorded for this project.' }}
                    </p>
                </div>
            </div>

            @if ($canEdit && $canChangeStageTemplate)
                <div class="mt-6 flex justify-end">
                    <button type="submit" id="save-stage-template-btn" class="inline-flex items-center gap-2 rounded-lg bg-success-300 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-success-400 disabled:opacity-50">
                        <svg class="hidden h-4 w-4 animate-spin" id="save-stage-template-spinner" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span id="save-stage-template-btn-text">Save Changes</span>
                    </button>
                </div>
            @endif
        </form>

        <script type="application/json" id="project-settings-stage-templates-config">
            @json($settingsTemplatesConfig)
        </script>
    </div>

    <div class="rounded-xl border border-bgray-200 bg-white p-6 dark:border-darkblack-400 dark:bg-darkblack-600">
        <form id="project-notification-settings-form" action="{{ route('projects.settings.notifications.update', $project) }}" method="POST">
            @csrf
            @method('PUT')

            <!-- Sub heading for this section "Notifications" -->
            <div class="mb-6 flex flex-col gap-1 border-b border-bgray-200 pb-4 dark:border-darkblack-400">
                <h3 class="text-xl font-bold text-gray-800 dark:text-white">
                    Notifications
                </h3>
            </div>

            <!-- Notifications list from config/project_constants.php -->
            <div class="divide-y divide-bgray-200 rounded-xl border border-bgray-200 dark:divide-darkblack-400 dark:border-darkblack-400">
                @foreach ($notificationTypes as $typeKey => $typeLabel)
                    @php
                        $preference = $preferences->get($typeKey);
                        $isEnabled = $preference !== null ? (bool) $preference->is_enabled : true;
                    @endphp
                    <div class="flex items-center justify-between p-4 sm:p-5 transition hover:bg-bgray-50/50 dark:hover:bg-darkblack-500/50">
                        <div class="pr-4">
                            <h4 class="text-base font-semibold text-bgray-900 dark:text-white">
                                {{ $typeLabel }}
                            </h4>
                            <p class="mt-0.5 text-xs text-bgray-700 dark:text-bgray-300">
                                @if ($typeKey === 'timeline_ending_soon')
                                    Receive alerts when project timelines are approaching their end dates.
                                @elseif ($typeKey === 'hosting_ending_soon')
                                    Receive alerts when server and hosting subscriptions are expiring.
                                @else
                                    Receive notifications for {{ strtolower($typeLabel) }}.
                                @endif
                            </p>
                        </div>
                        <div class="flex items-center">
                            <input type="hidden" name="notifications[{{ $typeKey }}]" id="notification_input_{{ $typeKey }}" value="{{ $isEnabled ? '1' : '0' }}">
                            <button type="button" class="switch-btn relative inline-flex h-5 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none {{ $isEnabled ? 'active' : '' }} @if (!$canEdit) opacity-50 cursor-not-allowed @endif" role="switch" aria-checked="{{ $isEnabled ? 'true' : 'false' }}" data-notification-switch data-target-input="notification_input_{{ $typeKey }}" @if (!$canEdit) disabled @endif>
                                <span aria-hidden="true" class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"></span>
                            </button>
                        </div>
                    </div>
                @endforeach

                <div class="flex items-center justify-between p-4 sm:p-5 transition hover:bg-bgray-50/50 dark:hover:bg-darkblack-500/50">
                    <div class="pr-4">
                        <h4 class="text-base font-semibold text-bgray-900 dark:text-white">
                            Public Visibility
                        </h4>
                        <p class="mt-0.5 text-xs text-bgray-700 dark:text-bgray-300">
                            Allow the customer to view this project in the Customer Portal.
                        </p>
                    </div>
                    <div class="flex items-center">
                        <input type="hidden" name="is_public" id="project_is_public_input" value="{{ $project->is_public ? '1' : '0' }}">
                        <button type="button" class="switch-btn relative inline-flex h-5 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none {{ $project->is_public ? 'active' : '' }} @if (!$canEdit) opacity-50 cursor-not-allowed @endif" role="switch" aria-checked="{{ $project->is_public ? 'true' : 'false' }}" data-notification-switch data-target-input="project_is_public_input" @if (!$canEdit) disabled @endif>
                            <span aria-hidden="true" class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"></span>
                        </button>
                    </div>
                </div>
            </div>

            @if ($canEdit)
                <!-- Save settings button -->
                <div class="mt-6 flex justify-end">
                    <button type="submit" id="save-project-settings-btn" class="inline-flex items-center gap-2 rounded-lg bg-success-300 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-success-400 disabled:opacity-50">
                        <svg class="h-4 w-4 animate-spin hidden" id="save-settings-spinner" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span id="save-settings-btn-text">Save Settings</span>
                    </button>
                </div>
            @endif
        </form>
    </div>
</div>
