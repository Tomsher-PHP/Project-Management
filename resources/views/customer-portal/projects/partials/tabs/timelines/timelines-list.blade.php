<div class="w-full">
    <div class="flex justify-between items-center mb-4">
        <h3 class="text-xl font-bold text-gray-800 dark:text-white">
            Project Timelines
        </h3>
    </div>

    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-darkblack-400">
        <table class="w-full text-left text-sm text-gray-500 dark:text-bgray-50">
            <thead class="bg-gray-50 text-xs uppercase text-gray-700 dark:bg-darkblack-500 dark:text-bgray-50">
                <tr>
                    <th scope="col" class="px-6 py-3">Name</th>
                    <th scope="col" class="px-6 py-3">Type</th>
                    <th scope="col" class="px-6 py-3">Status</th>
                    <th scope="col" class="px-6 py-3">Start Date</th>
                    <th scope="col" class="px-6 py-3">Expected Delivery</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($projectTimelines as $timeline)
                    <tr
                        class="border-b dark:border-darkblack-400 bg-white hover:bg-gray-50 dark:bg-darkblack-600 dark:hover:bg-darkblack-500"
                        {!! $timeline['is_active'] ? 'style="border-left-width: 4px; border-left-color: rgb(34, 197, 94);"' : '' !!}
                    >
                        <td class="px-6 py-4 font-medium text-gray-900 dark:text-white">
                            {{ $timeline['name'] }}
                        </td>
                        <td class="px-6 py-4 capitalize">
                            {{ $timeline['type_label'] }}
                        </td>
                        <td class="px-6 py-4 capitalize">
                            {{ $timeline['status_label'] }}
                        </td>
                        <td class="px-6 py-4">
                            {{ $timeline['start_date_formatted'] }}
                        </td>
                        <td class="px-6 py-4">
                            {{ $timeline['customer_end_date_formatted'] }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-8 text-center text-gray-500 dark:text-bgray-300">
                            No active or completed project timelines found.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
