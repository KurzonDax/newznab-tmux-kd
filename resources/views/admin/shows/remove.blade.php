@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-unlink">
            <x-slot:actions>
                <x-button-link href="{{ route('admin.show-list') }}" variant="secondary" icon="fas fa-arrow-left">Back to List</x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <!-- Content -->
        <x-admin.unlink-result :success="$success"
                               success-title="Successfully Removed Video IDs"
                               :list-url="route('admin.show-list')"
                               list-label="Return to TV Shows List"
                               :detail-url="$videoid ? url('admin/show-edit?id=' . $videoid) : null"
                               detail-label="View TV Show Details">
            <x-slot:message>Video ID <strong class="font-mono">{{ $videoid }}</strong> and its associated episode IDs have been successfully removed from all releases.</x-slot:message>
            <x-slot:removed>
                <li class="flex items-start">
                    <i class="fas fa-check text-green-600 dark:text-green-400 mt-1 mr-2"></i>
                    <span>All releases linked to video ID <strong class="font-mono text-gray-900 dark:text-gray-200">{{ $videoid }}</strong> have been unlinked</span>
                </li>
                <li class="flex items-start">
                    <i class="fas fa-check text-green-600 dark:text-green-400 mt-1 mr-2"></i>
                    <span>All episode IDs associated with this video have been removed from releases</span>
                </li>
                <li class="flex items-start">
                    <i class="fas fa-info-circle text-primary-600 dark:text-primary-400 mt-1 mr-2"></i>
                    <span>The TV show data itself remains in the database and can be re-linked if needed</span>
                </li>
            </x-slot:removed>
            <x-slot:failure>Failed to remove video IDs from releases. This could be due to:</x-slot:failure>
            <x-slot:reasons>
                <li>Invalid video ID provided</li>
                <li>No releases linked to this video ID</li>
                <li>Database error</li>
            </x-slot:reasons>
            <x-slot:about>This operation removes the association between TV show data and releases in your database. It's useful when:</x-slot:about>
            <x-slot:uses>
                <li>Incorrect TV show data has been linked to releases</li>
                <li>You want to force releases to be re-processed for TV show matching</li>
                <li>You're cleaning up orphaned or incorrect associations</li>
            </x-slot:uses>
            <x-slot:note>This does not delete the TV show from the database, only unlinks it from releases.</x-slot:note>
        </x-admin.unlink-result>
    </x-admin.card>
</div>
@endsection
