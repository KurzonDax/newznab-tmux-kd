@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-history">
            <x-slot:actions>
                <x-button-link href="{{ url('admin/user-edit?id=' . $user->id) }}" icon="fas fa-edit">
                    Edit User
                </x-button-link>
                <x-button-link href="{{ url('admin/user-role-history') }}" variant="secondary" icon="fas fa-arrow-left">
                    Back to All
                </x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <!-- User Info -->
        <div class="px-6 py-4 bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <x-label>Username</x-label>
                    <div class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ $user->username }}</div>
                </div>
                <div>
                    <x-label>Email</x-label>
                    <div class="text-lg text-gray-900 dark:text-gray-100">{{ $user->email }}</div>
                </div>
                <div>
                    <x-label>Current Role</x-label>
                    <div class="text-lg text-gray-900 dark:text-gray-100">
                        @if($user->role)
                            <span class="px-3 py-1 text-sm font-medium rounded bg-primary-200 dark:bg-primary-900 text-primary-800 dark:text-primary-200">
                                {{ $user->role->name }}
                            </span>
                        @else
                            <span class="text-gray-500">No role assigned</span>
                        @endif
                    </div>
                </div>
            </div>
            @if($user->rolechangedate)
                <div class="mt-4">
                    <x-label>Current Role Expiry</x-label>
                    <div class="text-lg text-gray-900 dark:text-gray-100">
                        {{ \Carbon\Carbon::parse($user->rolechangedate)->format('Y-m-d H:i:s') }}
                        @if(\Carbon\Carbon::parse($user->rolechangedate)->isPast())
                            <span class="ml-2 px-2 py-1 text-xs font-medium rounded bg-red-200 dark:bg-red-900 text-red-800 dark:text-red-200">
                                Expired
                            </span>
                        @else
                            <span class="ml-2 px-2 py-1 text-xs font-medium rounded bg-green-200 dark:bg-green-900 text-green-800 dark:text-green-200">
                                Active
                            </span>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <!-- History Table -->
        <x-admin.data-table>
            <x-slot:head>
                <x-admin.th scope="col">Date</x-admin.th>
                <x-admin.th scope="col">Old Role</x-admin.th>
                <x-admin.th scope="col">New Role</x-admin.th>
                <x-admin.th scope="col">Old Expiry</x-admin.th>
                <x-admin.th scope="col">New Expiry</x-admin.th>
                <x-admin.th scope="col">Effective Date</x-admin.th>
                <x-admin.th scope="col">Stacked</x-admin.th>
                <x-admin.th scope="col">Reason</x-admin.th>
                <x-admin.th scope="col">Changed By</x-admin.th>
            </x-slot:head>

                    @forelse($history as $record)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">
                                {{ formatDateTimeSeconds($record->created_at) }}
                            </td>
                            @include('admin.user-role-history.role-cells')
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600 dark:text-gray-400">
                                {{ $record->effective_date ? formatDateTime($record->effective_date) : '-' }}
                            </td>
                            @include('admin.user-role-history.status-cells')
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-8 text-center text-gray-500 dark:text-gray-400">
                                <i class="fas fa-info-circle mr-2"></i>No role history records found for this user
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

