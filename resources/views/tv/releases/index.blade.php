@extends('layouts.main')

@section('main_class', 'tv-page')

@push('modals')
    @include('tv.partials.dialogs')
@endpush

@section('content')
<div class="tv-screen" data-part="page ground and body text" x-data="tvReleases"
     data-preference-url="{{ route('profile.update-view') }}" data-filters-clock="{{ $filtersClock }}"
     data-nzb-link-base="{{ $nzbLinkBase }}" data-api-token="{{ $apiToken }}"
     x-on:click="handleClick" x-on:change="handleChange" x-on:checkbox-menu-change="applyFilter">
    <div class="tv-wrap" data-part="content width wrapper">
        <div class="tv-filters">
            <h1 data-part="page title">TV releases</h1>
            <x-segmented :items="['Releases' => route('tv.releases'), 'Shows' => route('tv.shows')]" current="Releases" />
            <x-tv-search />
            <span class="tv-grow"></span>
            @include('tv.partials.sort-select', ['sorts' => \App\Data\TvReleaseFilters::SORTS, 'current' => $filters->sort->value, 'label' => 'Sort releases', 'part' => 'sort dropdown'])
        </div>
        <div class="filter-row tv-bar-list">
            <x-filter-bar label="The release" class="is-release">
                <x-checkbox-menu cell name="category" label="Category" noun="categories" :options="$categoryMenu" :selected="$filters->categories" :exclude-other="$excludableOther" />
                <x-checkbox-menu cell name="resolution" label="Resolution" kind="resolution" :options="\App\Data\TvReleaseFilters::resolutionOptions()" :selected="$filters->resolutions" />
                <x-checkbox-menu cell name="source" label="Source" :options="\App\Data\TvReleaseFilters::sourceOptions()" :selected="$filters->sources" />
                <x-checkbox-menu cell name="audio" label="Audio" noun="audio languages" :options="$audioMenu" :selected="$filters->audio" />
                <x-checkbox-menu cell single name="completion" label="Completion" any="Any completion" :options="\App\Data\TvReleaseFilters::completionOptions()" :short="\App\Data\TvReleaseFilters::completionCells()" :selected="$filters->completion === null ? [] : [$filters->completion]" />
            </x-filter-bar>
            @include('tv.partials.show-filters', ['options' => $showOptions, 'shows' => $filters->shows, 'firstPart' => false])
        </div>
        <div x-ref="list" class="tv-list-end">
            @include('tv.releases.list')
        </div>
    </div>
    @include('tv.partials.bulk-bar')
</div>
@endsection
