@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <!-- Header -->
        <x-admin.page-header :title="$title" icon="fas fa-user">
            <x-slot:actions>
                @if(!empty($user['id']))
                    <a href="{{ url('admin/user-role-history/' . $user['id']) }}" class="px-4 py-2 bg-purple-600 dark:bg-purple-700 text-white rounded-lg hover:bg-purple-700 dark:hover:bg-purple-800">
                        <i class="fas fa-history mr-2"></i>View Role History
                    </a>
                @endif
            </x-slot:actions>
        </x-admin.page-header>

        <!-- Error Messages -->
        @if(!empty($error))
            <div class="mx-6 mt-4 p-4 bg-red-50 dark:bg-red-900 border border-red-200 dark:border-red-700 rounded-lg">
                <p class="text-red-800 dark:text-red-200">
                    <i class="fas fa-exclamation-circle mr-2"></i>{{ $error }}
                </p>
            </div>
        @endif

        <!-- User Form -->
        <div class="p-6" x-data="adminUserEdit">
        <x-admin.form-errors />

        <form id="admin-user-edit-form" method="post" action="{{ url('admin/user-edit') }}">
            @csrf
            <input type="hidden" name="action" value="submit">
            @if(!empty($user['id']))
                <input type="hidden" name="id" value="{{ $user['id'] }}">
            @endif

            <div class="space-y-6">
                <!-- Username -->
                <div>
                    <x-label for="username">
                        Username <span class="text-red-500">*</span>
                    </x-label>
                    <x-input type="text"
                             id="username"
                             name="username"
                             value="{{ is_array($user) ? ($user['username'] ?? '') : ($user->username ?? '') }}"
                             required />
                </div>

                <!-- Email -->
                <div>
                    <x-label for="email">
                        Email <span class="text-red-500">*</span>
                    </x-label>
                    <x-input type="email"
                             id="email"
                             name="email"
                             value="{{ is_array($user) ? ($user['email'] ?? '') : ($user->email ?? '') }}"
                             required />
                </div>

                <!-- Password -->
                <div>
                    <x-label for="password">
                        Password @if(empty($user['id']))<span class="text-red-500">*</span>@endif
                    </x-label>
                    <div class="relative" x-data="passwordToggle">
                        <x-input type="password"
                                 x-ref="field"
                                 id="password"
                                 name="password"
                                 placeholder="{{ !empty($user['id']) ? 'Leave blank to keep current password' : '' }}"
                                 :required="empty($user['id'])"
                                 class="pr-12" />
                        <button type="button" class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200" @click="toggle">
                            <i class="fas" :class="iconClass()"></i>
                        </button>
                    </div>
                    @if(!empty($user['id']))
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Leave blank to keep the current password</p>
                    @endif
                </div>

                <!-- Role -->
                <div>
                    <x-label for="role">
                        Role <span class="text-red-500">*</span>
                    </x-label>
                    @if(!is_array($user) && !empty($user->pending_roles_id))
                        @php
                            $pendingRole = $user->pendingRole;
                        @endphp
                        <div class="mb-2 p-2 bg-primary-100 dark:bg-primary-900/30 border border-primary-300 dark:border-primary-700 rounded text-sm text-primary-800 dark:text-primary-200 flex items-center">
                            <i class="fas fa-info-circle mr-2"></i>
                            <span><strong>Note:</strong> This user has a pending role change to <strong>{{ $pendingRole->name ?? 'Unknown' }}</strong></span>
                        </div>
                    @endif
                    <x-select id="role"
                              name="role"
                              required>
                        @foreach($role_ids ?? [] as $index => $roleId)
                            <option value="{{ $roleId }}"
                                @selected((is_array($user) ? ($user['role'] ?? '') : ($user->roles->first()->id ?? '')) == $roleId)>
                                {{ $role_names[$roleId] ?? '' }}
                            </option>
                        @endforeach
                    </x-select>
                </div>

                @include('admin.users.partials.role-expiry')

                @include('admin.users.partials.pending-role')

                <!-- Role Stacking Option -->
                @if(!is_array($user) && !empty($user->rolechangedate) && \Carbon\Carbon::parse($user->rolechangedate)->isFuture())
                    <div class="border border-purple-300 dark:border-purple-600 rounded-lg p-4 bg-linear-to-br from-purple-50 via-purple-50 to-white dark:from-gray-800 dark:via-gray-800 dark:to-gray-700 shadow-sm">
                        <label class="flex items-center cursor-pointer group">
                            <input type="checkbox" name="stack_role" value="1" checked
                                   class="rounded border-gray-300 dark:border-gray-500 text-purple-600 dark:text-purple-500 shadow-sm focus:ring-2 focus:ring-purple-500 dark:focus:ring-purple-400 focus:border-purple-500 dark:focus:border-purple-400 bg-white dark:bg-gray-700">
                            <div class="ml-3 flex-1">
                                <span class="text-sm font-medium text-gray-900 dark:text-gray-100 group-hover:text-purple-700 dark:group-hover:text-purple-300 transition-colors">
                                    <i class="fas fa-layer-group mr-1 text-purple-600 dark:text-purple-400"></i>
                                    Stack role changes
                                </span>
                                <p class="text-xs text-gray-600 dark:text-gray-300 mt-1">
                                    When enabled, role changes will be queued to start after the current role expires. Uncheck to apply immediately.
                                </p>
                            </div>
                        </label>
                    </div>
                @endif

                @include('admin.users.partials.activity-stats')

                <!-- Invites -->
                <div>
                    <x-label for="invites">
                        Invites
                    </x-label>
                    <x-input type="number"
                             id="invites"
                             name="invites"
                             value="{{ is_array($user) ? ($user['invites'] ?? 0) : ($user->invites ?? 0) }}" />
                </div>

                <!-- Notes -->
                <div>
                    <x-label for="notes">
                        Notes
                    </x-label>
                    <x-textarea id="notes"
                                name="notes"
                                rows="4"
                                class="w-full">{{ is_array($user) ? ($user['notes'] ?? '') : ($user->notes ?? '') }}</x-textarea>
                </div>

                @include('admin.users.partials.view-preferences')

                <!-- Action Buttons -->
                <div class="flex gap-3 pt-4 border-t border-gray-200 dark:border-gray-700">
                    <x-button type="submit" form="admin-user-edit-form" icon="fas fa-save">Save User</x-button>
                    <x-button-link href="{{ url('admin/user-list') }}" variant="muted" icon="fas fa-times">Cancel</x-button-link>
                    @if(!is_array($user) && $user->exists)
                        <x-button
                            type="submit"
                            form="admin-user-edit-form"
                            variant="danger"
                            icon="fas fa-right-from-bracket"
                            formaction="{{ route('admin.login-sessions.expire-user', $user) }}"
                            formmethod="POST"
                            data-confirm="Expire every web login and trusted device for '{{ $user->username }}'?"
                        >Expire All Logins</x-button>
                    @endif
                </div>
        </div>
    </div>
</x-admin.card>
@endsection
