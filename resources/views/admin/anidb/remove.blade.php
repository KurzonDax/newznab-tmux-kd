@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-unlink">
            <x-slot:actions>
                <x-button-link href="{{ route('admin.anidb-list') }}" variant="secondary" icon="fas fa-arrow-left">Back to List</x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <!-- Content -->
        <x-admin.unlink-result :success="$success"
                               success-title="Successfully Removed AniDB ID"
                               :list-url="route('admin.anidb-list')"
                               list-label="Return to AniDB List"
                               :detail-url="$anidbid ? url('admin/anidb-edit/' . $anidbid) : null"
                               detail-label="View Anime Details">
            <x-slot:message>AniDB ID <strong class="font-mono">{{ $anidbid }}</strong> has been successfully removed from all releases.</x-slot:message>
            <x-slot:removed>
                <li class="flex items-start">
                    <i class="fas fa-check text-green-600 dark:text-green-400 mt-1 mr-2"></i>
                    <span>All releases linked to AniDB ID <strong class="font-mono text-gray-900 dark:text-gray-200">{{ $anidbid }}</strong> have been unlinked</span>
                </li>
                <li class="flex items-start">
                    <i class="fas fa-info-circle text-primary-600 dark:text-primary-400 mt-1 mr-2"></i>
                    <span>The anime data itself remains in the database and can be re-linked if needed</span>
                </li>
                <li class="flex items-start">
                    <i class="fas fa-sync text-purple-600 dark:text-purple-400 mt-1 mr-2"></i>
                    <span>Releases can be re-processed to automatically re-link with correct anime data</span>
                </li>
            </x-slot:removed>
            <x-slot:failure>Failed to remove AniDB ID from releases. This could be due to:</x-slot:failure>
            <x-slot:reasons>
                <li>Invalid AniDB ID provided</li>
                <li>No releases linked to this AniDB ID</li>
                <li>Database error</li>
            </x-slot:reasons>
            <x-slot:about>This operation removes the association between anime data from AniDB and releases in your database. It's useful when:</x-slot:about>
            <x-slot:uses>
                <li>Incorrect anime data has been linked to releases</li>
                <li>You want to force releases to be re-processed for anime matching</li>
                <li>You're cleaning up orphaned or incorrect associations</li>
            </x-slot:uses>
            <x-slot:note>This does not delete the anime from the database, only unlinks it from releases.</x-slot:note>
        </x-admin.unlink-result>
    </x-admin.card>
</div>
@endsection
