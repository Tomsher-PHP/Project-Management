@php
    $extraInput = 'w-full rounded-lg border border-bgray-300 bg-white p-2 text-sm dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white';
@endphp
<div data-extra-period data-start="{{ $activePeriod[0]->toDateString() }}" data-end="{{ $activePeriod[1]->toDateString() }}" class="rounded bg-bgray-100 p-3 text-sm dark:bg-darkblack-500" style="grid-column:1/-1">
    Active timeline: {{ $activePeriod[0]->format('d M Y') }} – {{ $activePeriod[1]->format('d M Y') }}
    @if ($editExtra)<p class="mt-1 text-xs">Platform and type cannot change; only unused future allocations are adjusted. Enter a new reason.</p>@endif
</div>
<div>
    <label class="mb-2 block text-sm font-semibold">Platform <x-red-star/></label>
    <select name="smo_platform_id" required class="tom-select w-full"><option value="">Select Platform</option>
        @foreach ($platforms->where('is_active',true) as $platform)<option value="{{ $platform->id }}">{{ $platform->name }}</option>@endforeach
    </select>
</div>
<div>
    <label class="mb-2 block text-sm font-semibold">Content Type <x-red-star/></label>
    <select name="smo_content_type_id" required class="tom-select w-full"><option value="">Select Type</option>
        @foreach ($contentTypes->where('is_active',true) as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach
    </select>
</div>
<div>
    <label class="mb-2 block text-sm font-semibold">Additional Posts / Month <x-red-star/></label>
    <input name="monthly_target" type="number" min="1" max="28" step="1" value="1" required class="{{ $extraInput }}">
</div>
<div>
    <label class="mb-2 block text-sm font-semibold">Billing Type <x-red-star/></label>
    <select name="billing_type" required class="tom-select-no-search w-full"><option value="">Select billing type</option><option value="paid">Paid (chargeable)</option><option value="unpaid">Unpaid (non-chargeable)</option></select>
</div>
<div>
    <label class="mb-2 block text-sm font-semibold">Apply To <x-red-star/></label>
    <select name="scope" required class="tom-select-no-search w-full"><option value="month">Specific month</option><option value="remaining">Selected month onwards</option><option value="entire">Entire active timeline</option></select>
</div>
<div data-extra-month>
    <label class="mb-2 block text-sm font-semibold">Effective Month <x-red-star/></label>
    <select name="month" required class="tom-select-no-search w-full"><option value="">Select month</option>
        @for ($m=$activePeriod[0]->startOfMonth(); $m->lte($activePeriod[1]) && $m->lt($activePeriod[0]->startOfMonth()->addMonthsNoOverflow(120)); $m=$m->addMonthNoOverflow())
            <option value="{{ $m->format('Y-m') }}">{{ $m->format('F Y') }}</option>
        @endfor
    </select>
</div>
<fieldset style="grid-column:1/-1">
    <legend class="mb-2 text-sm font-semibold">Posting Days <span data-extra-day-count class="ml-2 text-bgray-500">0 selected</span></legend>
    <div class="grid grid-cols-4 gap-1.5 sm:grid-cols-7">
        @for ($d=1;$d<=28;$d++)
            <label class="flex cursor-pointer items-center gap-1 rounded border border-bgray-200 p-2 text-xs dark:border-darkblack-400">
                <input type="checkbox" name="days[]" value="{{ $d }}" class="h-4 w-4 rounded border-bgray-400 text-success-300"> {{ str_pad($d,2,'0',STR_PAD_LEFT) }}
            </label>
        @endfor
    </div>
    <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="last_day" value="1"> Last day of the month</label>
    <p class="mt-1 text-xs text-bgray-500">Only dates within the active timeline count. Partial months may contain fewer allocations.</p>
</fieldset>
<div style="grid-column:1/-1">
    <label class="mb-2 block text-sm font-semibold">Reason / Client Requirement <x-red-star/></label>
    <textarea name="reason" rows="3" maxlength="2000" required class="{{ $extraInput }}"></textarea>
    @unless ($editExtra)
        <label class="mt-2 flex items-center gap-2 text-xs"><input name="confirm_past" type="checkbox" value="1"> Confirm generation for elapsed dates, if selected.</label>
    @endunless
</div>
<p class="rounded bg-bgray-100 p-3 text-sm dark:bg-darkblack-500" style="grid-column:1/-1">Selected dates across applicable months: <strong data-extra-total>0</strong>@if ($editExtra)<span class="block text-xs text-bgray-500">Existing prepared and elapsed allocations are preserved; this is the desired schedule, not the number of new rows.</span>@endif</p>
<p data-smo-extra-error role="alert" class="hidden whitespace-pre-line rounded bg-red-50 p-2 text-sm text-red-700" style="grid-column:1/-1"></p>
