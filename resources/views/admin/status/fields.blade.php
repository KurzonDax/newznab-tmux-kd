{{-- Incident form fields. Included with ['incident' => null] from create and ['incident' => $incident] from edit. --}}
@php
    use App\Enums\IncidentImpactEnum;
    use App\Enums\IncidentStatusEnum;

    $selectedIds = array_map(
        static fn (mixed $id): int => (int) $id,
        (array) old('service_status_ids', $incident !== null ? $incident->services->pluck('id')->all() : [])
    );
@endphp

<div>
    <x-label for="title">Title</x-label>
    <x-input type="text" name="title" id="title" :value="old('title', $incident !== null ? $incident->title : null)" required />
    @error('title')
        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror
</div>

<div>
    <x-label for="description">Description</x-label>
    <x-textarea name="description" id="description" rows="5" required class="w-full">{{ old('description', $incident !== null ? $incident->description : null) }}</x-textarea>
    @error('description')
        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror
</div>

<fieldset>
    <legend class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Affected services</legend>
    <p class="text-xs text-gray-600 dark:text-gray-400 mb-2">Select one or more areas impacted by this incident.</p>
    <div class="space-y-2 rounded-lg border border-gray-300 dark:border-gray-600 p-3 dark:bg-gray-900/40">
        @foreach($services as $svc)
            <label class="flex items-center gap-3 text-sm text-gray-800 dark:text-gray-200 cursor-pointer">
                <input type="checkbox" name="service_status_ids[]" value="{{ $svc->id }}"
                       class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800"
                       @checked(in_array($svc->id, $selectedIds, true))>
                <span>{{ $svc->name }}</span>
            </label>
        @endforeach
    </div>
    @error('service_status_ids')
        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror
</fieldset>

<div>
    <x-label for="impact">Impact (severity)</x-label>
    <x-select name="impact" id="impact" required>
        @foreach(IncidentImpactEnum::cases() as $opt)
            <option value="{{ $opt->value }}" @selected(old('impact', $incident !== null ? $incident->impact->value : IncidentImpactEnum::Minor->value) === $opt->value)>{{ $opt->label() }}</option>
        @endforeach
    </x-select>
    @error('impact')
        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror
</div>

<div>
    <x-label for="status">Incident status</x-label>
    <x-select name="status" id="status" required>
        @foreach(IncidentStatusEnum::cases() as $opt)
            <option value="{{ $opt->value }}" @selected(old('status', $incident !== null ? $incident->status->value : IncidentStatusEnum::Investigating->value) === $opt->value)>{{ $opt->label() }}</option>
        @endforeach
    </x-select>
    @error('status')
        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror
</div>

<div>
    <x-label for="started_at">Started at</x-label>
    <x-input type="datetime-local" name="started_at" id="started_at" required
             :value="old('started_at', $incident !== null ? $incident->started_at->format('Y-m-d\TH:i') : now()->format('Y-m-d\TH:i'))" />
    @error('started_at')
        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror
</div>

<div>
    <x-label for="resolved_at">{{ $incident !== null ? 'Resolved at' : 'Resolved at (optional)' }}</x-label>
    <x-input type="datetime-local" name="resolved_at" id="resolved_at"
             :value="old('resolved_at', $incident !== null ? $incident->resolved_at?->format('Y-m-d\TH:i') : null)" />
    @error('resolved_at')
        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror
</div>
