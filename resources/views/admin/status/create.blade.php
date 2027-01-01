@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <x-admin.page-header :title="$title" icon="fas fa-plus" />

        <div class="px-6 py-6">
            <form action="{{ route('admin.status.store') }}" method="post" class="space-y-6 max-w-2xl">
                @csrf

                @include('admin.status.fields', ['incident' => null])

                <div class="flex gap-3">
                    <x-button type="submit">Create</x-button>
                    <x-button-link variant="muted" href="{{ route('admin.status.index') }}">Cancel</x-button-link>
                </div>
            </form>
        </div>
    </x-admin.card>
</div>
@endsection
