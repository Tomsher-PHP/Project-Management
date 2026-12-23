@php
    $timelineNames = $timelines->keyBy('id');
    $presenter = \App\Services\ProjectSmoHistoryPresenter::class;
    $requirementsTab = $type === 'requirements';
@endphp

<div data-smo-history-content data-history-type="{{ $type }}" class="space-y-3">
    <style>
        /* Scoped to SMO history. Native details/summary works with AJAX loading. */
        [data-smo-history-content] .smo-history-list {
            min-width: 900px;
        }
        [data-smo-history-content] .smo-history-row {
            display: grid;
            grid-template-columns: 132px minmax(155px,1.15fr) minmax(155px,1.2fr) minmax(165px,1.25fr) minmax(100px,.8fr) 72px;
            align-items: center;
            gap: 12px;
            padding: 10px 14px;
        }
        [data-smo-history-content] .smo-history-row > * {
            min-width: 0;
        }
        [data-smo-history-content] summary.smo-history-row {
            list-style: none;
            cursor: pointer;
        }
        [data-smo-history-content] summary.smo-history-row::-webkit-details-marker {
            display: none;
        }
        [data-smo-history-content] summary.smo-history-row:focus-visible {
            outline: 2px solid #22c55e;
            outline-offset: -2px;
        }
        [data-smo-history-content] .smo-history-truncate {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        [data-smo-history-content] .smo-history-close-label {
            display: none;
        }
        [data-smo-history-content] .smo-history-entry[open] > summary .smo-history-view-label {
            display: none;
        }
        [data-smo-history-content] .smo-history-entry[open] > summary .smo-history-close-label {
            display: inline;
        }
        [data-smo-history-content] .smo-history-detail {
            max-width: 100%;
            padding: 12px 16px 16px;
            border-top: 1px solid rgba(128,128,128,.15);
        }
    </style>

    {{-- Preserve the existing AJAX tab and filter selectors. --}}
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-bgray-200 pb-3 dark:border-darkblack-400">
        <div class="flex flex-wrap gap-2">
            @foreach (['requirements' => 'Requirement History', 'status' => 'Status History'] as $key => $label)
                <button type="button" data-smo-history-type="{{ $key }}"
                    aria-pressed="{{ $type === $key ? 'true' : 'false' }}"
                    class="rounded-lg px-4 py-2 text-sm font-semibold {{ $type === $key ? 'bg-success-300 text-white' : 'text-bgray-600 dark:text-bgray-300' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>
        <span class="text-xs text-bgray-500 dark:text-bgray-300">
            {{ $records->total() }} {{ $records->total() === 1 ? 'record' : 'records' }}
        </span>
    </div>

    <form data-smo-history-filters class="flex flex-wrap items-end gap-3">
        <div style="min-width:180px; max-width:280px; flex:1;">
            <label for="smo-history-timeline" class="mb-1.5 block text-xs font-medium text-bgray-700 dark:text-bgray-300">Timeline</label>
            <select id="smo-history-timeline" name="timeline_id" class="tom-select w-full">
                <option value="">All timelines</option>
                @foreach ($timelines as $timeline)
                    <option value="{{ $timeline->id }}" @selected((string) ($filters['timeline_id'] ?? '') === (string) $timeline->id)>
                        {{ $timeline->name ?? 'Timeline #'.$timeline->id }}
                    </option>
                @endforeach
            </select>
        </div>

        @if ($requirementsTab)
            <div style="min-width:180px; max-width:280px; flex:1;">
                <label for="smo-history-subject" class="mb-1.5 block text-xs font-medium text-bgray-700 dark:text-bgray-300">Requirement Type</label>
                <select id="smo-history-subject" name="subject_type" class="tom-select-no-search w-full">
                    <option value="">All requirement types</option>
                    @foreach (['configuration', 'additional_requirement', 'timeline'] as $subject)
                        <option value="{{ $subject }}" @selected(($filters['subject_type'] ?? '') === $subject)>
                            {{ $presenter::subjectLabel($subject) }}
                        </option>
                    @endforeach
                </select>
            </div>
        @else
            <div style="min-width:150px; max-width:220px; flex:1;">
                <label for="smo-history-post" class="mb-1.5 block text-xs font-medium text-bgray-700 dark:text-bgray-300">Post ID</label>
                <input id="smo-history-post" type="number" name="post_reference" min="1"
                    value="{{ $filters['post_reference'] ?? '' }}" placeholder="Enter post ID"
                    class="w-full rounded-lg border border-bgray-300 p-2.5 text-sm dark:bg-darkblack-500 dark:border-darkblack-400 dark:text-white">
            </div>
        @endif
        <button type="submit" class="rounded-lg bg-success-300 px-4 py-2.5 text-sm font-semibold text-white">Filter</button>
    </form>

    @if ($records->count())
        <div class="overflow-x-auto rounded-lg border border-bgray-200 bg-white dark:border-darkblack-400 dark:bg-darkblack-600">
            <div class="smo-history-list">
                <div class="smo-history-row bg-bgray-100 text-xs font-semibold text-bgray-600 dark:bg-darkblack-500 dark:text-bgray-300">
                    <span>Date</span>
                    <span>Activity</span>
                    <span>{{ $requirementsTab ? 'Requirement' : 'Post' }}</span>
                    <span>{{ $requirementsTab ? 'Change' : 'Status Change' }}</span>
                    <span>Updated By</span>
                    <span></span>
                </div>

                @foreach ($records as $entry)
                    @php
                        $timelineName = $timelineNames->get($entry->project_timeline_id)?->name
                            ?? ($entry->project_timeline_id ? 'Timeline #'.$entry->project_timeline_id : 'Unassigned / baseline');
                        $actor = $entry->actor_name ?? 'System / imported';
                        $eventLabel = $presenter::eventLabel($entry->action);
                        $eventColor = $presenter::eventColor($entry->action);
                        $recordedAt = $entry->created_at?->timezone('Asia/Dubai');
                        $before = null;
                        $after = null;
                        $changed = [];
                        $unchanged = [];
                        $allocationResult = [];
                        $summaryTitle = '';
                        $summaryValue = '';
                        $moreChanges = 0;

                        if ($requirementsTab) {
                            $before = $entry->before_values;
                            $after = $entry->after_values;
                            $rows = $presenter::comparison($before, $after);
                            $changed = array_values(array_filter($rows, fn ($row) => $row['changed']));
                            $unchanged = array_values(array_filter($rows, fn ($row) => !$row['changed']));
                            $allocationResult = is_array($after['allocation_result'] ?? null)
                                ? $after['allocation_result'] : [];
                            $snapshot = $after ?: ($before ?: []);
                            $fields = $presenter::fields($snapshot);
                            $subjectTitle = $presenter::subjectTitle($before, $after);
                            $subjectSubtitle = ($snapshot['scope'] ?? null) === 'date'
                                ? 'Single-date requirement'
                                : $presenter::subjectLabel($entry->subject_type);
                            if ($entry->subject_id) {
                                $subjectSubtitle .= ' #'.$entry->subject_id;
                            }
                            $subjectTitle = $subjectTitle ?: $subjectSubtitle;

                            if (!$before || !$after) {
                                $summaryTitle = !$before ? 'Recorded' : 'Removed';
                                $summaryValue = $fields['Allocated date']
                                    ?? $fields['Monthly target']
                                    ?? $fields['Posts']
                                    ?? '';
                                if (!$summaryValue && isset($fields['Start date'], $fields['End date'])) {
                                    $summaryValue = $fields['Start date'].' – '.$fields['End date'];
                                }
                                if (!$summaryValue) {
                                    $summaryValue = count($changed).' recorded fields';
                                }
                            } elseif (count($changed)) {
                                // Prefer the first meaningful field over the recorded reason.
                                $firstChange = collect($changed)->first(fn ($row) => $row['field'] !== 'Recorded requirement reason')
                                    ?? $changed[0];
                                $summaryTitle = $firstChange['field'];
                                $summaryValue = ($firstChange['before'] ?? '—').' → '.($firstChange['after'] ?? '—');
                                $moreChanges = max(0, count($changed) - 1);
                            } elseif ($allocationResult) {
                                $summaryValue = '+'.(int) ($allocationResult['created'] ?? 0)
                                    .' / −'.(int) ($allocationResult['removed'] ?? 0).' allocations';
                            } else {
                                $summaryValue = 'No displayed field changes';
                            }
                        } else {
                            $subjectTitle = '#'.$entry->post_reference.' · '.($entry->post_title ?: 'Allocation');
                            $subjectSubtitle = implode(' · ', array_filter([$entry->platform_name, $entry->content_type_name]));
                            $summaryValue = ($entry->from_name ?? '—').' → '.($entry->to_name ?? '—');
                        }
                    @endphp

                    <details class="smo-history-entry border-t border-bgray-200 dark:border-darkblack-400">
                        <summary class="smo-history-row hover:bg-bgray-50 dark:hover:bg-darkblack-500">
                            <div class="text-sm font-medium text-bgray-900 dark:text-white">
                                {{ $recordedAt?->format('d M Y') ?? '—' }}
                                <div class="text-xs font-normal text-bgray-500 dark:text-bgray-300">{{ $recordedAt?->format('h:i A') }}</div>
                            </div>

                            <div class="flex items-center gap-2 text-sm font-medium text-bgray-900 dark:text-white">
                                <span aria-hidden="true" style="width:6px;height:6px;flex-shrink:0;border-radius:50%;background-color:{{ $eventColor }};"></span>
                                <span class="smo-history-truncate" title="{{ $eventLabel }}">{{ $eventLabel }}</span>
                            </div>

                            <div>
                                <p class="smo-history-truncate text-sm font-medium text-bgray-900 dark:text-white" title="{{ $subjectTitle }}">{{ $subjectTitle }}</p>
                                @if ($subjectSubtitle && $subjectSubtitle !== $subjectTitle)
                                    <p class="smo-history-truncate text-xs text-bgray-500 dark:text-bgray-300" title="{{ $subjectSubtitle }}">{{ $subjectSubtitle }}</p>
                                @endif
                            </div>

                            <div>
                                @if ($summaryTitle)
                                    <p class="smo-history-truncate text-xs text-bgray-500 dark:text-bgray-300" title="{{ $summaryTitle }}">{{ $summaryTitle }}</p>
                                @endif
                                <p class="smo-history-truncate text-sm text-bgray-700 dark:text-white" title="{{ $summaryValue }}">{{ $summaryValue }}</p>
                                @if ($moreChanges)
                                    <p class="text-xs text-bgray-500 dark:text-bgray-300">+{{ $moreChanges }} more</p>
                                @endif
                            </div>

                            <div class="smo-history-truncate text-sm text-bgray-700 dark:text-bgray-300" title="{{ $actor }}">{{ $actor }}</div>
                            <span class="text-right text-xs font-semibold text-success-400">
                                <span class="smo-history-view-label">Details ▾</span>
                                <span class="smo-history-close-label">Close ▴</span>
                            </span>
                        </summary>

                        {{-- Nothing below is visible until the user expands this row. --}}
                        <div class="smo-history-detail bg-bgray-50 text-sm dark:bg-darkblack-500">
                            <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-bgray-500 dark:text-bgray-300">
                                <span>Timeline: <strong class="font-medium text-bgray-700 dark:text-white">{{ $timelineName }}</strong></span>
                                @if (!$requirementsTab && $entry->allocated_date)
                                    <span>Allocated: <strong class="font-medium text-bgray-700 dark:text-white">{{ $entry->allocated_date->format('d M Y') }}</strong></span>
                                @endif
                            </div>

                            @if ($requirementsTab)
                                @if (filled($entry->reason))
                                    <p class="mt-2 whitespace-pre-wrap break-words text-sm text-bgray-700 dark:text-white"><strong class="font-medium">Reason:</strong> {{ $entry->reason }}</p>
                                @endif

                                @if (count($changed))
                                    <div class="mt-3">
                                        @if (!$before || !$after)
                                            {{-- Created/imported/removed records have only one meaningful snapshot. --}}
                                            <div class="overflow-x-auto rounded-lg border border-bgray-200 dark:border-darkblack-400">
                                                <table class="w-full text-left text-sm">
                                                    <thead class="bg-bgray-100 text-xs text-bgray-600 dark:bg-darkblack-600 dark:text-bgray-300">
                                                        <tr>
                                                            <th scope="col" class="px-3 py-2 font-semibold" style="width:35%;">Field</th>
                                                            <th scope="col" class="px-3 py-2 font-semibold">{{ $after ? 'Recorded value' : 'Previous value' }}</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-bgray-200 dark:divide-darkblack-400">
                                                        @foreach ($changed as $row)
                                                            <tr>
                                                                <th scope="row" class="px-3 py-2 align-top text-xs font-medium text-bgray-600 dark:text-bgray-300">{{ $row['field'] }}</th>
                                                                <td class="px-3 py-2 align-top whitespace-pre-wrap break-words text-bgray-700 dark:text-white">{{ ($after ? $row['after'] : $row['before']) ?? '—' }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        @else
                                            @include('projects.partials.tabs.smo.history-comparison', ['rows' => $changed])
                                        @endif
                                    </div>
                                @else
                                    <p class="mt-3 text-xs text-bgray-500 dark:text-bgray-300">No displayed requirement fields changed.</p>
                                @endif

                                @if ($allocationResult)
                                    <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-bgray-600 dark:text-bgray-300">
                                        @foreach (['created' => 'Added', 'removed' => 'Removed', 'desired' => 'Expected'] as $stat => $label)
                                            @if (array_key_exists($stat, $allocationResult))
                                                <span>{{ $label }}: <strong>{{ (int) $allocationResult[$stat] }}</strong></span>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif

                                @if (count($unchanged))
                                    <details class="mt-3">
                                        <summary class="cursor-pointer text-xs font-medium text-bgray-500 dark:text-bgray-300">Unchanged fields ({{ count($unchanged) }})</summary>
                                        <div class="mt-2">
                                            @include('projects.partials.tabs.smo.history-comparison', ['rows' => $unchanged])
                                        </div>
                                    </details>
                                @endif

                                <details class="mt-3">
                                    <summary class="cursor-pointer text-xs font-medium text-bgray-500 dark:text-bgray-300">Original recorded data</summary>
                                    <div class="mt-2 grid gap-2 md:grid-cols-2">
                                        @foreach (['Before' => $before, 'After' => $after] as $label => $original)
                                            <div class="min-w-0 rounded-lg bg-bgray-100 p-3 dark:bg-darkblack-600">
                                                <p class="mb-1 text-xs font-semibold">{{ $label }}</p>
                                                <pre class="max-h-60 overflow-auto whitespace-pre-wrap break-all text-xs">{{ $original === null ? '—' : json_encode($original, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) }}</pre>
                                            </div>
                                        @endforeach
                                    </div>
                                </details>
                            @else
                                <p class="mt-2 break-words text-sm font-medium text-bgray-700 dark:text-white">{{ $entry->from_name ?? '—' }} → {{ $entry->to_name ?? '—' }}</p>
                                <p class="mt-2 whitespace-pre-wrap break-words text-sm text-bgray-700 dark:text-white"><strong class="font-medium">Remarks:</strong> {{ filled($entry->remarks) ? $entry->remarks : '—' }}</p>
                            @endif
                        </div>
                    </details>
                @endforeach
            </div>
        </div>
    @else
        <p class="rounded-lg border border-bgray-200 p-8 text-center text-sm text-bgray-500 dark:border-darkblack-400">No history records match the selected filters.</p>
    @endif

    @if ($records->total())
        <div class="flex flex-wrap items-center justify-between gap-3 text-xs text-bgray-600 dark:text-bgray-300">
            <span>Showing {{ $records->firstItem() }}–{{ $records->lastItem() }} of {{ $records->total() }}</span>
            @if ($records->hasPages())
                <div class="flex items-center gap-2">
                    <button type="button" data-smo-history-page="{{ $records->currentPage()-1 }}" @disabled($records->onFirstPage()) class="rounded-lg border border-bgray-200 px-3 py-2 disabled:opacity-40 dark:border-darkblack-400">Previous</button>
                    <span>Page {{ $records->currentPage() }} of {{ $records->lastPage() }}</span>
                    <button type="button" data-smo-history-page="{{ $records->currentPage()+1 }}" @disabled(!$records->hasMorePages()) class="rounded-lg border border-bgray-200 px-3 py-2 disabled:opacity-40 dark:border-darkblack-400">Next</button>
                </div>
            @endif
        </div>
    @endif
</div>
