@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-history" />

        <!-- Search Filters -->
        <div class="px-6 py-4 bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
            <form method="get" action="{{ url('admin/user-role-history') }}">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <div>
                        <x-label for="username">Username</x-label>
                        <x-input type="text"
                                 id="username"
                                 name="username"
                                 value="{{ $filters['username'] }}"
                                 placeholder="Filter by username" />
                    </div>
                    <div>
                        <x-label for="role_id">Role</x-label>
                        <x-select id="role_id"
                                  name="role_id">
                            <option value="">All Roles</option>
                            @foreach($roles as $roleId => $roleName)
                                <option value="{{ $roleId }}" @selected($filters['role_id'] == $roleId)>
                                    {{ $roleName }}
                                </option>
                            @endforeach
                        </x-select>
                    </div>
                    <div>
                        <x-label for="change_reason">Change Reason</x-label>
                        <x-input type="text"
                                 id="change_reason"
                                 name="change_reason"
                                 value="{{ $filters['change_reason'] }}"
                                 placeholder="Filter by reason" />
                    </div>
                    <div>
                        <x-label for="date_from">Date From</x-label>
                        <x-input type="date"
                                 id="date_from"
                                 name="date_from"
                                 value="{{ $filters['date_from'] }}" />
                    </div>
                    <div>
                        <x-label for="date_to">Date To</x-label>
                        <x-input type="date"
                                 id="date_to"
                                 name="date_to"
                                 value="{{ $filters['date_to'] }}" />
                    </div>
                    <div class="flex items-end">
                        <x-button type="submit" icon="fas fa-search" class="w-full">
                            Filter
                        </x-button>
                    </div>
                </div>
                <div class="mt-4">
                    <a href="{{ url('admin/user-role-history') }}" class="text-sm text-primary-600 dark:text-primary-400 hover:underline">
                        Clear Filters
                    </a>
                </div>
            </form>
        </div>

        <!-- History Table -->
        <x-admin.data-table>
            <x-slot:head>
                <x-admin.th scope="col">Date</x-admin.th>
                <x-admin.th scope="col">User</x-admin.th>
                <x-admin.th scope="col">Old Role</x-admin.th>
                <x-admin.th scope="col">New Role</x-admin.th>
                <x-admin.th scope="col">Old Expiry</x-admin.th>
                <x-admin.th scope="col">New Expiry</x-admin.th>
                <x-admin.th scope="col">Stacked</x-admin.th>
                <x-admin.th scope="col">Reason</x-admin.th>
                <x-admin.th scope="col">Changed By</x-admin.th>
                <x-admin.th scope="col">Actions</x-admin.th>
            </x-slot:head>

                    @forelse($history as $record)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">
                                {{ formatDateTimeSeconds($record->created_at) }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                @if($record->user)
                                    <a href="{{ url('admin/user-role-history/' . $record->user_id) }}" class="text-primary-600 dark:text-primary-400 hover:underline">
                                        {{ $record->user->username }}
                                    </a>
                                @else
                                    <span class="text-gray-500 dark:text-gray-400">User #{{ $record->user_id }}</span>
                                @endif
                            </td>
                            @include('admin.user-role-history.role-cells')
                            @include('admin.user-role-history.status-cells')
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <div class="flex gap-2">
                                    @if($record->user)
                                        <a href="{{ url('admin/user-edit?id=' . $record->user_id) }}"
                                           class="text-primary-600 dark:text-primary-400 hover:text-primary-900 dark:hover:text-primary-300"
                                           title="Edit User">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="{{ url('admin/user-role-history/' . $record->user_id) }}"
                                           class="text-purple-600 dark:text-purple-400 hover:text-purple-900 dark:hover:text-purple-300"
                                           title="View User's History">
                                            <i class="fas fa-history"></i>
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-6 py-8 text-center text-gray-500 dark:text-gray-400">
                                <i class="fas fa-info-circle mr-2"></i>No role history records found
                            </td>
                        </tr>
                    @endforelse
        </x-admin.data-table>

        <!-- Pagination -->
        @if($history->hasPages())
            <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700">
                {{ $history->links() }}
            </div>
        @endif
    </x-admin.card>
</div>
@endsection

