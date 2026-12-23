{{-- $rows is an array of readable historic fields, not current master data. --}}
<div class="overflow-x-auto rounded-lg border border-bgray-200 dark:border-darkblack-400">
    <table class="w-full min-w-[440px] table-fixed text-left text-sm">
        <thead class="bg-bgray-100 text-bgray-600 dark:bg-darkblack-500 dark:text-bgray-300">
            <tr>
                <th scope="col" class="w-1/4 px-3 py-2.5 text-xs font-semibold">Field</th>
                <th scope="col" class="px-3 py-2.5 text-xs font-semibold">Before</th>
                <th scope="col" class="px-3 py-2.5 text-xs font-semibold">After</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-bgray-200 dark:divide-darkblack-400">
            @foreach ($rows as $row)
                <tr>
                    <th scope="row" class="break-words px-3 py-3 align-top text-xs font-medium text-bgray-600 dark:text-bgray-300">
                        {{ $row['field'] }}
                    </th>
                    <td class="break-words whitespace-pre-wrap px-3 py-3 align-top {{ $row['changed'] && $row['before'] !== null ? 'text-red-700 dark:text-red-400' : 'text-bgray-600 dark:text-bgray-300' }}">{{ $row['before'] ?? '—' }}</td>
                    <td class="break-words whitespace-pre-wrap px-3 py-3 align-top {{ $row['changed'] && $row['after'] !== null ? 'font-semibold text-green-700 dark:text-green-400' : 'text-bgray-600 dark:text-bgray-300' }}">{{ $row['after'] ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
