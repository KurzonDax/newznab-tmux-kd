@extends('layouts.admin')

@section('content')
@include('admin.regexes.list-page', [
    'slug' => 'release_naming_regexes',
    'deleteAction' => 'release_naming_regex_delete',
    'icon' => 'fas fa-tag',
    'defaultTitle' => 'Release Naming Regex List',
    'blurb' => new \Illuminate\Support\HtmlString('This page lists regular expressions used for renaming releases based on their names.<br>
                        You can test your regex patterns using the <a href="'.e(url('/admin/release_naming_regexes-test')).'" class="font-semibold underline hover:text-primary-900 dark:hover:text-primary-100">test feature</a>.'),
    'withCategory' => false,
    'withTestLink' => true,
])
@endsection
