<!-- Create Project Modal content start -->
<x-form-modal modalId="multi-step-modal" module="Project" formId="projectForm" action="{{ route('projects.store') }}" button="Create Project">

    <!-- Row 1: Project Name (Full Width) -->
    <div class="md:col-span-2">
        <label for="name" class="mb-2.5 block text-left text-sm text-bgray-800 dark:text-bgray-50">Project Name <x-red-star /></label>
        <input type="text" name="name" id="name" class="w-full rounded-lg border border-gray-300 p-2 focus:border focus:border-success-300 focus:ring-0 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400" placeholder="Enter project name">
        @error('name')
            <p class="mt-2 text-sm text-error-300">
                {{ $message }}
            </p>
        @enderror
    </div>

    <!-- 2. Customer -->
    <div>
        <label class="mb-2.5 block text-left text-sm text-bgray-800 dark:text-bgray-50">Customer <x-red-star /></label>
        <select name="customer_id" id="customer_id" class="tom-select w-full">
            <option value="">Select Customer</option>
            @foreach ($customers as $customer)
                <option value="{{ $customer->id }}" @if (!empty($customer->customer_code)) data-subtype="{{ $customer->customer_code }}" @endif>{{ $customer->name }}</option>
            @endforeach
        </select>
        @error('customer_id')
            <p class="mt-2 text-sm text-error-300">
                {{ $message }}
            </p>
        @enderror
    </div>

    <!-- 3. Project Flow -->
    <div>
        <label class="mb-2.5 block text-left text-sm text-bgray-800 dark:text-bgray-50">Project Flow <x-red-star /></label>
        <select name="project_flow" id="project_flow" class="tom-select-no-search w-full">
            @php
                $defaultProjectFlow = old('project_flow', 'agile');
            @endphp
            @foreach ($types as $key => $type)
                <option value="{{ $key }}" {{ (string) $defaultProjectFlow === (string) $key ? 'selected' : '' }}>{{ $type }}</option>
            @endforeach
        </select>
        @error('project_flow')
            <p class="mt-2 text-sm text-error-300">
                {{ $message }}
            </p>
        @enderror
    </div>

    <!-- 4. Service Types -->
    <div>
        <label class="mb-2.5 block text-left text-sm text-bgray-800 dark:text-bgray-50">Service Types</label>
        <select name="service_type_ids[]" id="create_project_service_type_ids" multiple class="tom-select-multiple w-full">
            <option value="">Select Service Types</option>
            @foreach ($serviceTypes as $serviceType)
                <option value="{{ $serviceType->id }}" @if (!empty($serviceType->code)) data-subtype="{{ $serviceType->code }}" @endif>{{ $serviceType->serviceGroup ? $serviceType->serviceGroup->name . ' · ' . $serviceType->name : $serviceType->name }}</option>
            @endforeach
        </select>
        @error('service_type_ids')
            <p class="mt-2 text-sm text-error-300">
                {{ $message }}
            </p>
        @enderror
    </div>

    <!-- 5. Project Categories -->
    <div>
        <label class="mb-2.5 block text-left text-sm text-bgray-800 dark:text-bgray-50">Project Categories</label>
        <select name="project_category_ids[]" id="create_project_category_ids" multiple class="tom-select-multiple w-full">
            <option value="">Select Project Categories</option>
            @foreach ($projectCategories->where('is_active', true) as $category)
                <option value="{{ $category->id }}" @if (!empty($category->code)) data-subtype="{{ $category->code }}" @endif>{{ $category->name }}</option>
            @endforeach
        </select>
        @error('project_category_ids')
            <p class="mt-2 text-sm text-error-300">
                {{ $message }}
            </p>
        @enderror
    </div>

    <!-- 6. Priority -->
    <div>
        <label class="mb-2.5 block text-left text-sm text-bgray-800 dark:text-bgray-50">Priority <x-red-star /></label>
        <select name="priority" id="priority" class="tom-select-no-search w-full">
            @php
                $defaultProjectPriority = old('priority', 'medium');
            @endphp
            @foreach ($priorities as $key => $priority)
                <option value="{{ $key }}" {{ (string) $defaultProjectPriority === (string) $key ? 'selected' : '' }}>{{ $priority['label'] }}</option>
            @endforeach
        </select>
        @error('priority')
            <p class="mt-2 text-sm text-error-300">
                {{ $message }}
            </p>
        @enderror
    </div>

    <!-- 7. Stage Template -->
    <div>
        <label class="mb-2.5 block text-left text-sm text-bgray-800 dark:text-bgray-50">Stage Template <x-red-star /></label>
        <select name="stage_template_id" id="create_project_stage_template_id" class="tom-select w-full">
            <option value="">Select Stage Template</option>
            @foreach ($stageTemplates as $stageTemplate)
                <option value="{{ $stageTemplate->id }}" @selected((int) old('stage_template_id', $defaultStageTemplateId) === (int) $stageTemplate->id)>
                    {{ $stageTemplate->name }}{{ $stageTemplate->is_default ? ' (Default)' : '' }}
                </option>
            @endforeach
        </select>
        @error('stage_template_id')
            <p class="mt-2 text-sm text-error-300">
                {{ $message }}
            </p>
        @enderror
    </div>

    <!-- Row 5: Stage Roadmap Preview (Full Width) -->
    <div class="md:col-span-2 rounded-lg border border-bgray-200 bg-bgray-50/70 p-4 dark:border-darkblack-400 dark:bg-darkblack-500/40" data-create-stage-roadmap-preview>
        <div class="mb-2 flex items-center justify-between gap-2">
            <span class="text-xs font-semibold uppercase tracking-wider text-bgray-700 dark:text-bgray-300">
                Stage Roadmap Preview
            </span>
            <span class="text-[11px] text-bgray-500 dark:text-bgray-300">
                Read-only
            </span>
        </div>
        <div class="flex flex-wrap items-center gap-2" data-create-stage-roadmap-items></div>
        <p class="hidden text-xs text-bgray-800 dark:text-bgray-300" data-create-stage-roadmap-empty>
            Select a stage template to preview its ordered stages.
        </p>
    </div>

</x-form-modal>

@php
    $createProjectTemplatesConfig = [
        'defaultTemplateId' => $defaultStageTemplateId,
        'templates' => $stageTemplates
            ->mapWithKeys(function ($template) {
                return [
                    (string) $template->id => $template->items
                        ->sortBy('sort_order')
                        ->values()
                        ->map(function ($item) {
                            return [
                                'id' => $item->project_stage_id,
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
<script type="application/json" id="create-project-stage-templates-config">
    @json($createProjectTemplatesConfig)
</script>
