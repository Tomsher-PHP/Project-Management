<x-form-modal :modalId="$modalId" module="SMO Post" :formId="$formId" action="" method="PATCH" button="Save Post" maxWidth="max-w-3xl">
    <input type="hidden" name="workflow_version" value="0">
    <div class="hidden rounded-lg bg-red-50 p-3 text-sm text-red-700 whitespace-pre-line" role="alert" data-calendar-post-error style="grid-column: 1 / -1;"></div>
    <div class="rounded-lg bg-bgray-100 p-3 text-sm dark:bg-darkblack-500" style="grid-column: 1 / -1;">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <p data-post-platform class="font-semibold text-bgray-900 dark:text-white"></p>
                <p data-post-content-type class="text-xs text-bgray-500 dark:text-bgray-300"></p>
                <p data-post-workflow class="mt-1 text-xs text-bgray-500 dark:text-bgray-300"></p>
                <p data-post-timeline class="mt-1 text-xs text-bgray-500 dark:text-bgray-300"></p>
            </div>
            <span data-post-mode class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-bgray-700 dark:bg-darkblack-400 dark:text-white"></span>
        </div>
        <p data-post-readonly class="hidden mt-2 text-xs text-bgray-500">This allocation is read-only. Editing requires a permitted workflow status, active timeline/configuration, and an authorized posting user or manager.</p>
    </div>

    <div>
        <label for="{{ $formId }}-allocated-type" class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">Configured Content Type</label>
        <input id="{{ $formId }}-allocated-type" type="text" data-post-allocated-type readonly
            class="w-full rounded-lg border border-gray-300 bg-bgray-100 p-2 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400">
    </div>

    <div>
        <label for="{{ $formId }}-actual-type" class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">Actual Content Type <x-red-star /></label>
        <select id="{{ $formId }}-actual-type" name="actual_content_type_id" required class="tom-select-no-search w-full">
            <option value="">Select Content Type</option>
            @foreach ($postContentTypes as $type)
                <option value="{{ $type->id }}" data-master-active="{{ (int) $type->is_active }}">
                    {{ $type->name }}{{ !$type->is_active ? ' (Inactive)' : '' }}
                </option>
            @endforeach
        </select>
        <p class="mt-1 text-xs text-bgray-500">Changes affect only this individual post.</p>
    </div>

    <div>
        <label for="{{ $formId }}-allocated" class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">Allocated Date</label>
        <input id="{{ $formId }}-allocated" type="text" data-post-allocated readonly
            class="w-full rounded-lg border border-gray-300 bg-bgray-100 p-2 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400">
    </div>
    <div>
        <label for="{{ $formId }}-scheduled" class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">Scheduled Posting Date <x-red-star /></label>
        <input id="{{ $formId }}-scheduled" type="text" name="scheduled_date" required autocomplete="off"
            data-min-date=""
            data-max-date=""
            class="datepicker w-full rounded-lg border border-gray-300 p-2 focus:border-success-300 focus:ring-0 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400">
    </div>
    <div style="grid-column: 1 / -1;">
        <label for="{{ $formId }}-title" class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">Post Title <x-red-star /></label>
        <input id="{{ $formId }}-title" type="text" name="title" required maxlength="255"
            class="w-full rounded-lg border border-gray-300 p-2 focus:border-success-300 focus:ring-0 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400">
    </div>
    <div style="grid-column: 1 / -1;">
        <label for="{{ $formId }}-description" class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">Description / Caption</label>
        <textarea id="{{ $formId }}-description" name="description" rows="4" maxlength="10000"
            class="w-full rounded-lg border border-gray-300 p-2 focus:border-success-300 focus:ring-0 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400"></textarea>
    </div>
    <div style="grid-column: 1 / -1;">
        <label for="{{ $formId }}-attachments" class="mb-2.5 block text-left text-sm text-bgray-700 dark:text-bgray-50">Attachments</label>
        <div data-post-existing-files class="mb-2 space-y-2"></div>
        <input id="{{ $formId }}-attachments" type="file" name="attachments[]" multiple
            accept=".jpg,.jpeg,.png,.webp,.pdf,.mp4,.mov"
            class="w-full rounded-lg border border-gray-300 p-2 text-sm dark:border-darkblack-400 dark:text-white">
        <p class="mt-1 text-xs text-bgray-500">Up to 5 new files per save, 50 MB each, maximum 20 files per post.</p>
    </div>
    <div style="grid-column: 1 / -1;">
        <label class="flex items-center gap-2">
            <input type="checkbox" name="is_active" value="1" checked
                class="h-5 w-5 cursor-pointer rounded border border-bgray-400 text-success-300 focus:outline-none focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-600">
            <span data-post-active-label class="text-sm font-medium text-bgray-900 dark:text-white">Active</span>
        </label>
    </div>
</x-form-modal>
