{{-- Logo and site name above the sign-in and registration cards; $subtitle is the line under the name. --}}
<div class="text-center">
    <a href="{{ url('/') }}" class="mb-3 inline-flex items-center justify-center sm:mb-4">
        <div class="flex h-14 w-14 items-center justify-center rounded-full bg-primary-600 shadow-lg dark:bg-primary-700 sm:h-16 sm:w-16">
            <i class="fas fa-file-download text-2xl text-white sm:text-3xl"></i>
        </div>
    </a>
    <h2 class="mt-3 text-3xl font-extrabold text-gray-900 dark:text-white sm:mt-4 sm:text-4xl">
        {{ config('app.name') }}
    </h2>
    <p class="mt-2 text-sm text-gray-700 dark:text-gray-300">
        {{ $subtitle }}
    </p>
</div>
