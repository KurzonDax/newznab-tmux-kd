@extends('layouts.admin')

@section('content')
<div x-data="adminReleaseReports">
    <div class="space-y-6">
    <x-admin.card>
        <x-admin.page-header :title="$title" icon="fas fa-flag" subtitle="Manage release reports submitted by users.">
            <x-slot:actions>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('admin.release-reports', ['status' => 'pending']) }}"
                       class="px-3 py-1.5 rounded-full text-sm font-medium transition {{ $status === 'pending' ? 'bg-yellow-500 text-white' : 'bg-yellow-100 dark:bg-yellow-900 text-yellow-800 dark:text-yellow-200 hover:bg-yellow-200 dark:hover:bg-yellow-800' }}">
                        <i class="fas fa-clock mr-1"></i> Pending ({{ $statusCounts['pending'] }})
                    </a>
                    <a href="{{ route('admin.release-reports', ['status' => 'reviewed']) }}"
                       class="px-3 py-1.5 rounded-full text-sm font-medium transition {{ $status === 'reviewed' ? 'bg-accent-surface text-accent-on dark:bg-accent-surface-dark dark:text-accent-on-dark' : 'bg-primary-100 dark:bg-primary-900 text-primary-800 dark:text-primary-200 hover:bg-primary-200 dark:hover:bg-primary-800' }}">
                        <i class="fas fa-eye mr-1"></i> Reviewed ({{ $statusCounts['reviewed'] }})
                    </a>
                    <a href="{{ route('admin.release-reports', ['status' => 'resolved']) }}"
                       class="px-3 py-1.5 rounded-full text-sm font-medium transition {{ $status === 'resolved' ? 'bg-green-500 text-white' : 'bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200 hover:bg-green-200 dark:hover:bg-green-800' }}">
                        <i class="fas fa-check mr-1"></i> Resolved ({{ $statusCounts['resolved'] }})
                    </a>
                    <a href="{{ route('admin.release-reports', ['status' => 'dismissed']) }}"
                       class="px-3 py-1.5 rounded-full text-sm font-medium transition {{ $status === 'dismissed' ? 'bg-gray-500 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-600' }}">
                        <i class="fas fa-ban mr-1"></i> Dismissed ({{ $statusCounts['dismissed'] }})
                    </a>
                    <a href="{{ route('admin.release-reports', ['status' => 'all']) }}"
                       class="px-3 py-1.5 rounded-full text-sm font-medium transition {{ $status === 'all' ? 'bg-purple-500 text-white' : 'bg-purple-100 dark:bg-purple-900 text-purple-800 dark:text-purple-200 hover:bg-purple-200 dark:hover:bg-purple-800' }}">
                        <i class="fas fa-list mr-1"></i> All ({{ $statusCounts['total'] }})
                    </a>
                </div>
            </x-slot:actions>
        </x-admin.page-header>

        <!-- Reports Table -->
        @if($reportsList->count() > 0)
            <form id="bulk-action-form" method="POST" action="{{ route('admin.release-reports.bulk') }}" @submit="validateBulkAction($event)">
                @csrf
                <x-admin.action-bar>
                    <div class="flex flex-wrap items-center gap-2">
                        <x-admin.button type="button"
                                @click="selectAll()"
                                tone="gray"
                                icon="fas fa-check-square">
                            Select All
                        </x-admin.button>
                        <x-admin.button type="button"
                                @click="clearSelection()"
                                tone="gray"
                                icon="fas fa-square">
                            Clear Selection
                        </x-admin.button>
                        <span class="text-sm text-gray-600 dark:text-gray-400">
                            <span x-text="selectedCount"></span> selected
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <x-select width="compact" name="action">
                            <option value="">Bulk Actions</option>
                            <option value="reviewed">Mark as Reviewed</option>
                            <option value="resolve">Mark as Resolved</option>
                            <option value="dismiss">Dismiss Selected</option>
                            <option value="revert">Revert to Reviewed</option>
                            <option value="delete">Delete Releases & Resolve</option>
                        </x-select>
                        <x-admin.button type="submit" icon="fas fa-check">Apply</x-admin.button>
                    </div>
                </x-admin.action-bar>
            </form>

            <x-admin.data-table sticky>
                <x-slot:head>
                            <x-admin.th class="w-10">Select</x-admin.th>
                            <x-admin.th>ID</x-admin.th>
                            <x-admin.th>Release</x-admin.th>
                            <x-admin.th>Reporter</x-admin.th>
                            <x-admin.th>Reason</x-admin.th>
                            <x-admin.th>Response</x-admin.th>
                            <x-admin.th>Status</x-admin.th>
                            <x-admin.th>Date</x-admin.th>
                            <x-admin.th>Actions</x-admin.th>
                </x-slot:head>
                        @foreach($reportsList as $report)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <input type="checkbox"
                                           form="bulk-action-form"
                                           name="report_ids[]"
                                           value="{{ $report->id }}"
                                           @change="onCheckboxChange()"
                                           class="report-checkbox rounded border-gray-300 dark:border-gray-600 text-primary-600 focus:ring-primary-500 dark:bg-gray-700">
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200 font-mono">
                                    #{{ $report->id }}
                                </td>
                                <td class="px-4 py-4">
                                    <div class="max-w-md">
                                        @if($report->release)
                                            <a href="{{ url('/details/' . $report->release->guid) }}"
                                               target="_blank"
                                               class="text-primary-600 dark:text-primary-400 hover:text-primary-900 dark:hover:text-primary-300 font-medium text-sm break-all">
                                                {{ Str::limit($report->release->searchname, 80) }}
                                            </a>
                                            <div class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                                ID: {{ $report->releases_id }} | Size: {{ number_format($report->release->size / 1073741824, 2) }} GB
                                            </div>
                                        @else
                                            <span class="text-red-500 dark:text-red-400 text-sm">
                                                <i class="fas fa-exclamation-triangle mr-1"></i> Release Deleted
                                            </span>
                                            <div class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                                Original ID: {{ $report->releases_id }}
                                            </div>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <div class="text-sm text-gray-900 dark:text-gray-200">
                                        @if($report->user)
                                            {{ $report->user->username }}
                                        @else
                                            <span class="text-gray-500">Deleted User</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-4">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-orange-100 dark:bg-orange-900 text-orange-800 dark:text-orange-200">
                                        {{ $report->reason_label }}
                                    </span>
                                    @if($report->description)
                                        <button type="button"
                                                class="report-description-btn ml-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300"
                                                data-description="{{ $report->description }}"
                                                data-reason="{{ $report->reason_label }}"
                                                data-reporter="{{ $report->user ? $report->user->username : 'Unknown' }}"
                                                @click="showDescription($event.currentTarget.dataset.description, $event.currentTarget.dataset.reason, $event.currentTarget.dataset.reporter)"
                                                title="View description">
                                            <i class="fas fa-comment-dots"></i>
                                        </button>
                                    @endif
                                </td>
                                <td class="px-4 py-4">
                                    @if($report->response)
                                        <div class="max-w-xs space-y-1">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $report->response_is_public ? 'bg-primary-100 dark:bg-primary-900 text-primary-800 dark:text-primary-200' : 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200' }}">
                                                <i class="fas fa-reply mr-1"></i>
                                                {{ $report->response_is_public ? 'Public response' : 'Private note' }}
                                            </span>
                                            <p class="text-xs text-gray-700 dark:text-gray-300 break-words">{{ Str::limit($report->response, 90) }}</p>
                                            @if($report->responder && $report->responded_at)
                                                <div class="text-xs text-gray-500 dark:text-gray-400">
                                                    by {{ $report->responder->username }} at {{ $report->responded_at->format('M d, Y H:i') }}
                                                </div>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-xs text-gray-500 dark:text-gray-400">No response</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @php
                                        $statusColors = [
                                            'pending' => 'bg-yellow-100 dark:bg-yellow-900 text-yellow-800 dark:text-yellow-200',
                                            'reviewed' => 'bg-primary-100 dark:bg-primary-900 text-primary-800 dark:text-primary-200',
                                            'resolved' => 'bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200',
                                            'dismissed' => 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200',
                                        ];
                                        $statusIcons = [
                                            'pending' => 'fa-clock',
                                            'reviewed' => 'fa-eye',
                                            'resolved' => 'fa-check',
                                            'dismissed' => 'fa-ban',
                                        ];
                                    @endphp
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $statusColors[$report->status] ?? 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200' }}">
                                        <i class="fas {{ $statusIcons[$report->status] ?? 'fa-question' }} mr-1"></i>
                                        {{ ucfirst($report->status) }}
                                    </span>
                                    @if($report->reviewer && $report->reviewed_at)
                                        <div class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                            by {{ $report->reviewer->username }} at {{ $report->reviewed_at->format('M d, Y H:i') }}
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-600 dark:text-gray-400">
                                    {{ $report->created_at->format('M d, Y') }}
                                    <div class="text-xs">{{ $report->created_at->format('H:i') }}</div>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        @if($report->release && in_array($report->status, ['pending', 'reviewed']))
                                            <!-- Delete Release Button -->
                                            <form method="POST" action="{{ route('admin.release-reports.delete-release', $report->id) }}" class="inline"
                                                  x-data="confirmForm"
                                                  data-message="Are you sure you want to DELETE this release? This action cannot be undone."
                                                  data-title="Delete Release"
                                                  data-type="danger"
                                                  data-confirm-text="Delete"
                                                  @submit.prevent="submit()">
                                                @csrf
                                                <x-button type="submit"
                                                        variant="danger"
                                                        size="sm"
                                                        icon="fas fa-trash"
                                                        title="Delete Release">
                                                    Delete
                                                </x-button>
                                            </form>
                                        @endif

                                        @if(in_array($report->status, ['pending', 'reviewed'], true))
                                            @if($report->status === 'pending')
                                                <!-- Mark as Reviewed Button -->
                                                <form method="POST" action="{{ route('admin.release-reports.update-status', $report->id) }}" class="inline">
                                                    @csrf
                                                    <input type="hidden" name="status" value="reviewed">
                                                    <x-button type="submit"
                                                            size="sm"
                                                            icon="fas fa-eye"
                                                            title="Mark as Reviewed">
                                                        Reviewed
                                                    </x-button>
                                                </form>
                                            @else
                                                <!-- Mark as Resolved Button -->
                                                <form method="POST" action="{{ route('admin.release-reports.update-status', $report->id) }}" class="inline">
                                                    @csrf
                                                    <input type="hidden" name="status" value="resolved">
                                                    <x-button type="submit"
                                                            variant="success"
                                                            size="sm"
                                                            icon="fas fa-check"
                                                            title="Mark as Resolved">
                                                        Resolve
                                                    </x-button>
                                                </form>
                                            @endif

                                            <!-- Dismiss Button -->
                                            <form method="POST" action="{{ route('admin.release-reports.dismiss', $report->id) }}" class="inline">
                                                @csrf
                                                <x-button type="submit"
                                                        variant="secondary"
                                                        size="sm"
                                                        icon="fas fa-ban"
                                                        title="Dismiss Report">
                                                    Dismiss
                                                </x-button>
                                            </form>
                                        @elseif(!$report->release)
                                            <span class="text-xs text-gray-500 dark:text-gray-400">Release already deleted</span>
                                        @elseif(in_array($report->status, ['resolved', 'dismissed']))
                                            <!-- Revert Button for resolved/dismissed reports -->
                                            <button type="button"
                                                    class="revert-report-btn px-3 py-1.5 bg-orange-600 text-white rounded-lg hover:bg-orange-700 transition text-sm inline-flex items-center"
                                                    data-report-id="{{ $report->id }}"
                                                    data-report-status="{{ $report->status }}"
                                                    data-action-url="{{ route('admin.release-reports.revert', $report->id) }}"
                                                    @click="showRevert($event.currentTarget.dataset.actionUrl, $event.currentTarget.dataset.reportStatus)"
                                                    title="Revert to Reviewed for further action">
                                                <i class="fas fa-undo mr-1"></i> Revert
                                            </button>
                                             <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium {{ $statusColors[$report->status] ?? 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200' }}">
                                                 <i class="fas {{ $statusIcons[$report->status] ?? 'fa-question' }} mr-1"></i>
                                                 {{ ucfirst($report->status) }}
                                             </span>
                                        @else
                                             <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium {{ $statusColors[$report->status] ?? 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200' }}">
                                                 <i class="fas {{ $statusIcons[$report->status] ?? 'fa-question' }} mr-1"></i>
                                                 {{ ucfirst($report->status) }}
                                             </span>
                                        @endif

                                        <x-button type="button" size="sm"
                                                class="response-report-btn"
                                                data-action-url="{{ route('admin.release-reports.update-response', $report->id) }}"
                                                data-response="{{ e($report->response ?? '') }}"
                                                data-public="{{ $report->response_is_public ? '1' : '0' }}"
                                                @click="showResponse($event.currentTarget.dataset.actionUrl, $event.currentTarget.dataset.response, $event.currentTarget.dataset.public === '1')"
                                                title="{{ $report->response ? 'Edit response' : 'Add response' }}"
                                                icon="fas fa-reply">
                                            {{ $report->response ? 'Edit Response' : 'Add Response' }}
                                        </x-button>

                                        @if($report->release)
                                            <x-button-link href="{{ url('/details/' . $report->release->guid) }}"
                                               target="_blank"
                                               size="sm"
                                               icon="fas fa-external-link-alt"
                                               title="View Release">
                                            </x-button-link>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
            </x-admin.data-table>

            <!-- Pagination -->
            <x-admin.pagination :paginator="$reportsList->appends(['status' => $status])" />
        @else
            <x-admin.empty-state icon="fas fa-flag" title="No Reports Found">
                <p class="text-gray-500 dark:text-gray-400">
                    @if($status !== 'all')
                        No {{ $status }} reports at this time.
                        <a href="{{ route('admin.release-reports', ['status' => 'all']) }}" class="text-primary-600 dark:text-primary-400 hover:underline">View all reports</a>
                    @else
                        No release reports have been submitted yet.
                    @endif
                </p>
            </x-admin.empty-state>
        @endif
    </x-admin.card>
    </div>

<!-- Report Description Modal -->
<x-admin.dialog-shell id="reportDescriptionModal" show="descModalOpen" close="closeDescription" width="lg" icon="fas fa-comment-dots text-primary-500" title="Report Details">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-500 dark:text-gray-400 mb-1">Reason</label>
                    <p id="reportDescReason" x-text="descReason" class="text-gray-900 dark:text-gray-100 font-medium"></p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-500 dark:text-gray-400 mb-1">Reported By</label>
                    <p id="reportDescReporter" x-text="descReporter" class="text-gray-900 dark:text-gray-100"></p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-500 dark:text-gray-400 mb-1">Additional Details</label>
                    <div id="reportDescContent" x-text="descContent" class="p-4 bg-gray-50 dark:bg-gray-900 rounded-lg text-gray-700 dark:text-gray-300 whitespace-pre-wrap break-words max-h-64 overflow-y-auto"></div>
                </div>
            </div>

            <div class="mt-6 flex justify-end">
                <x-button type="button" variant="muted" class="report-desc-modal-close" @click="closeDescription()">
                    Close
                </x-button>
            </div>
</x-admin.dialog-shell>

<!-- Report Response Modal -->
<x-admin.dialog-shell id="reportResponseModal" show="responseModalOpen" close="closeResponse" width="2xl" icon="fas fa-reply text-indigo-500" title="Staff Response">
            <form id="reportResponseForm" x-ref="responseForm" method="POST" action="" @submit.prevent="submitResponse()">
                @csrf
                <div class="space-y-4">
                    <div>
                        <x-label for="reportResponseText">Response</x-label>
                        <x-textarea id="reportResponseText"
                                    name="response"
                                    rows="7"
                                    maxlength="2000"
                                    x-model="responseContent"
                                    class="w-full"
                                    placeholder="Write the staff response shown on the release details page..."></x-textarea>
                        <div class="mt-1 flex justify-between text-xs text-gray-500 dark:text-gray-400">
                            <span>Leave blank and save to clear the response.</span>
                            <span><span x-text="responseCharCount()"></span>/2000</span>
                        </div>
                    </div>

                    <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="hidden" name="response_is_public" value="0">
                        <input type="checkbox"
                               name="response_is_public"
                               value="1"
                               x-model="responseIsPublic"
                               class="mt-1 rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500 dark:bg-gray-700">
                        <span>
                            Show this response publicly on release details pages and enable the response badge on browse/search results.
                        </span>
                    </label>
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <x-button type="button" variant="muted" class="response-modal-close" @click="closeResponse()">
                        Cancel
                    </x-button>
                    <x-button type="submit" icon="fas fa-save">
                        Save Response
                    </x-button>
                </div>
            </form>
</x-admin.dialog-shell>

<!-- Revert Confirmation Modal -->
<x-admin.dialog-shell id="revertConfirmModal" show="revertModalOpen" close="closeRevert" width="md" icon="fas fa-undo text-orange-500" title="Confirm Revert">
            <div class="mb-6">
                <p class="text-sm text-gray-600 dark:text-gray-400 mb-3">
                    Are you sure you want to revert this <span id="revertReportStatus" x-text="revertStatus" class="font-semibold text-orange-600 dark:text-orange-400"></span> report back to <span class="font-semibold text-primary-600 dark:text-primary-400">Reviewed</span> status?
                </p>
                <p class="text-sm text-gray-500 dark:text-gray-500">
                    This will allow further action to be taken on the report if an issue was found with the release.
                </p>
            </div>

            <form id="revertConfirmForm" x-ref="revertForm" method="POST" action="" @submit.prevent="submitRevert()">
                @csrf
                <div class="flex justify-end gap-3">
                    <x-button type="button" variant="muted" class="revert-modal-close" @click="closeRevert()">
                        Cancel
                    </x-button>
                    <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-orange-600 rounded-lg hover:bg-orange-700 transition">
                        <i class="fas fa-undo mr-1"></i> Revert to Reviewed
                    </button>
                </div>
            </form>
</x-admin.dialog-shell>
</div>
@endsection
