@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-user-shield" />

        <!-- Role Edit Form -->
        @if($role)
            <form method="post" action="{{ url('admin/role-edit') }}" class="p-6">
                @csrf
                <input type="hidden" name="action" value="submit">
                <input type="hidden" name="id" value="{{ $role->id }}">

                @include('admin.roles.form', ['role' => $role])
            </form>
        @else
            <x-admin.empty-state icon="fas fa-exclamation-circle text-red-400"
                                 title="Role not found"
                                 message="The requested role could not be found.">
                <x-button-link href="{{ url('admin/role-list') }}" icon="fas fa-arrow-left">
                    Back to Role List
                </x-button-link>
            </x-admin.empty-state>
        @endif
    </x-admin.card>
</div>
@endsection

