@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-user-shield" />

        <!-- Role Add Form -->
        <form method="post" action="{{ url('admin/role-add') }}" class="p-6">
            @csrf
            <input type="hidden" name="action" value="submit">

            @include('admin.roles.form', ['role' => null])
        </form>
    </x-admin.card>
</div>
@endsection
