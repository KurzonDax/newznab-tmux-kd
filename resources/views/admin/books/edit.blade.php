@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-edit">
            <x-slot:actions>
                <x-button-link href="{{ route('admin.book-list') }}" variant="secondary" icon="fas fa-arrow-left">Back to List</x-button-link>
            </x-slot:actions>
        </x-admin.page-header>

        <!-- Edit Form -->
        <div class="p-6">
            <x-admin.form-errors />

            <form method="POST" action="{{ url('admin/book-edit?id=' . $book['id']) }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="action" value="submit">
                <input type="hidden" name="id" value="{{ $book['id'] }}">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Left Column -->
                    <div class="space-y-6">
                        <!-- Title -->
                        <div>
                            <x-label for="title">
                                Title <span class="text-red-500">*</span>
                            </x-label>
                            <x-input id="title"
                                     name="title"
                                     value="{{ $book['title'] ?? '' }}"
                                     required />
                        </div>

                        <!-- Author -->
                        <div>
                            <x-label for="author">
                                Author
                            </x-label>
                            <x-input id="author"
                                     name="author"
                                     value="{{ $book['author'] ?? '' }}" />
                        </div>

                        <!-- Publisher -->
                        <div>
                            <x-label for="publisher">
                                Publisher
                            </x-label>
                            <x-input id="publisher"
                                     name="publisher"
                                     value="{{ $book['publisher'] ?? '' }}" />
                        </div>

                        <!-- Publish Date -->
                        <div>
                            <x-label for="publishdate">
                                Publish Date
                            </x-label>
                            <x-input type="date"
                                     id="publishdate"
                                     name="publishdate"
                                     value="{{ isset($book['publishdate']) && $book['publishdate'] ? date('Y-m-d', strtotime($book['publishdate'])) : '' }}" />
                        </div>

                        <!-- ASIN -->
                        <div>
                            <x-label for="asin">
                                ASIN
                            </x-label>
                            <x-input id="asin"
                                     name="asin"
                                     value="{{ $book['asin'] ?? '' }}" />
                        </div>

                        <!-- URL -->
                        <div>
                            <x-label for="url">
                                Source URL
                            </x-label>
                            <x-input type="url"
                                     id="url"
                                     name="url"
                                     value="{{ $book['url'] ?? '' }}" />
                            @if(!empty($book['url']))
                                <a href="{{ $book['url'] }}" target="_blank" rel="noopener noreferrer" class="text-sm text-primary-600 dark:text-primary-400 hover:underline mt-1 inline-block">
                                    <i class="fas fa-external-link-alt mr-1"></i>View Source<span class="sr-only"> (opens in a new tab)</span>
                                </a>
                            @endif
                        </div>
                    </div>

                    <!-- Right Column -->
                    <div class="space-y-6">
                        <!-- Current Cover -->
                        <div>
                            <x-label>
                                Current Cover
                            </x-label>
                            <div class="border border-gray-300 dark:border-gray-600 rounded-lg p-4 bg-gray-50 dark:bg-gray-900">
                                @php($bookCover = isset($book['cover']) && $book['cover'] == 1 ? getImageAssetUrl('book', (string) $book['id']) : null)
                                @if($bookCover)
                                    <img src="{{ $bookCover }}"
                                         alt="{{ $book['title'] }}"
                                         class="max-w-full h-auto mx-auto rounded shadow-lg img-max-h-400"
                                         x-data="imageFallback"
                                         data-fallback-src="{{ asset('assets/images/no-cover.png') }}">
                                @else
                                    <div class="flex flex-col items-center justify-center py-12 text-gray-400 dark:text-gray-500">
                                        <i class="fas fa-book text-6xl mb-3"></i>
                                        <p>No cover image available</p>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- Upload New Cover -->
                        <x-admin.cover-upload />

                        <!-- Book Info -->
                        <div class="bg-gray-50 dark:bg-gray-900 rounded-lg p-4">
                            <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-3">Book Information</h3>
                            <dl class="space-y-2 text-sm">
                                <div class="flex justify-between">
                                    <dt class="text-gray-500 dark:text-gray-400">ID:</dt>
                                    <dd class="text-gray-900 dark:text-gray-200 font-mono">{{ $book['id'] }}</dd>
                                </div>
                                @if(isset($book['created_at']))
                                <div class="flex justify-between">
                                    <dt class="text-gray-500 dark:text-gray-400">Created:</dt>
                                    <dd class="text-gray-900 dark:text-gray-200">{{ $book['created_at'] }}</dd>
                                </div>
                                @endif
                                @if(isset($book['updated_at']))
                                <div class="flex justify-between">
                                    <dt class="text-gray-500 dark:text-gray-400">Updated:</dt>
                                    <dd class="text-gray-900 dark:text-gray-200">{{ $book['updated_at'] }}</dd>
                                </div>
                                @endif
                            </dl>
                        </div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="mt-6 flex items-center justify-between border-t border-gray-200 dark:border-gray-700 pt-6">
                    <x-button-link href="{{ route('admin.book-list') }}" variant="secondary" icon="fas fa-times">Cancel</x-button-link>
                    <x-button type="submit" icon="fas fa-save">Save Changes</x-button>
                </div>
            </form>
        </div>
    </x-admin.card>
</div>

{{-- Scripts moved to resources/js/csp-safe.js --}}
@endsection
