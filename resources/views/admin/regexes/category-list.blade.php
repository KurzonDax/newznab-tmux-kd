@extends('layouts.admin')

@section('content')
@include('admin.regexes.list-page', [
    'slug' => 'category_regexes',
    'deleteAction' => 'category_regex_delete',
    'icon' => 'fas fa-folder-open',
    'defaultTitle' => 'Category Regex List',
    'blurb' => new \Illuminate\Support\HtmlString('This page lists regular expressions used for categorizing releases.<br>
                        You can recategorize all releases by running <code class="bg-primary-100 dark:bg-primary-800 text-primary-800 dark:text-primary-200 px-2 py-1 rounded text-xs">misc/update/update_releases 6 true</code>'),
    'withCategory' => true,
    'withTestLink' => false,
])
@endsection
