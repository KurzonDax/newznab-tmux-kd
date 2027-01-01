@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="mb-6">
        <div class="flex justify-between items-center">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 dark:text-gray-200">
                    <i class="fas fa-chart-bar mr-2"></i>Promotion Statistics
                </h1>
                <p class="text-gray-600 dark:text-gray-400 mt-1">Overview of all promotion activities</p>
            </div>
            <x-button-link href="{{ route('admin.promotions.index') }}" variant="secondary" icon="fas fa-arrow-left">Back to Promotions</x-button-link>
        </div>
    </div>

    <!-- Date Range Filter -->
    @include('admin.promotions.period-filter', ['action' => route('admin.promotions.statistics'), 'periodLabel' => 'Quick Select'])

    <!-- Overall Statistics Cards -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-6 mb-6">
        <x-admin.stat-card icon="fas fa-gift" label="Total Promotions" tone="primary">{{ $overallStats['total_promotions'] }}</x-admin.stat-card>
        <x-admin.stat-card icon="fas fa-check-circle" label="Active Promotions" tone="green">{{ $overallStats['active_promotions'] }}</x-admin.stat-card>
        <x-admin.stat-card icon="fas fa-arrow-up" label="Total Applications" tone="purple">{{ number_format($overallStats['total_applications']) }}</x-admin.stat-card>
        <x-admin.stat-card icon="fas fa-users" label="Unique Users" tone="yellow">{{ number_format($overallStats['unique_users']) }}</x-admin.stat-card>
        <x-admin.stat-card icon="fas fa-calendar-plus" label="Total Days Added" tone="red">{{ number_format($overallStats['total_days_added']) }}</x-admin.stat-card>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <!-- Top Promotions -->
        <x-admin.card>
            <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="text-xl font-semibold text-gray-800 dark:text-gray-200">
                    <i class="fas fa-trophy mr-2 text-yellow-500"></i>Top Promotions by Usage
                </h2>
            </div>
            <div class="p-6">
                @if($topPromotions->isEmpty())
                    <p class="text-gray-500 dark:text-gray-400 text-center py-4">No promotion data available</p>
                @else
                    <div class="space-y-4">
                        @foreach($topPromotions as $promotion)
                            <div class="flex items-center justify-between p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
                                <div class="flex-1">
                                    <h3 class="font-semibold text-gray-800 dark:text-gray-200">{{ $promotion->name }}</h3>
                                    <div class="flex gap-4 mt-1 text-sm text-gray-500 dark:text-gray-400">
                                        <span><i class="fas fa-arrow-up mr-1"></i>{{ $promotion->statistics_count }} applications</span>
                                        <span><i class="fas fa-calendar mr-1"></i>{{ $promotion->additional_days }} days</span>
                                    </div>
                                </div>
                                <x-button-link href="{{ route('admin.promotions.show-statistics', $promotion->id) }}" size="sm">
                                    View Details
                                </x-button-link>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </x-admin.card>

        <!-- Statistics by Role -->
        <x-admin.card>
            <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="text-xl font-semibold text-gray-800 dark:text-gray-200">
                    <i class="fas fa-user-tag mr-2"></i>Statistics by Role
                </h2>
            </div>
            <div class="p-6">
                @if($statsByRole->isEmpty())
                    <p class="text-gray-500 dark:text-gray-400 text-center py-4">No role data available</p>
                @else
                    <div class="space-y-4">
                        @foreach($statsByRole as $roleStat)
                            <div class="p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
                                <h3 class="font-semibold text-gray-800 dark:text-gray-200 mb-2">
                                    {{ $roleStat->role->name ?? 'Unknown Role' }}
                                </h3>
                                <div class="grid grid-cols-3 gap-4 text-sm">
                                    <div>
                                        <p class="text-gray-500 dark:text-gray-400">Upgrades</p>
                                        <p class="text-lg font-bold text-gray-800 dark:text-gray-200">{{ number_format($roleStat->total_upgrades) }}</p>
                                    </div>
                                    <div>
                                        <p class="text-gray-500 dark:text-gray-400">Users</p>
                                        <p class="text-lg font-bold text-gray-800 dark:text-gray-200">{{ number_format($roleStat->unique_users) }}</p>
                                    </div>
                                    <div>
                                        <p class="text-gray-500 dark:text-gray-400">Days Added</p>
                                        <p class="text-lg font-bold text-gray-800 dark:text-gray-200">{{ number_format($roleStat->total_days) }}</p>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </x-admin.card>
    </div>

    <!-- All Promotions with Statistics -->
    <x-admin.card>
        <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700">
            <h2 class="text-xl font-semibold text-gray-800 dark:text-gray-200">
                <i class="fas fa-list mr-2"></i>All Promotions Statistics
            </h2>
        </div>
        <x-admin.data-table>
            <x-slot:head>
                <x-admin.th>Promotion</x-admin.th>
                <x-admin.th>Applications</x-admin.th>
                <x-admin.th>Days/Application</x-admin.th>
                <x-admin.th>Status</x-admin.th>
                <x-admin.th>Actions</x-admin.th>
            </x-slot:head>
                    @forelse($promotions as $promotion)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ $promotion->name }}</div>
                                @if($promotion->description)
                                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ Str::limit($promotion->description, 50) }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="text-lg font-bold text-gray-800 dark:text-gray-200">{{ number_format($promotion->statistics_count) }}</span>
                                <span class="text-sm text-gray-500 dark:text-gray-400">times</span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="text-sm font-semibold text-gray-800 dark:text-gray-200">{{ $promotion->additional_days }}</span>
                                <span class="text-sm text-gray-500 dark:text-gray-400">days</span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($promotion->is_active && $promotion->isCurrentlyActive())
                                    <x-admin.badge tone="green">
                                        <i class="fas fa-check mr-1"></i>Active
                                    </x-admin.badge>
                                @else
                                    <x-admin.badge tone="gray">
                                        Inactive
                                    </x-admin.badge>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <a href="{{ route('admin.promotions.show-statistics', $promotion->id) }}" class="text-primary-600 dark:text-primary-400 hover:text-primary-900 dark:hover:text-primary-300">
                                    View Details <i class="fas fa-arrow-right ml-1"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-8 text-center text-gray-500 dark:text-gray-400">
                                No promotions available
                            </td>
                        </tr>
                    @endforelse
        </x-admin.data-table>
        <x-admin.pagination :paginator="$promotions" />
    </x-admin.card>

    <!-- Recent Activity -->
    <x-admin.card class="mt-6">
        <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700">
            <h2 class="text-xl font-semibold text-gray-800 dark:text-gray-200">
                <i class="fas fa-clock mr-2"></i>Recent Promotion Activity
            </h2>
        </div>
        <x-admin.data-table>
            <x-slot:head>
                <x-admin.th>User</x-admin.th>
                <x-admin.th>Promotion</x-admin.th>
                <x-admin.th>Role</x-admin.th>
                <x-admin.th>Days Added</x-admin.th>
                <x-admin.th>Applied At</x-admin.th>
            </x-slot:head>
                    @forelse($recentActivity as $activity)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">
                                {{ $activity->user->username ?? 'Unknown User' }}
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-900 dark:text-gray-100">
                                {{ $activity->promotion->name ?? 'Unknown Promotion' }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">
                                <span class="px-2 py-1 bg-primary-100 dark:bg-primary-900 text-primary-800 dark:text-primary-200 rounded text-xs">
                                    {{ $activity->role->name ?? 'Unknown Role' }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-900 dark:text-gray-100">
                                +{{ $activity->days_added }} days
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                {{ $activity->applied_at->diffForHumans() }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-8 text-center text-gray-500 dark:text-gray-400">
                                No recent activity
                            </td>
                        </tr>
                    @endforelse
        </x-admin.data-table>
    </x-admin.card>
</div>
@endsection

