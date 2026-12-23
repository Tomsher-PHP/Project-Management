@php
    $extraCanManage = $canManageSmo && ($setting?->is_enabled ?? false) && $activePeriod;
    $extraRows = $additionalRequirements ?? collect();
@endphp
<section class="space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h3 class="text-base font-bold text-bgray-900 dark:text-white">Additional &amp; Single-date Requirements</h3>
            <p class="text-xs text-bgray-500">One-time calendar allocations and extra client requirements. The original recurring configuration is not overwritten.</p>
        </div>
        @if ($extraCanManage)
            <button type="button" data-smo-extra-open data-target="#smo-extra-create-modal" data-url="{{ route('projects.smo.additional.store',$project) }}" data-method="POST" data-module="Additional Posts"
                class="modal-open rounded-lg bg-success-300 px-4 py-2.5 text-sm font-semibold text-white">+ Additional Posts</button>
        @endif
    </div>
    @if ($activePeriod)
        <details class="rounded-lg border border-bgray-200 p-3 dark:border-darkblack-400">
            <summary class="cursor-pointer text-sm font-semibold">Monthly allocation breakdown — active timeline</summary>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead><tr class="text-bgray-500">
                        @foreach (['Month','Regular','Additional paid','Additional unpaid','Total active slots'] as $heading)<th class="p-2">{{ $heading }}</th>@endforeach
                    </tr></thead>
                    <tbody>
                    @for ($m=$activePeriod[0]->startOfMonth(); $m->lte($activePeriod[1]) && $m->lt($activePeriod[0]->startOfMonth()->addMonthsNoOverflow(120)); $m=$m->addMonthNoOverflow())
                        @php
                            $slots = ($allocationSummary ?? collect())->get($m->format('Y-m'),collect());
                            $regular = $slots->where('allocation_type','regular')->sum('allocation_count');
                            $extra = $slots->where('allocation_type','additional');
                        @endphp
                        <tr class="border-t border-bgray-200 dark:border-darkblack-400">
                            <td class="p-2">{{ $m->format('M Y') }}</td>
                            <td class="p-2">{{ $regular }}</td><td class="p-2">{{ $extra->where('billing_type','paid')->sum('allocation_count') }}</td>
                            <td class="p-2">{{ $extra->where('billing_type','unpaid')->sum('allocation_count') }}</td><td class="p-2 font-semibold">{{ $slots->sum('allocation_count') }}</td>
                        </tr>
                    @endfor
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-bgray-500">Counts are actual active allocations by original allocated date, including historically retained slots.</p>
        </details>
    @endif
    <div class="overflow-x-auto rounded-xl border border-bgray-200 dark:border-darkblack-400">
        <table class="w-full min-w-[850px] text-left text-sm">
            <thead class="bg-bgray-100 dark:bg-darkblack-500"><tr>
                @foreach (['Platform / Type','Posts / Month','Effective period','Days','Allocation / Billing','Allocations','Status','Actions'] as $heading)
                    <th class="p-3">{{ $heading }}</th>
                @endforeach
            </tr></thead>
            <tbody class="divide-y divide-bgray-200 dark:divide-darkblack-400">
                @forelse ($extraRows as $req)
                    @php
                        $singleDate = $req->scope === 'date';
                        $extraEditable = $extraCanManage && $req->is_active && (int)$req->project_timeline_id === (int)$activeTimeline?->id;
                        $editPayload = ['smo_platform_id'=>$req->smo_platform_id,'smo_content_type_id'=>$req->smo_content_type_id,
                            'monthly_target'=>$req->monthly_target,'scope'=>$req->scope,'month'=>$req->start_month->format('Y-m'),
                            'days'=>$req->schedule_days,'last_day'=>$req->last_day,'billing_type'=>$req->billing_type];
                    @endphp
                    <tr>
                        <td class="p-3 font-semibold">{{ $req->platform?->name }}<p class="text-xs font-normal text-bgray-500">{{ $req->contentType?->name }}</p></td>
                        <td class="p-3">{{ $singleDate ? '1 (once)' : '+'.$req->monthly_target }}</td>
                        <td class="p-3">@if ($singleDate){{ $req->start_month->copy()->day((int) ($req->schedule_days[0] ?? 1))->format('d M Y') }}@else{{ $req->start_month->format('M Y') }} – {{ $req->end_month->format('M Y') }}@endif<p class="text-xs text-bgray-500">{{ $req->timeline?->name ?? 'Historical timeline' }}</p></td>
                        <td class="p-3">{{ implode(', ', $req->schedule_days ?? []) }}{{ $req->last_day ? ' · Last day' : '' }}</td>
                        <td class="p-3"><span class="rounded-full px-2 py-1 text-xs {{ $req->billing_type==='paid' ? 'bg-green-100 text-green-700' : 'bg-bgray-100 text-bgray-700' }}">{{ ucfirst($req->allocation_type ?? 'additional') }}</span>
                            @if ($req->billing_type)<p class="mt-1 text-xs">{{ ucfirst($req->billing_type) }}</p>@endif</td>
                        <td class="p-3">{{ $req->posts_count }}</td>
                        <td class="p-3"><span class="rounded-full bg-bgray-100 px-2 py-1 text-xs dark:bg-darkblack-500">{{ $req->is_active ? 'Active' : 'Cancelled' }}</span></td>
                        <td class="p-3">
                            @if ($extraEditable)
                                <div class="flex gap-2">
                                    @unless ($singleDate)
                                    <button type="button" data-smo-extra-open data-target="#smo-extra-edit-modal" data-url="{{ route('projects.smo.additional.update',[$project,$req]) }}"
                                        data-method="PATCH" data-module="Additional Posts" data-extra="{{ json_encode($editPayload) }}" class="modal-open rounded border border-bgray-300 px-2 py-1 text-xs">Edit</button>
                                    @endunless
                                    <button type="button" data-smo-extra-open data-target="#smo-extra-cancel-modal" data-url="{{ route('projects.smo.additional.cancel',[$project,$req]) }}"
                                        data-method="PATCH" data-module="Cancel Requirement" class="modal-open rounded border border-red-200 px-2 py-1 text-xs text-red-600">Cancel</button>
                                </div>
                            @else
                                <span class="text-xs text-bgray-500">Read-only</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="p-8 text-center text-bgray-500">No additional or single-date requirements recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@if ($extraCanManage)
    @foreach ([false,true] as $editExtra)
        <x-form-modal :modalId="$editExtra ? 'smo-extra-edit-modal' : 'smo-extra-create-modal'" module="Additional Posts"
            :formId="$editExtra ? 'projectSmoExtraEditForm' : 'projectSmoExtraCreateForm'"
            :action="$editExtra ? '' : route('projects.smo.additional.store',$project)" :method="$editExtra ? 'PATCH' : 'POST'"
            :button="$editExtra ? 'Update Requirement' : 'Add Additional Posts'" maxWidth="max-w-3xl">
            @include('projects.partials.tabs.smo.additional-requirement-fields')
        </x-form-modal>
    @endforeach
    <x-form-modal modalId="smo-extra-cancel-modal" module="Cancel Additional Requirement" formId="projectSmoExtraCancelForm" action="" method="PATCH" button="Cancel Requirement" maxWidth="max-w-xl">
        <p class="text-sm text-bgray-600 dark:text-bgray-300" style="grid-column:1/-1">Cancel this requirement? Future unused allocations will be removed. Existing prepared posts and past allocations will be retained and become read-only.</p>
        <div style="grid-column:1/-1">
            <label class="mb-2 block text-sm font-semibold">Cancellation reason <x-red-star/></label>
            <textarea name="reason" required maxlength="2000" rows="3" class="w-full rounded-lg border border-bgray-300 p-2 dark:border-darkblack-400 dark:bg-darkblack-500"></textarea>
        </div>
        <p data-smo-extra-error role="alert" class="hidden whitespace-pre-line rounded bg-red-50 p-2 text-sm text-red-700" style="grid-column:1/-1"></p>
    </x-form-modal>
@endif
