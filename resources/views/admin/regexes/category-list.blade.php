@extends('layouts.admin')

@section('content')
@include('admin.regexes.list-page', [
    'slug' => 'category_regexes',
    'deleteAction' => 'category_regex_delete',
    'icon' => 'fas fa-folder-open',
    'defaultTitle' => 'Category Regex List',
    'blurb' => new \Illuminate\Support\HtmlString('This page lists regular expressions used for categorizing releases.'),
    'withCategory' => true,
    'withTestLink' => false,
])
@endsection
