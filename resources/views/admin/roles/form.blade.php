{{-- Role add/edit fields. Included with ['role' => null] from add and ['role' => $role] from edit. --}}
@php
    $permissionBoxes = [
        ['canpreview', 'preview', 'Can Preview'],
        ['hideads', 'hideads', 'Hide Ads'],
        ['editrelease', 'edit release', 'Edit Release'],
        ['viewconsole', 'view console', 'View Console'],
        ['viewmovies', 'view movies', 'View Movies'],
        ['viewaudio', 'view audio', 'View Audio'],
        ['viewpc', 'view pc', 'View PC'],
        ['viewtv', 'view tv', 'View TV'],
        ['viewadult', 'view adult', 'View Adult'],
        ['viewbooks', 'view books', 'View Books'],
        ['viewother', 'view other', 'View Other'],
    ];
@endphp
<div class="space-y-6">
    <!-- Role Name -->
    <div>
        <x-label for="name">
            Role Name <span class="text-red-500">*</span>
        </x-label>
        <x-input type="text"
                 id="name"
                 name="name"
                 :value="$role !== null ? $role->name : null"
                 required />
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- API Requests -->
        <div>
            <x-label for="apirequests">
                API Requests per Day
            </x-label>
            <x-input type="number"
                     id="apirequests"
                     name="apirequests"
                     :value="$role !== null ? ($role->apirequests ?? 0) : 0" />
        </div>

        <!-- Download Requests -->
        <div>
            <x-label for="downloadrequests">
                Download Requests per Day
            </x-label>
            <x-input type="number"
                     id="downloadrequests"
                     name="downloadrequests"
                     :value="$role !== null ? ($role->downloadrequests ?? 0) : 0" />
        </div>

        <!-- Default Invites -->
        <div>
            <x-label for="defaultinvites">
                Default Invites
            </x-label>
            <x-input type="number"
                     id="defaultinvites"
                     name="defaultinvites"
                     :value="$role !== null ? ($role->defaultinvites ?? 0) : 0" />
        </div>

        <!-- Rate Limit -->
        <div>
            <x-label for="rate_limit">
                Rate Limit (requests per minute)
            </x-label>
            <x-input type="number"
                     id="rate_limit"
                     name="rate_limit"
                     :value="$role !== null ? ($role->rate_limit ?? 60) : 60" />
        </div>

        <!-- Donation -->
        <div>
            <x-label for="donation">
                Donation Amount
            </x-label>
            <x-input type="number"
                     id="donation"
                     name="donation"
                     :value="$role !== null ? ($role->donation ?? 0) : 0"
                     step="0.01" />
        </div>

        <!-- Add Years -->
        <div>
            <x-label for="addyears">
                Add Years (role duration)
            </x-label>
            <x-input type="number"
                     id="addyears"
                     name="addyears"
                     :value="$role !== null ? ($role->addyears ?? 0) : 0" />
        </div>

        @if($role !== null)
            <!-- Is Default -->
            <div>
                <x-label for="isdefault">
                    Default Role
                </x-label>
                <x-select id="isdefault"
                          name="isdefault">
                    @foreach($yesno_ids as $index => $value)
                        <option value="{{ $value }}" @selected(($role->isdefault ?? 0) == $value)>
                            {{ $yesno_names[$index] }}
                        </option>
                    @endforeach
                </x-select>
            </div>
        @endif
    </div>

    <!-- Permissions -->
    <div>
        <x-label>
            Permissions
        </x-label>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($permissionBoxes as [$inputKey, $permission, $label])
                <div class="flex items-center">
                    <input type="checkbox"
                           id="{{ $inputKey }}"
                           name="{{ $inputKey }}"
                           value="1"
                           @checked($role !== null && $role->hasPermissionTo($permission))
                           class="h-4 w-4 text-primary-600 dark:text-primary-400 focus:ring-primary-500 border-gray-300 dark:border-gray-600 rounded">
                    <label for="{{ $inputKey }}" class="ml-2 text-sm text-gray-700 dark:text-gray-300">{{ $label }}</label>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Action Buttons -->
    <div class="flex gap-3 pt-4 border-t border-gray-200 dark:border-gray-700">
        <x-button type="submit" icon="fas fa-save">{{ $role !== null ? 'Update Role' : 'Create Role' }}</x-button>
        <x-button-link href="{{ url('admin/role-list') }}" variant="muted" icon="fas fa-times">Cancel</x-button-link>
    </div>
</div>
