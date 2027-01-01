{{-- Stacked, reason and changed-by cells of a role history row. Reads $record. --}}
<td class="px-6 py-4 whitespace-nowrap text-sm text-center">
    @if($record->is_stacked)
        <span class="px-2 py-1 text-xs font-medium rounded bg-green-200 dark:bg-green-900 text-green-800 dark:text-green-200">
            Yes
        </span>
    @else
        <span class="text-gray-400 dark:text-gray-500">No</span>
    @endif
</td>
<td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-400">
    {{ $record->change_reason ?? '-' }}
</td>
<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600 dark:text-gray-400">
    @if($record->changedByUser)
        {{ $record->changedByUser->username }}
    @else
        <span class="text-gray-400 dark:text-gray-500">System</span>
    @endif
</td>
