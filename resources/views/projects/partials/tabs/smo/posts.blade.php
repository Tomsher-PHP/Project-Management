@php
    // Unique IDs keep the shared editor in the calendar separate from this list.
    $modalId = 'smo-calendar-post-modal-list-' . $project->id;
    $formId = 'projectSmoPostForm-list-' . $project->id;
    $inputClass = 'w-full rounded-lg border border-bgray-300 bg-white p-2.5 text-sm text-bgray-900 focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white';
    $labelClass = 'mb-1.5 block text-sm font-medium text-bgray-700 dark:text-bgray-300';
@endphp

<div data-smo-posts-list data-page="{{ $posts->currentPage() }}" class="space-y-4">
    <style>
        [data-smo-post-menu] .smo-menu-delete form button { width:100%; border:0; display:flex; align-items:center; gap:8px; padding:8px 12px; text-align:left; color:#dc2626; }
        [data-smo-post-menu] .smo-menu-delete form button::after { content:"Delete"; }
    </style>
    {{-- <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h3 class="text-lg font-semibold text-bgray-900 dark:text-white">Posts</h3>
            <p class="mt-1 text-sm text-bgray-500 dark:text-bgray-300">Manage saved content. Create new posts from the Content Calendar.</p>
        </div>
        <button type="button" data-smo-go-calendar class="rounded-lg border border-bgray-300 px-4 py-2 text-sm font-semibold text-bgray-700 dark:border-darkblack-400 dark:text-white">
            Content Calendar
        </button>
    </div> --}}

    @unless ($enabled)
        <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">SMO is disabled. Saved posts are available in read-only mode.</p>
    @endunless

    <form data-posts-filters class="rounded-xl border border-bgray-200 p-4 dark:border-darkblack-400">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-4">
            <div class="min-w-0">
                <label for="smo-post-search-{{ $project->id }}" class="{{ $labelClass }}">Search</label>
                <input id="smo-post-search-{{ $project->id }}" name="search" type="search" maxlength="150" value="{{ $filters['search'] ?? '' }}" placeholder="Title or description" class="{{ $inputClass }}">
            </div>
            <div class="min-w-0">
                <label class="{{ $labelClass }}" for="smo-post-platform-{{ $project->id }}">Platform</label>
                <select id="smo-post-platform-{{ $project->id }}" name="platform_id" class="tom-select w-full">
                    <option value="">All platforms</option>
                    @foreach ($platforms as $platform)
                        <option value="{{ $platform->id }}" @selected((string) ($filters['platform_id'] ?? '') === (string) $platform->id)>{{ $platform->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label class="{{ $labelClass }}" for="smo-post-type-{{ $project->id }}">Content Type</label>
                <select id="smo-post-type-{{ $project->id }}" name="content_type_id" class="tom-select w-full">
                    <option value="">All content types</option>
                    @foreach ($contentTypes as $type)
                        <option value="{{ $type->id }}" @selected((string) ($filters['content_type_id'] ?? '') === (string) $type->id)>{{ $type->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label class="{{ $labelClass }}" for="smo-post-status-{{ $project->id }}">Active Status</label>
                <select id="smo-post-status-{{ $project->id }}" name="status" class="tom-select-no-search w-full">
                    <option value="">Active and inactive</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="min-w-0">
                <label class="{{ $labelClass }}" for="smo-post-timeline-{{ $project->id }}">Timeline</label>
                <select id="smo-post-timeline-{{ $project->id }}" name="timeline_id" class="tom-select w-full">
                    <option value="">All timelines</option>
                    @foreach ($timelines as $timeline)
                        <option value="{{ $timeline->id }}" @selected((string) ($filters['timeline_id'] ?? '') === (string) $timeline->id)>{{ $timeline->name ?? 'Timeline #'.$timeline->id }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label class="{{ $labelClass }}" for="smo-post-date-from-{{ $project->id }}">Scheduled From</label>
                <input id="smo-post-date-from-{{ $project->id }}" name="from_date" type="text" autocomplete="off" placeholder="Select date" value="{{ $filters['from_date'] ?? '' }}" class="datepicker {{ $inputClass }}">
            </div>
            <div class="min-w-0">
                <label class="{{ $labelClass }}" for="smo-post-date-to-{{ $project->id }}">Scheduled To</label>
                <input id="smo-post-date-to-{{ $project->id }}" name="to_date" type="text" autocomplete="off" placeholder="Select date" value="{{ $filters['to_date'] ?? '' }}" class="datepicker {{ $inputClass }}">
            </div>
            <div class="min-w-0">
                <label class="{{ $labelClass }}" for="smo-post-workflow-status-{{ $project->id }}">Workflow Status</label>
                <select id="smo-post-workflow-status-{{ $project->id }}" name="workflow_status" class="tom-select-no-search w-full"><option value="">All workflow statuses</option>
                    @foreach ($statuses as $status)<option value="{{ $status->code }}" @selected(($filters['workflow_status'] ?? '')===$status->code)>{{ $status->name }}</option>@endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label class="{{ $labelClass }}" for="smo-post-allocation-{{ $project->id }}">Allocation</label>
                <select id="smo-post-allocation-{{ $project->id }}" name="allocation_type" class="tom-select-no-search w-full"><option value="">All allocations</option>
                    @foreach (['regular','additional'] as $value)<option value="{{ $value }}" @selected(($filters['allocation_type'] ?? '')===$value)>{{ ucfirst($value) }}</option>@endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label class="{{ $labelClass }}" for="smo-post-billing-{{ $project->id }}">Additional Billing</label>
                <select id="smo-post-billing-{{ $project->id }}" name="billing_type" class="tom-select-no-search w-full"><option value="">All billing types</option>
                    @foreach (['paid','unpaid'] as $value)<option value="{{ $value }}" @selected(($filters['billing_type'] ?? '')===$value)>{{ ucfirst($value) }}</option>@endforeach
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="rounded-lg bg-success-300 px-4 py-2.5 text-sm font-semibold text-white">Filter</button>
                <button type="button" data-posts-clear class="rounded-lg border border-bgray-300 px-4 py-2.5 text-sm font-semibold text-bgray-700 dark:border-darkblack-400 dark:text-white">Clear</button>
            </div>
        </div>
    </form>

    <div class="flex items-center justify-between gap-2">
        <p class="text-sm font-medium text-bgray-700 dark:text-bgray-300">{{ $posts->total() }} saved {{ $posts->total() === 1 ? 'post' : 'posts' }}</p>
        <p class="text-xs text-bgray-500">Historical timelines are read-only.</p>
    </div>

    <div class="overflow-x-auto rounded-xl border border-bgray-200 dark:border-darkblack-400">
        <table class="w-full min-w-[950px] text-left text-sm">
            <thead class="bg-bgray-100 text-bgray-600 dark:bg-darkblack-500 dark:text-bgray-300">
                <tr>
                    @foreach (['Post', 'Platform', 'Content Type', 'Scheduled Date', 'Timeline', 'Attachments', 'Created By', 'Workflow / Active Status', 'Actions'] as $heading)
                        <th scope="col" class="whitespace-nowrap p-3 font-semibold">{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-bgray-200 dark:divide-darkblack-400">
                @forelse ($posts as $post)
                    @php
                        $configuration = $post->source();
                        $platform = $configuration->platform;
                        $allocatedType = $post->allocatedContentType ?? $configuration->contentType;
                        $actualType = $post->actualContentType ?? $allocatedType;
                        $timelineId = $period && $activeTimeline ? (int) $activeTimeline->id : null;
                        $editable = $workflow->mayEdit($post,$canWrite,$timelineId);
                        $deletable = $workflow->mayDelete($post,$canWrite,$timelineId);
                        $availableStatuses = $workflow->statusesFor($post,$statuses,$canWrite,$canApprove,$canManage,$timelineId);
                        $menuId = 'smo-post-actions-'.$project->id.'-'.$post->id;
                        $payload = [
                            'id' => $post->id,
                            'workflow_version' => (int)$post->workflow_version,
                            'workflow_code' => $post->statusCode(),
                            'workflow_status' => $post->status?->name ?? $post->statusCode(),
                            'allocation_label' => $post->allocation_type === 'additional' ? 'Additional · '.ucfirst($post->billing_type ?? '') : 'Regular',
                            'platform' => $platform?->name ?? 'Platform',
                            'content_type' => $actualType?->name ?? 'Content',
                            'allocated_content_type' => $allocatedType?->name ?? 'Content',
                            'actual_content_type_id' => $post->actual_content_type_id ?? $post->allocated_content_type_id ?? $configuration->smo_content_type_id,
                            'timeline' => $post->timeline?->name ?? 'Legacy allocation (no timeline assigned)',
                            'period_start' => $editable ? $period[0]->toDateString() : '',
                            'period_end' => $editable ? $period[1]->toDateString() : '',
                            'allocated_date' => $post->allocated_date->toDateString(),
                            'scheduled_date' => $post->scheduled_date->toDateString(),
                            'title' => $post->title ?? '',
                            'description' => $post->description ?? '',
                            'is_active' => $post->is_active,
                            'is_prepared' => true,
                            'editable' => (bool) $editable,
                            'url' => route('projects.smo.calendar.posts.update', [$project, $post]),
                            'attachments' => $post->attachments->map(fn ($attachment) => [
                                'id' => $attachment->id,
                                'name' => $attachment->original_name,
                                'url' => route('projects.smo.calendar.posts.attachments.download', [$project, $post, $attachment]),
                            ])->values(),
                        ];
                    @endphp
                    <tr class="align-top text-bgray-700 dark:text-bgray-300">
                        <td class="min-w-[180px] max-w-[300px] p-3">
                            <p class="break-words font-semibold text-bgray-900 dark:text-white">{{ $post->title ?: 'Untitled post' }}</p>
                            <p class="mt-1 text-xs text-bgray-500">#{{ $post->id }} · {{ $post->allocation_type === 'additional' ? 'Additional · '.ucfirst($post->billing_type ?? '') : 'Regular' }}</p>
                            @if ($post->description)
                                <p class="mt-1 break-words text-xs text-bgray-500">{{ \Illuminate\Support\Str::limit($post->description, 100) }}</p>
                            @endif
                        </td>
                        <td class="whitespace-nowrap p-3">{{ $platform?->name ?? '—' }}</td>
                        <td class="whitespace-nowrap p-3">
                            {{ $actualType?->name ?? '—' }}
                            @if ($actualType?->id !== $allocatedType?->id)
                                <p class="mt-1 text-xs text-bgray-500">Allocated: {{ $allocatedType?->name ?? '—' }}</p>
                            @endif
                        </td>
                        <td class="whitespace-nowrap p-3">
                            {{ $post->scheduled_date->format('d M Y') }}
                            @if (!$post->scheduled_date->equalTo($post->allocated_date))
                                <p class="mt-1 text-xs text-bgray-500">Allocated: {{ $post->allocated_date->format('d M Y') }}</p>
                            @endif
                        </td>
                        <td class="min-w-[110px] p-3">{{ $post->timeline?->name ?? 'Unassigned' }}</td>
                        <td class="min-w-[120px] p-3">
                            @if ($post->attachments->isNotEmpty())
                                <div class="flex flex-wrap gap-x-2 gap-y-1">
                                    @foreach ($post->attachments->take(2) as $attachment)
                                        <a class="max-w-[130px] truncate text-xs text-success-400 underline"
                                            title="{{ $attachment->original_name }}"
                                            href="{{ route('projects.smo.calendar.posts.attachments.download', [$project, $post, $attachment]) }}">{{ $attachment->original_name }}</a>
                                    @endforeach
                                    @if ($post->attachments->count() > 2)
                                        <span class="text-xs text-bgray-500">+{{ $post->attachments->count() - 2 }} more in post details</span>
                                    @endif
                                </div>
                            @else
                                <span class="text-bgray-400">—</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap p-3">
                            {{ $post->creator?->name ?? '—' }}
                            <p class="mt-1 text-xs text-bgray-500">{{ $post->prepared_at?->format('d M Y') }}</p>
                        </td>
                        <td class="p-3">
                            <div class="mb-1 flex items-center gap-1.5 whitespace-nowrap text-xs font-semibold">
                                <span class="inline-block h-2 w-2 rounded-full" style="background:{{ preg_match('/^#[0-9a-fA-F]{6}$/',$post->status?->color ?? '') ? $post->status->color : '#64748B' }}"></span>
                                {{ $post->status?->name ?? $post->statusCode() }}
                            </div>
                            <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $post->is_active ? 'bg-green-100 text-green-700' : 'bg-bgray-100 text-bgray-600' }}">
                                {{ $post->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="p-3 text-right">
                            <button type="button" id="{{ $menuId }}-trigger" popovertarget="{{ $menuId }}"
                                class="inline-flex h-8 w-9 items-center justify-center rounded-lg border border-bgray-200 text-lg dark:border-darkblack-400"
                                aria-label="Post actions">&#8942;</button>
                            <div id="{{ $menuId }}" popover="auto" data-smo-post-menu data-trigger-id="{{ $menuId }}-trigger"
                                class="rounded-lg border border-bgray-200 bg-white p-1.5 text-left shadow-lg dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-white"
                                style="position:fixed;inset:auto;margin:0;width:240px;overflow-y:auto;">
                                <button type="button" data-smo-calendar-post data-target="#{{ $modalId }}" data-module="SMO Post"
                                    data-url="{{ $payload['url'] }}" data-method="PATCH"
                                    data-post="{{ json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) }}"
                                    class="modal-open flex w-full items-center gap-2 px-4 py-2 text-left text-sm font-medium text-bgray-700 transition hover:bg-bgray-100 dark:text-bgray-300 dark:hover:bg-darkblack-400">
                                    {{ $editable ? 'Edit' : 'View' }}
                                </button>
                                @if ($availableStatuses->isNotEmpty())
                                    <button type="button" data-smo-change-status
                                        data-status-url="{{ route('projects.smo.posts.workflow',[$project,$post]) }}"
                                        data-status-version="{{ (int)$post->workflow_version }}"
                                        data-status-title="{{ $post->title }}"
                                        data-status-current="{{ $post->status?->name ?? $post->statusCode() }}"
                                        data-status-options="{{ $availableStatuses->map(fn ($status) => ['id'=>$status->id,'name'=>$status->name,'code'=>$status->code])->toJson() }}"
                                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm font-medium text-bgray-700 transition hover:bg-bgray-100 dark:text-bgray-300 dark:hover:bg-darkblack-400">
                                        Change Status
                                    </button>
                                @endif
                                @if ($deletable)
                                    <div class="smo-menu-delete border-t border-bgray-200 dark:border-darkblack-400">
                                        <x-delete-form :action="route('projects.smo.posts.destroy',[$project,$post])" form-class="smo-post-delete-form" />
                                    </div>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-4 py-12 text-center text-bgray-500">
                            No saved posts match your filters. Create a post from a calendar allocation.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($posts->total() > 0)
        <div class="flex flex-wrap items-center justify-between gap-3 text-sm text-bgray-600 dark:text-bgray-300">
            <span>Showing {{ $posts->firstItem() }}–{{ $posts->lastItem() }} of {{ $posts->total() }}</span>
            @if ($posts->hasPages())
                <div class="flex items-center gap-2">
                    <button type="button" data-posts-page="{{ $posts->currentPage() - 1 }}" @disabled($posts->onFirstPage()) class="rounded-lg border border-bgray-300 px-3 py-2 disabled:opacity-40 dark:border-darkblack-400">Previous</button>
                    <span>Page {{ $posts->currentPage() }} of {{ $posts->lastPage() }}</span>
                    <button type="button" data-posts-page="{{ $posts->currentPage() + 1 }}" @disabled(!$posts->hasMorePages()) class="rounded-lg border border-bgray-300 px-3 py-2 disabled:opacity-40 dark:border-darkblack-400">Next</button>
                </div>
            @endif
        </div>
    @endif

    @include('projects.partials.tabs.smo.change-status-modal')
    @include('projects.partials.tabs.smo.post-modal', ['modalId' => $modalId, 'formId' => $formId])
</div>
