@php
    $enabled = $setting?->is_enabled ?? false;
    $canManage = $project && !$project->trashed() && auth()->user()->can('project_smo.manage_settings') && auth()->user()->can('project.edit') && auth()->user()->can('update', $project);
    $roles = [
        'posting' => ['Posting Users', $setting?->postingUsers ?? collect(), 'Responsible for social media publishing.'],
        'verification' => ['Verification Users', $setting?->verificationUsers ?? collect(), 'Responsible for verifying published content.'],
    ];
@endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            {{-- <h3 class="text-lg font-bold text-bgray-900 dark:text-white">SMO General Settings</h3>
            <p class="text-sm text-bgray-500">Manage project-level SMO access and responsibilities.</p> --}}
        </div>
        @if ($canManage)<button type="button" data-smo-settings-open data-target="#edit-smo-settings-modal" data-module="SMO Settings" data-url="{{ route('projects.smo.settings.update', $project) }}" data-method="PUT" class="modal-open rounded-lg bg-success-300 px-4 py-2 text-sm font-semibold text-white">Edit Settings</button>@endif
    </div>
    <div class="space-y-4 rounded-xl border border-bgray-200 p-5 dark:border-darkblack-400">
        <div class="flex items-center justify-between"><strong>SMO Management</strong><span class="rounded-full px-3 py-1 text-xs font-semibold {{ $enabled ? 'bg-green-100 text-green-700' : 'bg-bgray-100 text-bgray-600' }}">{{ $enabled ? 'Enabled' : 'Disabled' }}</span></div>
        @foreach ($roles as [$label, $assigned, $help])
            <div><h4 class="text-sm font-semibold">{{ $label }}</h4><p class="text-xs text-bgray-500">{{ $help }}</p><div class="mt-2 flex flex-wrap gap-2">
                @forelse ($assigned as $user)<span class="rounded-lg bg-bgray-100 px-3 py-1.5 text-sm dark:bg-darkblack-500">{{ $user->name }}{{ !$user->is_active ? ' (Inactive)' : '' }}</span>@empty<span class="text-sm text-bgray-500">No users assigned</span>@endforelse
            </div></div>
        @endforeach
    </div>
</div>
@if ($canManage)
    <x-form-modal
        modalId="edit-smo-settings-modal"
        module="SMO Settings"
        formId="projectSmoSettingsForm"
        action="{{ route('projects.smo.settings.update', $project) }}"
        method="PUT"
        button="Save Settings"
        maxWidth="max-w-3xl"
    >
        <div class="flex flex-wrap items-center justify-between gap-3" style="grid-column: 1 / -1;">
            <span class="text-sm font-semibold text-bgray-900 dark:text-white">Enable SMO Management</span>
            <label class="flex cursor-pointer items-center gap-2">
                <input type="checkbox" id="smo-enabled-{{ $project->id }}" data-smo-enabled value="1"
                    @checked($enabled)
                    class="h-5 w-5 cursor-pointer rounded border border-bgray-400 text-success-300 focus:outline-none focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-600">
                <span data-smo-enabled-label class="text-sm font-medium text-bgray-900 dark:text-white">{{ $enabled ? 'Enabled' : 'Disabled' }}</span>
            </label>
            <input type="hidden" name="is_enabled" data-smo-enabled-value value="{{ (int) $enabled }}">
        </div>

        <fieldset data-smo-settings-users class="grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2" style="grid-column: 1 / -1;" @disabled(!$enabled)>
            @foreach ($roles as $role => [$label, $assigned, $help])
                <div class="min-w-0">
                    <label for="smo-{{ $role }}-{{ $project->id }}" class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">
                        {{ $label }} <x-red-star />
                    </label>
                    <select id="smo-{{ $role }}-{{ $project->id }}"
                        name="{{ $role }}_user_ids[]"
                        class="tom-select multiple w-full"
                        data-smo-user-select
                        data-smo-initial-users="{{ $assigned->pluck('id')->implode(',') }}"
                        placeholder="Select {{ $label }}"
                        data-placeholder="Select {{ $label }}"
                        multiple required>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" @selected($assigned->contains('id', $user->id))>
                                {{ $user->name }}
                            </option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-bgray-500">{{ $help }}</p>
                </div>
            @endforeach
        </fieldset>

        <p data-smo-settings-error role="alert" class="hidden whitespace-pre-line rounded-lg bg-red-50 p-3 text-sm text-red-700" style="grid-column: 1 / -1;"></p>
    </x-form-modal>
@endif
