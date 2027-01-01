{{-- Promotion form fields, shared by create ($promotion null) and edit. --}}
@php
    $defaults = $promotion
        ? [
            'name' => $promotion->name,
            'description' => $promotion->description,
            'additional_days' => $promotion->additional_days,
            'start_date' => $promotion->start_date ? formatDate($promotion->start_date) : '',
            'end_date' => $promotion->end_date ? formatDate($promotion->end_date) : '',
            'is_active' => $promotion->is_active,
        ]
        : [
            'name' => null,
            'description' => null,
            'additional_days' => 0,
            'start_date' => null,
            'end_date' => null,
            'is_active' => true,
        ];
@endphp

<!-- Name -->
<div class="mb-6">
    <x-label for="name">
        Promotion Name <span class="text-red-500">*</span>
    </x-label>
    <x-input type="text" name="name" id="name" :value="old('name', $defaults['name'])" required />
    @error('name')
        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror
</div>

<!-- Description -->
<div class="mb-6">
    <x-label for="description">
        Description
    </x-label>
    <x-textarea name="description" id="description" rows="3" class="w-full">{{ old('description', $defaults['description']) }}</x-textarea>
    @error('description')
        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror
</div>

<!-- Applicable Roles -->
<div class="mb-6">
    <x-label for="applicable_roles">
        Applicable Custom Roles
    </x-label>
    <x-select name="applicable_roles[]" id="applicable_roles" multiple size="6">
        @foreach($customRoles as $role)
            <option value="{{ $role->id }}" @selected(is_array(old('applicable_roles'))
                ? in_array($role->id, old('applicable_roles'))
                : in_array($role->id, $promotion?->applicable_roles ?? []))>
                {{ $role->name }}
            </option>
        @endforeach
    </x-select>
    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
        Hold Ctrl (Cmd on Mac) to select multiple roles. Leave empty to apply to all custom roles (excludes Admin, User, Moderator, Disabled, Friend)
    </p>
    @error('applicable_roles')
        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror
</div>

<!-- Additional Days -->
<div class="mb-6">
    <x-label for="additional_days">
        Additional Days <span class="text-red-500">*</span>
    </x-label>
    <x-input type="number" name="additional_days" id="additional_days" :value="old('additional_days', $defaults['additional_days'])" min="0" required />
    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Number of days to add to role expiry date when upgraded</p>
    @error('additional_days')
        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror
</div>

<!-- Date Range -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
    <div>
        <x-label for="start_date">
            Start Date
        </x-label>
        <x-input type="date" name="start_date" id="start_date" :value="old('start_date', $defaults['start_date'])" />
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Leave blank for no start restriction</p>
        @error('start_date')
            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <x-label for="end_date">
            End Date
        </x-label>
        <x-input type="date" name="end_date" id="end_date" :value="old('end_date', $defaults['end_date'])" />
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Leave blank for no end restriction</p>
        @error('end_date')
            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror
    </div>
</div>

<!-- Is Active -->
<div class="mb-6">
    <label class="flex items-center">
        <input type="checkbox" name="is_active" id="is_active" value="1"
               @checked(old('is_active', $defaults['is_active']))
               class="w-4 h-4 text-primary-600 border-gray-300 rounded focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700">
        <span class="ml-2 text-sm text-gray-700 dark:text-gray-300">Active</span>
    </label>
    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $promotion ? 'Uncheck to deactivate this promotion' : 'Uncheck to create as inactive' }}</p>
</div>

<!-- Buttons -->
<div class="flex justify-end gap-3 pt-4 border-t border-gray-200 dark:border-gray-700">
    <x-button-link href="{{ route('admin.promotions.index') }}" variant="secondary">Cancel</x-button-link>
    <x-button type="submit" icon="fas fa-save">{{ $promotion ? 'Update Promotion' : 'Create Promotion' }}</x-button>
</div>
