@extends('layouts.admin')

@section('content')
@include('admin.regexes.list-page', [
    'slug' => 'collection_regexes',
    'deleteAction' => 'collection_regex_delete',
    'icon' => 'fas fa-layer-group',
    'defaultTitle' => 'Collection Regex List',
    'blurb' => new \Illuminate\Support\HtmlString('This page lists regular expressions used for grouping binaries into collections.<br>
                        You can test your regex patterns using the <a href="'.e(url('/admin/collection_regexes-test')).'" class="font-semibold underline hover:text-primary-900 dark:hover:text-primary-100">test feature</a>.'),
    'withCategory' => false,
    'withTestLink' => true,
])
@endsection
