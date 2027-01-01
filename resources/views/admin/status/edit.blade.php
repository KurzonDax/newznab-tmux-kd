@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <x-admin.page-header :title="$title" icon="fas fa-edit" />

        <div class="px-6 py-6">
            <form action="{{ route('admin.status.update', $incident) }}" method="post" class="space-y-6 max-w-2xl">
                @csrf
                @method('PUT')

                @include('admin.status.fields', ['incident' => $incident])

                <div class="flex flex-wrap gap-3">
                    <x-button type="submit">Save</x-button>
                    <x-button-link href="{{ route('admin.status.index') }}" variant="muted">Cancel</x-button-link>
                </div>
            </form>
        </div>
    </x-admin.card>
</div>
@endsection
