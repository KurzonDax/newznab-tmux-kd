@extends('layouts.admin')

@section('content')
@include('admin.regexes.edit-form', [
    'slug' => 'collection_regexes',
    'defaultTitle' => 'Collection Regex Edit',
    'regexHelp' => 'Regex to use when grouping binaries into collections.',
    'descriptionExample' => 'usenet subject',
    'activeProcess' => 'collection matching',
    'withCategory' => false,
])
@endsection
