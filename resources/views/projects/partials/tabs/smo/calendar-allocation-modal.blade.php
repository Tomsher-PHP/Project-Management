<x-form-modal :modalId="'smo-calendar-allocation-modal-'.$project->id" module="Configure Content"
    :formId="'projectSmoCalendarAllocationForm-'.$project->id"
    :action="route('projects.smo.calendar.allocations.store',$project)" method="POST" button="Save Configuration" maxWidth="max-w-3xl">
    @php
        $inputClass = 'w-full rounded-lg border border-bgray-300 p-2 focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white';
    @endphp
    <div style="grid-column:1/-1">
        <label class="mb-2 block text-sm font-medium">Posting Date</label>
        <input name="allocated_date" type="text" readonly required class="{{ $inputClass }}">
        <p class="mt-1 text-xs text-bgray-500">Creates one allocation for this date only. Monthly configurations are not changed.</p>
    </div>
    <div>
        <label class="mb-2 block text-sm font-medium">Social Media Platform <x-red-star/></label>
        <select name="smo_platform_id" required class="tom-select w-full">
            <option value="">Select platform</option>
            @foreach ($allocationPlatforms as $platform)
                <option value="{{ $platform->id }}">{{ $platform->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="mb-2 block text-sm font-medium">Content Type <x-red-star/></label>
        <select name="smo_content_type_id" required class="tom-select w-full">
            <option value="">Select content type</option>
            @foreach ($allocationTypes as $type)
                <option value="{{ $type->id }}">{{ $type->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="mb-2 block text-sm font-medium">Allocation Type <x-red-star/></label>
        <select name="allocation_type" required class="tom-select-no-search w-full">
            <option value="regular">Regular</option>
            <option value="additional" selected>Additional</option>
        </select>
    </div>
    <div data-single-date-billing>
        <label class="mb-2 block text-sm font-medium">Billing Type <x-red-star/></label>
        <select name="billing_type" required class="tom-select-no-search w-full">
            <option value="">Select billing type</option>
            <option value="paid">Paid</option>
            <option value="unpaid">Unpaid</option>
        </select>
    </div>
    <div style="grid-column:1/-1">
        <label class="mb-2 block text-sm font-medium">Reason / Notes <x-red-star/></label>
        <textarea name="reason" rows="3" required maxlength="2000" class="{{ $inputClass }}"></textarea>
        <label data-single-date-past class="mt-2 hidden text-sm">
            <input type="checkbox" name="confirm_past" value="1" class="h-4 w-4">
            Confirm creation of a posting allocation for a past date.
        </label>
        <p class="mt-2 hidden whitespace-pre-line text-sm text-red-600" data-single-date-error role="alert"></p>
    </div>
    <input type="hidden" data-single-date-today value="{{ $today->toDateString() }}">
</x-form-modal>
