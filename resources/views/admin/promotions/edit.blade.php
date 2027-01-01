@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card class="max-w-3xl mx-auto">
        <x-admin.page-header title="Edit Promotion" icon="fas fa-edit" />

        <!-- Form -->
        <form action="{{ route('admin.promotions.update', $promotion->id) }}" method="POST" class="p-6">
            @csrf
            @method('PUT')

            @include('admin.promotions.form', ['promotion' => $promotion])
        </form>
    </x-admin.card>
</div>
@endsection
