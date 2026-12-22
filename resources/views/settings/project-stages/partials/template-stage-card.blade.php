@php
    $stageId = $item['project_stage_id'] ?? '';
    $stageName = $item['name'] ?? '';
    $stageCode = $item['code'] ?? '--';
    $stageColor = $item['color'] ?? '#9CA3AF';
    $stageOrder = $order ?? ($index ?? 0) + 1;
    $isActive = (bool) ($item['is_active'] ?? true);
    $isTrashed = (bool) ($item['is_trashed'] ?? false);
@endphp

<div class="flex items-center justify-between gap-2 rounded-lg border border-bgray-200 bg-bgray-50/70 px-3 py-2.5 transition dark:border-darkblack-400 dark:bg-darkblack-500" draggable="false" data-template-stage-card data-stage-id="{{ $stageId }}">
    <div class="flex min-w-0 items-center gap-2.5">
        @if ($canEditStageSettings ?? false)
            <button type="button" class="cursor-grab text-bgray-900 hover:text-bgray-900 dark:text-bgray-300 dark:hover:text-white" data-template-stage-drag-handle title="Drag to reorder" aria-label="Drag to reorder">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 6h.01M8 12h.01M8 18h.01M16 6h.01M16 12h.01M16 18h.01" />
                </svg>
            </button>
        @endif

        <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-white text-[11px] font-bold text-bgray-700 shadow-xs dark:bg-darkblack-600 dark:text-bgray-200" data-template-stage-order>{{ $stageOrder }}</span>

        <span class="inline-flex h-3 w-3 shrink-0 rounded-full border border-bgray-200 dark:border-darkblack-400" data-template-stage-color style="background-color: {{ $stageColor }}"></span>

        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="truncate text-sm font-semibold text-bgray-900 dark:text-white" data-template-stage-name>{{ $stageName }}</span>
                <span class="rounded-full bg-error-50 px-2 py-0.5 text-[10px] font-semibold text-error-300 {{ $isTrashed ? '' : 'hidden' }}" data-template-stage-trashed-badge>Deleted</span>
                <span class="rounded-full bg-bgray-200 px-2 py-0.5 text-[10px] font-semibold text-bgray-700 dark:bg-darkblack-600 dark:text-bgray-300 {{ !$isTrashed && !$isActive ? '' : 'hidden' }}" data-template-stage-inactive-badge>Inactive</span>
            </div>
            <span class="text-[11px] text-bgray-700 dark:text-bgray-300" data-template-stage-code>{{ $stageCode }}</span>
        </div>
    </div>

    <div class="flex shrink-0 items-center gap-1">
        @if ($canEditStageSettings ?? false)
            <button type="button" class="rounded px-2 py-1 text-xs font-semibold text-error-300 transition hover:bg-error-50 dark:hover:bg-darkblack-600" data-template-stage-remove title="Remove from template" aria-label="Remove from template">
                ✕
            </button>
        @endif
    </div>
</div>
