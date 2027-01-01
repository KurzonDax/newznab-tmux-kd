@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card class="max-w-3xl mx-auto">
        <x-admin.page-header title="Create New Promotion" icon="fas fa-plus" />

        <!-- Form -->
        <form action="{{ route('admin.promotions.store') }}" method="POST" class="p-6">
            @csrf

            @include('admin.promotions.form', ['promotion' => null])
        </form>
    </x-admin.card>
</div>
@endsection
