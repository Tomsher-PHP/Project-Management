<div class="rounded-lg border {{ $message['is_internal'] ? 'border-amber-300 dark:border-amber-700/60' : 'border-bgray-200 dark:border-darkblack-400' }} p-4">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-bgray-200 pb-2 dark:border-darkblack-400">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-sm font-semibold text-bgray-900 dark:text-white">
                {{ $message['author_name'] }}
            </span>
            <span class="text-xs font-medium text-bgray-600 dark:text-bgray-300">
                · {{ $message['type_label'] }}
            </span>
            @if ($message['is_internal'])
                <span class="rounded border border-amber-300 px-1.5 py-0.5 text-[11px] font-semibold text-amber-700 dark:border-amber-700/60 dark:text-amber-300">
                    Private
                </span>
            @endif
        </div>
        <span class="text-xs text-bgray-600 dark:text-bgray-300">
            {{ $message['created_at'] }}
        </span>
    </div>

    <div class="overflow-x-auto">
        <div class="pms-rich-text ql-editor !p-0 mt-3 text-sm text-bgray-800 dark:text-bgray-300">{!! $message['body'] !!}</div>
    </div>

    @if (! empty($message['attachments']))
        <div class="mt-3 border-t border-bgray-200 pt-3 dark:border-darkblack-400">
            <ul class="space-y-2">
                @foreach ($message['attachments'] as $attachment)
                    <li class="flex items-center justify-between gap-3 rounded-lg border border-bgray-200 px-3 py-2 dark:border-darkblack-400">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-bgray-900 dark:text-white">{{ $attachment['file_name'] }}</p>
                            <p class="text-xs text-bgray-600 dark:text-bgray-300">{{ $attachment['size_formatted'] }}</p>
                        </div>
                        <x-view-button :action="$attachment['preview_url']" target="_blank" title="Preview attachment" aria-label="Preview attachment" />
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
