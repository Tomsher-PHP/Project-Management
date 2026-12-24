@php
    $palette = [
        'instagram' => [
            'color' => '#E1308C',
            'background' => '#FCE7F3',
            'text' => '#BE185D',
            'dark_background' => '#4A1733',
            'dark_text' => '#F9A8D4',
        ],
        'linkedin' => [
            'color' => '#0A66C2',
            'background' => '#E7F0FC',
            'text' => '#0A66C2',
            'dark_background' => '#17365D',
            'dark_text' => '#93C5FD',
        ],
        'facebook' => [
            'color' => '#8B5CF6',
            'background' => '#F0EAFE',
            'text' => '#7C3AED',
            'dark_background' => '#35235D',
            'dark_text' => '#C4B5FD',
        ],
        'default' => [
            'color' => '#14B8A6',
            'background' => '#E6F7F5',
            'text' => '#0F766E',
            'dark_background' => '#134E4A',
            'dark_text' => '#99F6E4',
        ],
        'inactive' => [
            'color' => '#9CA3AF',
            'background' => '#F3F4F6',
            'text' => '#6B7280',
            'dark_background' => '#374151',
            'dark_text' => '#D1D5DB',
        ],
    ];

    $paletteFor = static function ($platform) use ($palette) {
        $name = strtolower(trim($platform?->name ?? ''));

        return match (true) {
            str_contains($name, 'instagram') => $palette['instagram'],
            str_contains($name, 'linkedin') => $palette['linkedin'],
            str_contains($name, 'facebook') => $palette['facebook'],
            default => $palette['default'],
        };
    };

    $planned = $monthlyPosts->filter(fn ($post) => !$post->prepared_at && $post->is_active && $post->statusCode()!=='cancelled')->count();
    $prepared = $monthlyPosts->filter(fn ($post) => $post->prepared_at && $post->is_active && $post->statusCode()!=='cancelled')->count();
    $inactive = $monthlyPosts->filter(fn ($post) => !$post->is_active || $post->statusCode()==='cancelled')->count();
    $modalId = 'smo-calendar-post-modal-' . $project->id;
    $formId = 'projectSmoPostForm-' . $project->id;
@endphp

<div data-smo-calendar data-month="{{ $month->format('Y-m') }}" class="space-y-4">
    <style>
        /* Scoped calendar colors: independent of generated Tailwind utilities. */
        [data-smo-calendar] .smo-calendar-legend-dot {
            display: inline-block;
            width: 10px;
            height: 10px;
            flex-shrink: 0;
            border-radius: 50%;
            background-color: var(--smo-color);
        }

        [data-smo-calendar] .smo-calendar-entries {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        [data-smo-calendar] .smo-calendar-post {
            display: block;
            width: 100%;
            min-width: 0;
            padding: 7px 9px;
            border: 0;
            border-left: 3px solid var(--smo-color);
            border-radius: 6px;
            background-color: var(--smo-bg);
            color: var(--smo-text);
            text-align: left;
            cursor: pointer;
            transition: opacity 0.15s ease;
        }

        [data-smo-calendar] .smo-calendar-post:hover {
            opacity: 0.85;
        }

        [data-smo-calendar] .smo-calendar-post:focus-visible {
            outline: 2px solid var(--smo-color);
            outline-offset: 2px;
        }

        [data-smo-calendar] .smo-calendar-post span {
            color: inherit;
        }

        [data-smo-calendar] .smo-calendar-post .smo-calendar-post-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
        }

        [data-smo-calendar] .smo-calendar-post .smo-calendar-post-platform {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 12px;
            font-weight: 600;
        }

        [data-smo-calendar] .smo-calendar-post .smo-calendar-post-status {
            flex-shrink: 0;
            font-size: 10px;
        }

        [data-smo-calendar] .smo-calendar-post .smo-calendar-post-title {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            margin-top: 3px;
            font-size: 11px;
        }

        .dark [data-smo-calendar] .smo-calendar-post {
            background-color: var(--smo-dark-bg);
            color: var(--smo-dark-text);
        }
    </style>

    <div class="flex flex-wrap items-start justify-between gap-3">


    </div>

    @if (!$period)
        <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">Activate exactly one project timeline with valid dates to generate posting allocations. Historical entries remain available.</p>
    @elseif (!$enabled)
        <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">SMO Management is disabled. The calendar is read-only.</p>
    @elseif ($configurations->isEmpty())
        <p class="rounded-lg bg-bgray-100 p-3 text-sm dark:bg-darkblack-500">{{ $canSync ? 'Click a calendar date to configure individual content, or add recurring requirements in Content Configuration.' : 'No content has been configured.' }}</p>
    @endif


    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ([['Allocations this month', $monthlyPosts->count()], ['Awaiting content', $planned], ['Content created', $prepared], ['Inactive / cancelled', $inactive]] as [$label, $count])
            <div class="rounded-lg border border-bgray-200 bg-white p-3 dark:border-darkblack-400 dark:bg-darkblack-600">
                <p class="text-xs text-bgray-500 dark:text-bgray-300">{{ $label }}</p>
                <p class="mt-1 text-xl font-bold text-bgray-900 dark:text-white">{{ $count }}</p>
            </div>
        @endforeach
    </div>

    <style>
        .smo-compact-toolbar .smo-toolbar-control {
            height: 40px;
            min-height: 40px;
            box-sizing: border-box;
        }

        .smo-compact-toolbar .ts-wrapper .ts-control {
            height: 40px;
            min-height: 40px;
            display: flex;
            align-items: center;
            box-sizing: border-box;
            padding-top: 0;
            padding-bottom: 0;
        }
    </style>

    {{-- Compact Calendar Toolbar --}}
    <div class="smo-compact-toolbar flex flex-wrap items-center gap-3">

        {{-- Filters --}}
        <form data-calendar-filters
            class="flex flex-wrap items-center gap-2">

            <div style="width: 160px;">
                <select name="platform_id"
                    aria-label="Platform"
                    class="tom-select-no-search w-full">

                    <option value="">All platforms</option>

                    @foreach ($platforms as $platform)
                        <option value="{{ $platform->id }}"
                            @selected((string) ($filters['platform_id'] ?? '') === (string) $platform->id)>
                            {{ $platform->name }}
                        </option>
                    @endforeach

                </select>
            </div>

            <div style="width: 160px;">
                <select name="content_type_id"
                    aria-label="Content type"
                    class="tom-select-no-search w-full">

                    <option value="">All content types</option>

                    @foreach ($contentTypes as $contentType)
                        <option value="{{ $contentType->id }}"
                            @selected((string) ($filters['content_type_id'] ?? '') === (string) $contentType->id)>
                            {{ $contentType->name }}
                        </option>
                    @endforeach

                </select>
            </div>

            <button type="submit"
                class="smo-toolbar-control inline-flex items-center justify-center rounded-lg bg-success-300 px-4 text-sm font-semibold text-white">
                Filter
            </button>

        </form>


        {{-- Platform Legend --}}
        <div class="flex flex-wrap items-center gap-3 px-2"
            style="min-height: 40px;">

            @foreach ($platforms as $platform)
                <span class="inline-flex items-center gap-1.5 whitespace-nowrap text-xs font-medium text-bgray-600 dark:text-bgray-300">

                    <span class="smo-calendar-legend-dot"
                        style="--smo-color: {{ $paletteFor($platform)['color'] }};">
                    </span>

                    {{ $platform->name }}

                </span>
            @endforeach

        </div>


        {{-- Right Side Actions --}}
        <div class="ml-auto flex flex-wrap items-center gap-2">

            {{-- Month Navigation --}}
            <div class="smo-toolbar-control inline-flex shrink-0 items-stretch rounded-lg border border-bgray-200 bg-white dark:border-darkblack-400 dark:bg-darkblack-600">

                {{-- Previous Month --}}
                <button type="button"
                    data-calendar-month="{{ $month->subMonthNoOverflow()->format('Y-m') }}"
                    aria-label="Previous month"
                    class="inline-flex items-center justify-center rounded-l-lg px-3 text-bgray-700 hover:bg-bgray-100 dark:text-white dark:hover:bg-darkblack-500">
                    ‹
                </button>

                {{-- Selected Month --}}
                <span class="inline-flex items-center justify-center whitespace-nowrap px-3 text-sm font-semibold text-bgray-900 dark:text-white"
                    style="min-width: 130px;">
                    {{ $month->format('F Y') }}
                </span>

                {{-- Next Month --}}
                <button type="button"
                    data-calendar-month="{{ $month->addMonthNoOverflow()->format('Y-m') }}"
                    aria-label="Next month"
                    class="inline-flex items-center justify-center px-3 text-bgray-700 hover:bg-bgray-100 dark:text-white dark:hover:bg-darkblack-500">
                    ›
                </button>

                {{-- Today --}}
                <button type="button"
                    data-calendar-month="{{ $today->format('Y-m') }}"
                    class="inline-flex items-center justify-center rounded-r-lg bg-green-100 px-3 text-xs font-semibold text-green-700">
                    Today
                </button>
            </div>

            {{-- Sync Calendar --}}
            @if ($canSync && $enabled)
                <x-button.refresh-button
                    type="button"
                    data-calendar-sync
                    title="Sync Calendar"
                    aria-label="Sync Calendar"
                    :disabled="!$period"
                    class="smo-toolbar-control"
                />
            @endif

        </div>

    </div>



    <div class="overflow-x-auto rounded-xl border border-bgray-200 dark:border-darkblack-400">
        <div style="min-width: 875px; display: grid; grid-template-columns: repeat(7,minmax(0,1fr));">
            @foreach (['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $weekday)
                <div class="border-b border-r border-bgray-200 bg-bgray-50 p-3 text-center text-xs font-semibold uppercase text-bgray-500 dark:border-darkblack-400 dark:bg-darkblack-500">{{ $weekday }}</div>
            @endforeach

            @foreach ($weeks as $week)
                @foreach ($week as $day)
                    @php
                        $inMonth = $day->format('Y-m') === $month->format('Y-m');
                        $inPeriod = $period && $day->betweenIncluded($period[0], $period[1]);
                        $entries = $days->get($day->toDateString(), collect());
                        $canAllocate = $canSync && $enabled && $inPeriod;
                    @endphp
                    <div @if ($canAllocate) data-smo-calendar-day="{{ $day->toDateString() }}" @endif style="min-height: 132px;" class="{{ $canAllocate ? 'cursor-pointer' : '' }} min-w-0 border-b border-r border-bgray-200 p-2 {{ $inMonth ? 'bg-white dark:bg-darkblack-600' : 'bg-bgray-50 dark:bg-darkblack-500' }} dark:border-darkblack-400">
                        <div class="mb-2 flex items-center justify-between gap-1">
                            <span class="inline-flex h-7 w-7 items-center justify-center rounded-full text-xs font-semibold {{ $day->equalTo($today) ? 'bg-success-300 text-white' : ($inMonth && $inPeriod ? 'text-bgray-900 dark:text-white' : 'text-bgray-400') }}">{{ $day->day }}</span>
                            @if ($canAllocate)
                                <button type="button" data-smo-configure-date="{{ $day->toDateString() }}"
                                    title="Configure content: {{ $day->format('d M Y') }}"
                                    aria-label="Configure content for {{ $day->format('d M Y') }}"
                                    class="ml-auto inline-flex h-7 w-7 shrink-0 items-center justify-center rounded border border-bgray-200 text-lg font-semibold text-success-400 dark:border-darkblack-400">+</button>
                            @endif
                            @if ($entries->isNotEmpty())
                                <span class="rounded-full bg-bgray-100 px-2 py-1 text-xs text-bgray-600 dark:bg-darkblack-400 dark:text-bgray-300">{{ $entries->count() }} {{ $entries->count() === 1 ? 'post' : 'posts' }}</span>
                            @endif
                        </div>
                        <div class="smo-calendar-entries">
                            @foreach ($entries as $post)
                                @php
                                    $configuration = $post->source();
                                    $platform = $configuration->platform;
                                    $editable = $workflow->mayEdit($post,$canWrite,$period ? (int)$activeTimeline->id : null);
                                    $allocatedType = $post->allocatedContentType ?? $configuration->contentType;
                                    $actualType = $post->actualContentType ?? $allocatedType;
                                    $actualTypeName = $actualType?->name ?? 'Content';
                                    $postPeriod = $post->timeline?->start_date && $post->timeline?->end_date
                                        ? [
                                            \Carbon\CarbonImmutable::parse($post->timeline->start_date)->toDateString(),
                                            \Carbon\CarbonImmutable::parse($post->timeline->end_date)->toDateString(),
                                        ] : null;
                                    $status = $post->status?->name ?? 'Planned';
                                    if (!$post->is_active) $status .= ' · Inactive';
                                    $postColor = $post->is_active && $post->statusCode() !== 'cancelled'
                                        ? $paletteFor($platform)
                                        : $palette['inactive'];
                                    $payload = [
                                        'id' => $post->id,
                                        'workflow_version' => (int)$post->workflow_version,
                                        'workflow_code' => $post->statusCode(),
                                        'workflow_status' => $status,
                                        'allocation_label' => $post->allocation_type === 'additional' ? 'Additional · '.ucfirst($post->billing_type ?? '') : 'Regular',
                                        'platform' => $platform?->name ?? 'Platform',
                                        'content_type' => $actualTypeName,
                                        'allocated_content_type' => $allocatedType?->name ?? 'Content',
                                        'actual_content_type_id' => $post->actual_content_type_id ?? $post->allocated_content_type_id ?? $configuration->smo_content_type_id,
                                        'timeline' => $post->timeline?->name ?? 'Legacy allocation (no timeline assigned)',
                                        'period_start' => $postPeriod[0] ?? '',
                                        'period_end' => $postPeriod[1] ?? '',
                                        'allocated_date' => $post->allocated_date->toDateString(),
                                        'scheduled_date' => $post->scheduled_date->toDateString(),
                                        'title' => $post->title ?? '',
                                        'description' => $post->description ?? '',
                                        'is_active' => $post->is_active,
                                        'is_prepared' => (bool) $post->prepared_at,
                                        'editable' => (bool) $editable,
                                        'url' => route('projects.smo.calendar.posts.update', [$project, $post]),
                                        'attachments' => $post->attachments->map(fn ($attachment) => [
                                            'id' => $attachment->id,
                                            'name' => $attachment->original_name,
                                            'url' => route('projects.smo.calendar.posts.attachments.download', [$project, $post, $attachment]),
                                        ])->values(),
                                    ];
                                @endphp
                                <button type="button"
                                    data-smo-calendar-post
                                    data-target="#{{ $modalId }}"
                                    data-module="SMO Post"
                                    data-url="{{ $payload['url'] }}"
                                    data-method="PATCH"
                                    data-post="{{ json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) }}"
                                    class="modal-open smo-calendar-post"
                                    style="
                                        --smo-color: {{ $postColor['color'] }};
                                        --smo-bg: {{ $postColor['background'] }};
                                        --smo-text: {{ $postColor['text'] }};
                                        --smo-dark-bg: {{ $postColor['dark_background'] }};
                                        --smo-dark-text: {{ $postColor['dark_text'] }};
                                    ">
                                    <span class="smo-calendar-post-header">
                                        <span class="smo-calendar-post-platform">{{ $platform?->name ?? 'Platform' }}</span>
                                        <span class="smo-calendar-post-status" title="{{ $status }}">{{ $status }}</span>
                                    </span>
                                    <span class="smo-calendar-post-title">
                                        {{ $actualTypeName }}@if ($post->allocation_type === 'additional') · +{{ ucfirst($post->billing_type ?? 'Additional') }}@endif @if ($post->title) · {{ $post->title }}@endif
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            @endforeach
        </div>
    </div>

    @if ($canSync && $enabled && $period)
        @include('projects.partials.tabs.smo.calendar-allocation-modal')
    @endif
    @include('projects.partials.tabs.smo.post-modal', ['modalId' => $modalId, 'formId' => $formId])
</div>
