@extends('layouts.admin')

@section('content')
@include('admin.regexes.edit-form', [
    'slug' => 'release_naming_regexes',
    'defaultTitle' => 'Release Naming Regex Edit',
    'regexHelp' => 'Regex to use when renaming releases.',
    'descriptionExample' => 'release name',
    'activeProcess' => 'release naming',
    'withCategory' => false,
])
@endsection
