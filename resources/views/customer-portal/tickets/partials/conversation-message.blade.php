<div class="rounded-lg border border-bgray-200 p-4 dark:border-darkblack-400">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-bgray-200 pb-2 dark:border-darkblack-400">
        <span class="text-sm font-semibold text-bgray-900 dark:text-white">
            {{ $message['author_label'] }}
        </span>
        <span class="text-xs text-bgray-600 dark:text-bgray-300">
            {{ $message['created_at'] }}
        </span>
    </div>

    <div class="overflow-x-auto">
        <div class="cp-rich-text ql-editor !p-0 mt-3 text-sm text-bgray-800 dark:text-bgray-300">
            {!! $message['body'] !!}
        </div>
    </div>

    @if (! empty($message['attachments']))
        <div class="mt-3 border-t border-bgray-200 pt-3 dark:border-darkblack-400">
            <ul class="space-y-2">
                @foreach ($message['attachments'] as $attachment)
                    <li class="flex items-center justify-between gap-3 rounded-lg border border-bgray-200 px-3 py-2 dark:border-darkblack-400">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-bgray-900 dark:text-white">{{ $attachment['name'] }}</p>
                            <p class="text-xs text-bgray-600 dark:text-bgray-300">{{ $attachment['size_formatted'] }}</p>
                        </div>
                        <x-view-button :action="$attachment['download_url']" target="_blank" title="Open attachment" aria-label="Open attachment" />
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
