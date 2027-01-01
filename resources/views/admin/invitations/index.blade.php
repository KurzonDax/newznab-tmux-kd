@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-envelope">
            <x-slot:actions>
                <form method="POST" action="{{ url('admin/invitations/cleanup') }}" class="inline">
                    @csrf
                    <x-button type="submit" variant="danger" icon="fas fa-trash">Cleanup Expired</x-button>
                </form>
            </x-slot:actions>
        </x-admin.page-header>

        <!-- Statistics Cards -->
        <div class="px-6 py-4 bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
            <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-4 gap-4">
                <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow border border-gray-200 dark:border-gray-700">
                    <div class="text-sm text-gray-500 dark:text-gray-400">Total Invitations</div>
                    <div class="text-2xl font-bold text-gray-800 dark:text-gray-200">{{ $stats['total'] }}</div>
                </div>
                <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow border border-gray-200 dark:border-gray-700">
                    <div class="text-sm text-gray-500 dark:text-gray-400">Pending</div>
                    <div class="text-2xl font-bold text-primary-600 dark:text-primary-400">{{ $stats['pending'] }}</div>
                </div>
                <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow border border-gray-200 dark:border-gray-700">
                    <div class="text-sm text-gray-500 dark:text-gray-400">Used</div>
                    <div class="text-2xl font-bold text-green-600 dark:text-green-400">{{ $stats['used'] }}</div>
                </div>
                <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow border border-gray-200 dark:border-gray-700">
                    <div class="text-sm text-gray-500 dark:text-gray-400">Expired</div>
                    <div class="text-2xl font-bold text-red-600 dark:text-red-400">{{ $stats['expired'] }}</div>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-4 mt-4">
                <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow border border-gray-200 dark:border-gray-700">
                    <div class="text-sm text-gray-500 dark:text-gray-400">Today</div>
                    <div class="text-xl font-semibold text-gray-800 dark:text-gray-200">{{ $stats['today'] }}</div>
                </div>
                <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow border border-gray-200 dark:border-gray-700">
                    <div class="text-sm text-gray-500 dark:text-gray-400">This Week</div>
                    <div class="text-xl font-semibold text-gray-800 dark:text-gray-200">{{ $stats['this_week'] }}</div>
                </div>
                <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow border border-gray-200 dark:border-gray-700">
                    <div class="text-sm text-gray-500 dark:text-gray-400">This Month</div>
                    <div class="text-xl font-semibold text-gray-800 dark:text-gray-200">{{ $stats['this_month'] }}</div>
                </div>
            </div>
        </div>

        <!-- Search Filters -->
        <div class="px-6 py-4 bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
            <form method="GET" action="{{ url('admin/invitations') }}">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <x-label for="email">Email</x-label>
                        <x-input type="text"
                                 id="email"
                                 name="email"
                                 :value="$email"
                                 placeholder="Filter by email" />
                    </div>
                    <div>
                        <x-label for="invited_by">Invited By</x-label>
                        <x-input type="text"
                                 id="invited_by"
                                 name="invited_by"
                                 :value="$invited_by"
                                 placeholder="Filter by inviter username" />
                    </div>
                    <div>
                        <x-label for="status">Status</x-label>
                        <x-select name="status" id="status">
                            @foreach($statusOptions as $key => $label)
                                <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                            @endforeach
                        </x-select>
                    </div>
                    <div>
                        <x-label for="ob">Order By</x-label>
                        <x-select name="ob" id="ob">
                            <option value="created_at_desc" @selected($orderBy === 'created_at_desc')>Created (Newest)</option>
                            <option value="created_at_asc" @selected($orderBy === 'created_at_asc')>Created (Oldest)</option>
                            <option value="expires_at_desc" @selected($orderBy === 'expires_at_desc')>Expires (Latest)</option>
                            <option value="expires_at_asc" @selected($orderBy === 'expires_at_asc')>Expires (Soonest)</option>
                            <option value="email_asc" @selected($orderBy === 'email_asc')>Email (A-Z)</option>
                            <option value="email_desc" @selected($orderBy === 'email_desc')>Email (Z-A)</option>
                        </x-select>
                    </div>
                </div>
                <div class="mt-4 flex space-x-2">
                    <x-button type="submit" icon="fas fa-filter">Filter</x-button>
                    <x-button-link href="{{ url('admin/invitations') }}" variant="secondary" icon="fas fa-times">Clear</x-button-link>
                </div>
            </form>
        </div>

        <!-- Invitations Table -->
        {{-- The bulk form holds no table: a form cannot contain the per-row forms, so its controls name it with form="bulkForm". --}}
        <div class="overflow-x-auto" x-data="adminInvitations">
            <form method="POST" action="{{ url('admin/invitations/bulk') }}" id="bulkForm">
                @csrf
            </form>
            <x-admin.data-table>
                <x-slot:head>
                    <x-admin.th>
                        <input type="checkbox" id="select_all" class="rounded" @change="toggleAll">
                    </x-admin.th>
                    <x-admin.th>Email</x-admin.th>
                    <x-admin.th>Invited By</x-admin.th>
                    <x-admin.th>Status</x-admin.th>
                    <x-admin.th>Created</x-admin.th>
                    <x-admin.th>Expires</x-admin.th>
                    <x-admin.th>Actions</x-admin.th>
                </x-slot:head>

                    @forelse($invitations as $invitation)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <input type="checkbox" name="invitation_ids[]" value="{{ $invitation->id }}" class="rounded invitation-checkbox" form="bulkForm" @change="syncHead">
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                {{ $invitation->email }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                {{ optional($invitation->invitedBy)->username ?? '—' }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($invitation->used_at)
                                    <x-admin.badge tone="green">
                                        <i class="fas fa-check-circle mr-1"></i>Used
                                    </x-admin.badge>
                                @elseif(!$invitation->is_active)
                                    <x-admin.badge tone="yellow">
                                        <i class="fas fa-ban mr-1"></i>Cancelled
                                    </x-admin.badge>
                                @elseif($invitation->expires_at && $invitation->expires_at->isPast())
                                    <x-admin.badge tone="red">
                                        <i class="fas fa-clock mr-1"></i>Expired
                                    </x-admin.badge>
                                @else
                                    <x-admin.badge tone="blue">
                                        <i class="fas fa-hourglass-half mr-1"></i>Pending
                                    </x-admin.badge>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                {{ formatDateTime($invitation->created_at) }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                {{ $invitation->expires_at ? formatDateTime($invitation->expires_at) : 'Never' }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                                <a href="{{ url('admin/invitations/' . $invitation->id) }}" class="text-primary-600 dark:text-primary-400 hover:text-primary-900 dark:hover:text-primary-300">
                                    <i class="fas fa-eye"></i>
                                </a>
                                @if(!$invitation->used_at)
                                    <form method="POST" action="{{ url('admin/invitations/' . $invitation->id . '/resend') }}" class="inline">
                                        @csrf
                                        <button type="submit" class="text-green-600 dark:text-green-400 hover:text-green-900 dark:hover:text-green-300" title="Resend">
                                            <i class="fas fa-paper-plane"></i>
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ url('admin/invitations/' . $invitation->id . '/cancel') }}" class="inline"
                                          x-data="confirmForm"
                                          data-message="Are you sure you want to cancel this invitation?"
                                          data-title="Cancel Invitation"
                                          data-type="danger"
                                          data-confirm-text="Cancel Invitation"
                                          @submit.prevent="submit()">
                                        @csrf
                                        <button type="submit" class="text-red-600 dark:text-red-400 hover:text-red-900 dark:hover:text-red-300" title="Cancel">
                                            <i class="fas fa-ban"></i>
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-4 text-center text-gray-500 dark:text-gray-400">
                                No invitations found.
                            </td>
                        </tr>
                    @endforelse
            </x-admin.data-table>

            <!-- Bulk Actions -->
            <div class="px-6 py-4 bg-gray-50 dark:bg-gray-900 border-t border-gray-200 dark:border-gray-700">
                <div class="flex items-center justify-between">
                    <div class="flex items-center space-x-3">
                        <x-select width="compact" name="bulk_action" id="bulk_action" form="bulkForm">
                            <option value="">Bulk Actions</option>
                            <option value="resend">Resend Selected</option>
                            <option value="cancel">Cancel Selected</option>
                            <option value="delete">Delete Selected</option>
                        </x-select>
                        <x-button type="submit" variant="secondary" form="bulkForm" data-confirm="Are you sure you want to perform this bulk action?">Apply</x-button>
                    </div>
                    <div>
                        {{ $invitations->links() }}
                    </div>
                </div>
            </div>
        </div>
    </x-admin.card>

    <!-- Top Inviters Section -->
    @if(count($topInviters) > 0)
    <x-admin.card class="mt-8">
        <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700">
            <h2 class="text-xl font-semibold text-gray-800 dark:text-gray-200">
                <i class="fas fa-trophy mr-2"></i>Top Inviters
            </h2>
        </div>
        <div class="p-6">
            <x-admin.data-table>
                <x-slot:head>
                    <x-admin.th>Rank</x-admin.th>
                    <x-admin.th>Username</x-admin.th>
                    <x-admin.th>Email</x-admin.th>
                    <x-admin.th>Total Invitations</x-admin.th>
                    <x-admin.th>Successful</x-admin.th>
                    <x-admin.th>Success Rate</x-admin.th>
                </x-slot:head>

                        @foreach($topInviters as $index => $user)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-gray-200">
                                    #{{ $index + 1 }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                    {{ $user['username'] ?? '—' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                    {{ $user['email'] ?? '' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                    {{ $user['total_invitations'] ?? 0 }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-green-600 dark:text-green-400 font-semibold">
                                    {{ $user['successful_invitations'] ?? 0 }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                    @php
                                        $total = $user['total_invitations'] ?? 0;
                                        $successful = $user['successful_invitations'] ?? 0;
                                        $rate = $total > 0 ? round(($successful / $total) * 100, 1) : 0;
                                    @endphp
                                    <div class="flex items-center">
                                        <div class="w-16 bg-gray-200 dark:bg-gray-700 rounded-full h-2 mr-2">
                                            <div class="bg-green-600 dark:bg-green-500 h-2 rounded-full progress-bar" data-width="{{ $rate }}"></div>
                                        </div>
                                        <span>{{ $rate }}%</span>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
            </x-admin.data-table>
        </div>
    </x-admin.card>
    @endif
</div>

{{-- Scripts moved to resources/js/csp-safe.js --}}
@endsection

