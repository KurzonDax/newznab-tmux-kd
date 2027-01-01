{{-- Old role, new role and expiry cells of a role history row. Reads $record. --}}
<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">
    @if($record->oldRole)
        <span class="px-2 py-1 text-xs font-medium rounded bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-200">
            {{ $record->oldRole->name }}
        </span>
    @else
        <span class="text-gray-400 dark:text-gray-500">-</span>
    @endif
</td>
<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">
    @if($record->newRole)
        <span class="px-2 py-1 text-xs font-medium rounded bg-primary-200 dark:bg-primary-900 text-primary-800 dark:text-primary-200">
            {{ $record->newRole->name }}
        </span>
    @else
        <span class="text-gray-400 dark:text-gray-500">-</span>
    @endif
</td>
<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600 dark:text-gray-400">
    {{ $record->old_expiry_date ? formatDateTime($record->old_expiry_date) : '-' }}
</td>
<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600 dark:text-gray-400">
    {{ $record->new_expiry_date ? formatDateTime($record->new_expiry_date) : '-' }}
</td>
