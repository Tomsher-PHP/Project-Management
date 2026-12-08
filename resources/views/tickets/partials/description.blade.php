<div class="rounded-lg border border-bgray-200 bg-white p-6 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
    <h2 class="mb-3 text-base font-semibold text-bgray-900 dark:text-white">Description</h2>

    <div class="max-h-[350px] overflow-y-auto overflow-x-auto pr-1">
        <div class="pms-rich-text ql-editor !p-0 text-sm text-bgray-800 dark:text-bgray-300">{!! $ticket['description'] !!}</div>
    </div>

    @if (! empty($ticket['attachments']))
        <div class="mt-5 border-t border-bgray-200 pt-4 dark:border-darkblack-400">
            <h3 class="mb-3 text-sm font-semibold text-bgray-900 dark:text-white">Initial Attachments</h3>
            <ul class="space-y-2">
                @foreach ($ticket['attachments'] as $attachment)
                    <li class="flex items-center justify-between gap-3 rounded-lg border border-bgray-200 px-3.5 py-2.5 dark:border-darkblack-400">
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
