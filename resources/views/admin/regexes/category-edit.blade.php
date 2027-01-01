@extends('layouts.admin')

@section('content')
@include('admin.regexes.edit-form', [
    'slug' => 'category_regexes',
    'defaultTitle' => 'Category Regex Edit',
    'regexHelp' => 'Regex to use when categorizing releases.',
    'descriptionExample' => 'usenet subject',
    'activeProcess' => 'collection matching',
    'withCategory' => true,
])
@endsection
