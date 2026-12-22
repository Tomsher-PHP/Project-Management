@extends('layouts.master')

@section('page-content')
    <!-- Page starts -->
    <div class="mb-6 flex flex-wrap items-center gap-3">
        <x-back-button :url="route('settings.index')" label="Back" />

        @can('project_settings.create')
            <x-button.create-button type="button" class="modal-open" data-target="#multi-step-modal" data-module="Project Stage" data-url="{{ route('settings.project-stages.store') }}" data-method="POST" data-sort_order="{{ $nextSortOrder }}" data-color="#22C55E" label="Project Stage" />
        @endcan

        <x-filters.button />
    </div>

    <!-- write your code here-->
    <div class="2xl:flex 2xl:space-x-[48px]">
        <section class="mb-6 2xl:mb-0 2xl:flex-1">
            <div class="w-full rounded-lg bg-white px-[24px] py-[20px] dark:bg-darkblack-600">
                @include('settings.project-tabs', ['currentTab' => 'stages'])

                @php
                    $canCreateStageSettings = auth()->user()?->can('project_settings.create') ?? false;
                    $canEditStageSettings = auth()->user()?->can('project_settings.edit') ?? false;
                    $canDeleteStageSettings = auth()->user()?->can('project_settings.delete') ?? false;
                @endphp

                <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
                    <!-- Left Section: Project Stages -->
                    <div class="xl:col-span-7 flex flex-col space-y-5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="text-base font-bold text-bgray-900 dark:text-white">Project Stages</h3>
                                <p class="text-xs text-bgray-600 dark:text-bgray-300">
                                    Drag active stages into the template builder on the right to add them.
                                </p>
                            </div>
                        </div>

                        <div class="table-content w-full overflow-x-auto">
                            <table class="w-full" data-stage-library-table>
                                <tr class="border-b border-bgray-300 dark:border-darkblack-400">
                                    <td class="py-4 pr-3">
                                        <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">#</span>
                                    </td>
                                    <td class="inline-block w-[220px] px-4 py-5 lg:w-auto xl:px-2">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <x-sorting.sortable-column column="name" label="Name" />
                                        </div>
                                    </td>
                                    <td class="px-4 py-5 xl:w-[130px] xl:px-2">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <x-sorting.sortable-column column="sort_order" label="Sort Order" />
                                        </div>
                                    </td>
                                    <td class="px-4 py-5 xl:w-[120px] xl:px-2">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">Is Active</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-5 xl:w-[130px] xl:px-2">
                                        <div class="flex w-full items-center space-x-2.5">
                                            <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">Actions</span>
                                        </div>
                                    </td>
                                </tr>
                                @php
                                    $startNumber = ($projectStages->currentPage() - 1) * $projectStages->perPage();
                                @endphp
                                @forelse ($projectStages as $key => $projectStage)
                                    <tr
                                        class="border-b border-bgray-300 dark:border-darkblack-400 {{ config('assets.classes.table_row_hover') }} {{ $projectStage->is_active && $canEditStageSettings ? 'cursor-grab' : '' }}"
                                        draggable="{{ $projectStage->is_active && $canEditStageSettings ? 'true' : 'false' }}"
                                        data-stage-library-item
                                        data-stage-id="{{ $projectStage->id }}"
                                        data-stage-name="{{ $projectStage->name }}"
                                        data-stage-code="{{ $projectStage->code ?: '--' }}"
                                        data-stage-color="{{ $projectStage->color ?: '#9CA3AF' }}"
                                        data-stage-active="{{ $projectStage->is_active ? '1' : '0' }}"
                                    >
                                        <td class="py-5 pr-3">
                                            <div class="flex items-center gap-2">
                                                @if ($projectStage->is_active && $canEditStageSettings)
                                                    <span class="text-bgray-400 dark:text-bgray-300" title="Drag stage to template">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 6h.01M8 12h.01M8 18h.01M16 6h.01M16 12h.01M16 18h.01" />
                                                        </svg>
                                                    </span>
                                                @endif
                                                <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">{{ $startNumber + $loop->iteration }}</span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-5 xl:px-2">
                                            <div class="flex w-full items-center space-x-2.5">
                                                <span class="inline-flex h-3 w-3 shrink-0 rounded-full border border-bgray-200 dark:border-darkblack-400" style="background-color: {{ $projectStage->color ?: '#E5E7EB' }}"></span>
                                                <div class="space-y-1">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <p class="text-base font-semibold text-bgray-900 dark:text-white">
                                                            {{ $projectStage->name }}
                                                        </p>
                                                        @if ($projectStage->is_system)
                                                            <span class="inline-flex rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-[0.08em] text-warning-600 dark:bg-warning-900/30 dark:text-warning-200">
                                                                System
                                                            </span>
                                                        @endif
                                                        @if ($projectStage->is_default)
                                                            <span class="inline-flex px-2 py-0.5 text-[10px] font-bold uppercase tracking-[0.08em] text-success-300">
                                                                Default
                                                            </span>
                                                        @endif
                                                    </div>
                                                    <p class="text-sm text-bgray-700 dark:text-bgray-300">
                                                        {{ $projectStage->code ?: '--' }}
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-4 py-5 xl:w-[130px] xl:px-2">
                                            <div class="flex w-full items-center text-center">
                                                <span class="block rounded-md bg-success-50 px-4 py-1.5 text-sm font-semibold leading-[22px] text-success-400 dark:bg-darkblack-500 dark:text-bgray-50">{{ $projectStage->sort_order }}</span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-5 xl:w-[120px] xl:px-2">
                                            <div class="flex w-full items-center">
                                                <x-status-toggle :model="$projectStage" route="settings.project_stage.toggleStatus" entity="project_stage" permission="project_settings.edit" />
                                            </div>
                                        </td>
                                        <td class="px-4 py-5 xl:w-[130px] xl:px-2">
                                            <div class="flex w-full items-center space-x-2">
                                                @can('project_settings.edit')
                                                    <x-edit-button action="javascript:void(0)" class="edit-record" data-modal="multi-step-modal" data-url="{{ route('settings.project-stages.update', $projectStage->id) }}" data-name="{{ $projectStage->name }}" data-color="{{ $projectStage->color }}" data-is_default="{{ (int) $projectStage->is_default }}" data-sort_order="{{ $projectStage->sort_order }}" data-method="PUT" data-module="Project Stage" title="Edit Project Stage" />
                                                @endcan
                                                @can('project_settings.delete')
                                                    @if (!$projectStage->is_system)
                                                        <x-delete-form :action="route('settings.project-stages.destroy', $projectStage->id)" />
                                                    @endif
                                                @endcan
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <x-table-no-data :col-span="5" message="No project stages found." />
                                @endforelse
                            </table>
                        </div>
                        <x-pagination :paginator="$projectStages" :per-page="$perPage" />
                    </div>

                    <!-- Right Section: Stage Templates -->
                    <div
                        class="xl:col-span-5 rounded-xl border border-bgray-200 bg-bgray-50/60 p-4 dark:border-darkblack-400 dark:bg-darkblack-500/40"
                        data-stage-template-panel
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-bgray-200 pb-3 dark:border-darkblack-400">
                            <div>
                                <h3 class="text-base font-bold text-bgray-900 dark:text-white">Stage Templates</h3>
                                <p class="text-xs text-bgray-600 dark:text-bgray-300">
                                    Configure reusable stage sequences for projects.
                                </p>
                            </div>

                            @if ($canCreateStageSettings)
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-success-300 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-success-400"
                                    data-stage-template-create
                                >
                                    <span>+ New Template</span>
                                </button>
                            @endif
                        </div>

                        <!-- Template Selector & Actions -->
                        <div class="mt-4 space-y-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <div class="min-w-[200px] flex-1">
                                    <select
                                        class="w-full rounded-lg border border-bgray-300 bg-white px-3 py-2 text-sm font-medium text-bgray-900 focus:border-success-300 focus:outline-none dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-white"
                                        data-stage-template-select
                                        aria-label="Select Stage Template"
                                    >
                                        @forelse ($stageTemplates as $template)
                                            <option value="{{ $template->id }}" @selected($selectedTemplate && $selectedTemplate->id === $template->id)>
                                                {{ $template->name }}{{ $template->is_default ? ' (Default)' : '' }}{{ !$template->is_active ? ' (Inactive)' : '' }}
                                            </option>
                                        @empty
                                            <option value="">No templates created yet</option>
                                        @endforelse
                                    </select>
                                </div>

                                <div class="flex items-center gap-1.5" data-stage-template-actions>
                                    @if ($canEditStageSettings)
                                        <button
                                            type="button"
                                            class="rounded-lg border border-bgray-300 bg-white px-2.5 py-2 text-xs font-semibold text-bgray-700 transition hover:bg-bgray-100 disabled:cursor-not-allowed disabled:opacity-50 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-200 dark:hover:bg-darkblack-500"
                                            data-stage-template-toggle-status
                                            title="Toggle Active Status"
                                        >
                                            Active
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-lg border border-bgray-300 bg-white px-2.5 py-2 text-xs font-semibold text-bgray-700 transition hover:bg-bgray-100 disabled:cursor-not-allowed disabled:opacity-50 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-200 dark:hover:bg-darkblack-500"
                                            data-stage-template-edit
                                            title="Edit Template Details"
                                        >
                                            Edit
                                        </button>
                                    @endif
                                    @if ($canDeleteStageSettings)
                                        <button
                                            type="button"
                                            class="rounded-lg border border-error-200 bg-white px-2.5 py-2 text-xs font-semibold text-error-300 transition hover:bg-error-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-darkblack-400 dark:bg-darkblack-600 dark:hover:bg-darkblack-500"
                                            data-stage-template-delete
                                            title="Delete Template"
                                        >
                                            Delete
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <!-- Selected Template Meta -->
                            <div class="rounded-lg border border-bgray-200 bg-white p-3 dark:border-darkblack-400 dark:bg-darkblack-600" data-stage-template-meta>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-semibold text-bgray-900 dark:text-white" data-stage-template-title>
                                            {{ $selectedTemplate?->name ?? 'No Template Selected' }}
                                        </span>
                                        <span class="hidden rounded-full bg-success-50 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-success-400 dark:bg-darkblack-500" data-stage-template-default-badge>
                                            Default
                                        </span>
                                        <span class="hidden rounded-full bg-bgray-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-bgray-600 dark:bg-darkblack-500 dark:text-bgray-300" data-stage-template-inactive-badge>
                                            Inactive
                                        </span>
                                    </div>
                                    <span class="hidden rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-semibold text-warning-600 dark:bg-warning-900/30 dark:text-warning-200" data-stage-template-dirty-badge>
                                        Unsaved changes
                                    </span>
                                </div>
                                <p class="mt-1 text-xs text-bgray-600 dark:text-bgray-300" data-stage-template-description>
                                    {{ $selectedTemplate?->description ?: 'Select or create a template to manage its stage order.' }}
                                </p>
                            </div>
                        </div>

                        <!-- Template Stages Workspace -->
                        <div class="mt-4">
                            <div class="mb-2 flex items-center justify-between">
                                <span class="text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-300">
                                    Template Stages (<span data-template-stage-count>0</span>)
                                </span>
                                <span class="text-[11px] text-bgray-500 dark:text-bgray-300">
                                    Drag handle to reorder
                                </span>
                            </div>

                            <div
                                class="min-h-[220px] space-y-2 rounded-lg border border-bgray-200 bg-white p-3 dark:border-darkblack-400 dark:bg-darkblack-600"
                                data-template-stage-workspace
                            >
                                <div class="rounded-lg border border-dashed border-bgray-300 px-4 py-6 text-center text-xs text-bgray-500 dark:border-darkblack-400 dark:text-bgray-300" data-template-stage-empty>
                                    Select a template or create one to configure its stages.
                                </div>
                                <div
                                    class="hidden h-16 items-center justify-center rounded-lg border border-dashed border-bgray-300 bg-bgray-50/60 text-xs text-bgray-500 dark:border-darkblack-400 dark:bg-darkblack-500/30 dark:text-bgray-300"
                                    data-template-stage-dropzone
                                >
                                    Drop active stage here
                                </div>
                            </div>

                            @if ($canEditStageSettings)
                                <div class="mt-3 flex items-center justify-end gap-2">
                                    <button
                                        type="button"
                                        class="inline-flex items-center rounded-lg bg-success-300 px-4 py-2 text-xs font-semibold text-white transition hover:bg-success-400 disabled:cursor-not-allowed disabled:opacity-50"
                                        data-template-stage-save
                                        disabled
                                    >
                                        Save Template Stages
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
    <!-- write your code here-->
    <!-- Page ends -->

    <!-- Project Stage Modal content start -->
    <x-form-modal modalId="multi-step-modal" module="Project Stage" formId="projectStageForm" action="{{ route('settings.project-stages.store') }}" button="Create Project Stage">

        <div>
            <label class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">Name <x-red-star /></label>
            <input type="text" name="name" class="w-full rounded-lg border border-gray-300 p-2 focus:border focus:border-success-300 focus:ring-0 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400">
        </div>

        <div>
            <label class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">Color</label>
            <input type="color" name="color" value="#22C55E" class="h-12 w-full rounded-lg border border-gray-300 p-2 focus:border focus:border-success-300 focus:ring-0 dark:bg-darkblack-500 dark:border-darkblack-400">
        </div>

        <div>
            <label class="mb-2.5 flex items-center gap-1.5 text-left text-sm text-bgray-700 dark:text-bgray-50">
                <span>Sort Order <x-red-star /></span>
                <span class="group relative inline-flex cursor-help">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-bgray-600 transition group-hover:text-success-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.852l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                    </svg>
                    <span class="pointer-events-none absolute bottom-full right-0 z-20 mb-2 hidden w-56 rounded-lg bg-bgray-600 px-3 py-2.5 text-sm font-medium leading-6 text-white shadow-lg group-hover:block">
                        Lower numbers appear earlier in project stage lists and stage menus.
                    </span>
                </span>
            </label>
            <input type="number" name="sort_order" class="w-full rounded-lg border border-gray-300 p-2 focus:border focus:border-success-300 focus:ring-0 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400">
        </div>

        <label for="is_default" class="flex cursor-pointer items-center gap-2">
            <input type="checkbox" name="is_default" id="is_default" value="1" class="h-5 w-5 cursor-pointer rounded border border-bgray-400 text-success-300 focus:outline-none focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-600">
            <span class="flex items-center gap-1.5 text-sm font-semibold text-gray-700 dark:text-bgray-50">
                <span>Is Default</span>
                <span class="group relative inline-flex cursor-help">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-bgray-600 transition group-hover:text-success-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.852l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                    </svg>
                    <span class="pointer-events-none absolute bottom-full left-0 z-20 mb-2 hidden w-60 rounded-lg bg-bgray-600 px-3 py-2.5 text-sm font-medium leading-6 text-white shadow-lg group-hover:block">
                        The default project stage is preselected when a new project is created.
                    </span>
                </span>
            </span>
        </label>

    </x-form-modal>

    <!-- Stage Template Create/Edit Modal -->
    <div id="stage-template-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4">
        <div class="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl dark:bg-darkblack-600">
            <div class="mb-4 flex items-center justify-between border-b border-bgray-200 pb-3 dark:border-darkblack-400">
                <h3 class="text-lg font-bold text-bgray-900 dark:text-white" data-stage-template-modal-title>Create Stage Template</h3>
                <button type="button" class="text-bgray-500 hover:text-bgray-900 dark:text-bgray-300 dark:hover:text-white" data-stage-template-modal-close aria-label="Close modal">
                    ✕
                </button>
            </div>

            <form data-stage-template-form class="space-y-4">
                <div>
                    <label for="stage_template_name" class="mb-1.5 block text-sm font-medium text-bgray-700 dark:text-bgray-50">Template Name <x-red-star /></label>
                    <input type="text" id="stage_template_name" name="name" maxlength="150" class="w-full rounded-lg border border-bgray-300 p-2 text-sm focus:border-success-300 focus:outline-none dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white" required>
                    <p class="mt-1 hidden text-xs text-error-300" data-stage-template-error="name"></p>
                </div>

                <div>
                    <label for="stage_template_description" class="mb-1.5 block text-sm font-medium text-bgray-700 dark:text-bgray-50">Description</label>
                    <textarea id="stage_template_description" name="description" rows="2" class="w-full rounded-lg border border-bgray-300 p-2 text-sm focus:border-success-300 focus:outline-none dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"></textarea>
                    <p class="mt-1 hidden text-xs text-error-300" data-stage-template-error="description"></p>
                </div>

                <div class="flex flex-wrap items-center gap-6">
                    <label for="stage_template_is_active" class="flex cursor-pointer items-center gap-2">
                        <input type="checkbox" id="stage_template_is_active" name="is_active" value="1" checked class="h-4 w-4 rounded border-bgray-400 text-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500">
                        <span class="text-sm font-medium text-bgray-700 dark:text-bgray-50">Is Active</span>
                    </label>

                    <label for="stage_template_is_default" class="flex cursor-pointer items-center gap-2">
                        <input type="checkbox" id="stage_template_is_default" name="is_default" value="1" class="h-4 w-4 rounded border-bgray-400 text-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500">
                        <span class="text-sm font-medium text-bgray-700 dark:text-bgray-50">Set as Default Template</span>
                    </label>
                </div>
                <p class="hidden text-xs text-error-300" data-stage-template-error="is_default"></p>

                <div data-stage-template-initial-stages-wrapper>
                    <label class="mb-1.5 block text-sm font-medium text-bgray-700 dark:text-bgray-50">
                        Initial Stages <x-red-star />
                    </label>
                    <div class="max-h-48 space-y-1.5 overflow-y-auto rounded-lg border border-bgray-200 p-2.5 dark:border-darkblack-400">
                        @forelse ($activeMasterStages as $masterStage)
                            <label class="flex cursor-pointer items-center gap-2 rounded px-2 py-1 hover:bg-bgray-50 dark:hover:bg-darkblack-500">
                                <input
                                    type="checkbox"
                                    name="stage_ids[]"
                                    value="{{ $masterStage->id }}"
                                    @checked($masterStage->is_default)
                                    class="h-4 w-4 rounded border-bgray-400 text-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500"
                                >
                                <span class="inline-flex h-2.5 w-2.5 rounded-full" style="background-color: {{ $masterStage->color ?: '#9CA3AF' }}"></span>
                                <span class="text-sm text-bgray-900 dark:text-white">{{ $masterStage->name }}</span>
                            </label>
                        @empty
                            <p class="text-xs text-bgray-500 dark:text-bgray-300">No active master stages available.</p>
                        @endforelse
                    </div>
                    <p class="mt-1 hidden text-xs text-error-300" data-stage-template-error="stage_ids"></p>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" class="rounded-lg border border-bgray-300 bg-white px-4 py-2 text-sm font-medium text-bgray-700 hover:bg-bgray-50 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-200" data-stage-template-modal-close>
                        Cancel
                    </button>
                    <button type="submit" class="rounded-lg bg-success-300 px-4 py-2 text-sm font-semibold text-white hover:bg-success-400" data-stage-template-submit>
                        Create Template
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Filter drawer -->
    <x-filters.drawer>
        <x-filters.input-search name="search" label="Project Stage Name" />
        <x-filters.select name="is_active" label="Is Active" :options="[
            1 => 'Active',
            0 => 'Inactive',
        ]" />
    </x-filters.drawer>
    <!-- Filter drawer end -->

    @php
        $stageTemplatesConfig = [
            'templates' => $templatesPayload,
            'selectedTemplateId' => $selectedTemplate?->id,
            'storeTemplateUrl' => route('settings.project_stages.templates.store'),
            'canCreate' => $canCreateStageSettings,
            'canEdit' => $canEditStageSettings,
            'canDelete' => $canDeleteStageSettings,
        ];
    @endphp
    <script type="application/json" id="stage-templates-config">
        @json($stageTemplatesConfig)
    </script>

    @push('scripts')
        @vite('resources/js/settings/stages-settings.js')
    @endpush
@endsection
