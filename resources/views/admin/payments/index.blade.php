@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.card>
        <x-admin.page-header :title="$title" icon="fas fa-credit-card">
        </x-admin.page-header>

        <x-admin.info-alert>
            BTCPay webhook records appear here after invoices are settled. Use filters to find a user or status.
        </x-admin.info-alert>

        <x-admin.filter-panel>
            <form method="get" action="{{ route('admin.payment-list') }}" class="space-y-4">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <x-label for="filter-username">Username</x-label>
                        <x-input type="text" name="username" id="filter-username" :value="$filters['username']"
                                 class="text-sm"
                                 placeholder="Contains…" />
                    </div>
                    <div>
                        <x-label for="filter-email">Email</x-label>
                        <x-input type="text" name="email" id="filter-email" :value="$filters['email']"
                                 class="text-sm"
                                 placeholder="Contains…" />
                    </div>
                    <div>
                        <x-label for="filter-payment-status">Payment status</x-label>
                        <x-select name="payment_status" id="filter-payment-status" class="text-sm">
                            <option value="">All</option>
                            @foreach($paymentStatuses as $ps)
                                <option value="{{ $ps }}" @selected($filters['payment_status'] === $ps)>{{ $ps }}</option>
                            @endforeach
                        </x-select>
                    </div>
                    <div>
                        <x-label for="filter-invoice-status">Invoice status</x-label>
                        <x-select name="invoice_status" id="filter-invoice-status" class="text-sm">
                            <option value="">All</option>
                            @foreach($invoiceStatuses as $is)
                                <option value="{{ $is }}" @selected($filters['invoice_status'] === $is)>{{ $is }}</option>
                            @endforeach
                        </x-select>
                    </div>
                    <div>
                        <x-label for="filter-start-date">From date</x-label>
                        <x-input type="date" name="start_date" id="filter-start-date" :value="$filters['start_date']" class="text-sm" />
                    </div>
                    <div>
                        <x-label for="filter-end-date">To date</x-label>
                        <x-input type="date" name="end_date" id="filter-end-date" :value="$filters['end_date']" class="text-sm" />
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <input type="hidden" name="sort" value="{{ $sort }}">
                    <input type="hidden" name="order" value="{{ $order }}">
                    <x-button type="submit" icon="fas fa-filter">Apply filters</x-button>
                    <x-button-link variant="muted" href="{{ route('admin.payment-list') }}">Reset</x-button-link>
                </div>
            </form>
        </x-admin.filter-panel>

        @if($summary->isNotEmpty())
            <div class="border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                <h3 class="mb-3 flex items-center text-sm font-semibold text-gray-700 dark:text-gray-200">
                    <i class="fas fa-chart-pie mr-2 text-primary-600 dark:text-primary-400"></i>
                    Summary by payment method
                    @if(!empty($filters['start_date']) || !empty($filters['end_date']))
                        <span class="ml-2 text-xs font-normal text-gray-500 dark:text-gray-400">
                            ({{ $filters['start_date'] ?: '…' }} &rarr; {{ $filters['end_date'] ?: '…' }})
                        </span>
                    @endif
                </h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="text-gray-500 dark:text-gray-400">
                            <tr>
                                <th class="py-1 pr-4 text-left font-medium">Method</th>
                                <th class="py-1 pr-4 text-right font-medium">Transactions</th>
                                <th class="py-1 pr-4 text-right font-medium">Invoice amount total</th>
                                <th class="py-1 text-right font-medium">Payment value total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($summary as $row)
                                <tr class="border-t border-gray-100 dark:border-gray-700">
                                    <td class="py-1 pr-4 font-medium text-gray-900 dark:text-gray-100">{{ $row->method }}</td>
                                    <td class="py-1 pr-4 text-right text-gray-700 dark:text-gray-300">{{ number_format((int) $row->tx_count) }}</td>
                                    <td class="py-1 pr-4 text-right text-gray-700 dark:text-gray-300">{{ rtrim(rtrim(number_format((float) $row->invoice_total, 8, '.', ''), '0'), '.') ?: '0' }}</td>
                                    <td class="py-1 text-right text-gray-700 dark:text-gray-300">{{ rtrim(rtrim(number_format((float) $row->value_total, 8, '.', ''), '0'), '.') ?: '0' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="border-t-2 border-gray-300 font-semibold dark:border-gray-600">
                            <tr>
                                <td class="py-1 pr-4 text-gray-900 dark:text-gray-100">Total</td>
                                <td class="py-1 pr-4 text-right text-gray-900 dark:text-gray-100">{{ number_format($summaryTotals['tx_count']) }}</td>
                                <td class="py-1 pr-4 text-right text-gray-900 dark:text-gray-100">{{ rtrim(rtrim(number_format($summaryTotals['invoice_total'], 8, '.', ''), '0'), '.') ?: '0' }}</td>
                                <td class="py-1 text-right text-gray-900 dark:text-gray-100">{{ rtrim(rtrim(number_format($summaryTotals['value_total'], 8, '.', ''), '0'), '.') ?: '0' }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                    Totals are summed across the currently filtered payments. Currency is implied by the payment method.
                </p>
            </div>
        @endif

        @if($payments->count() > 0)
            <x-admin.data-table>
                <x-slot:head>
                    @php
                        $sortIcons = [
                            'numeric' => ['asc' => 'fas fa-sort-numeric-down text-xs', 'desc' => 'fas fa-sort-numeric-down-alt text-xs'],
                            'alpha' => ['asc' => 'fas fa-sort-alpha-down text-xs', 'desc' => 'fas fa-sort-alpha-down-alt text-xs'],
                        ];
                        $paymentColumns = [
                            ['label' => 'ID', 'sort' => 'id', 'icons' => 'numeric', 'align' => 'center', 'width' => '16'],
                            ['label' => 'Date', 'sort' => 'created_at', 'icons' => 'numeric', 'align' => 'left', 'width' => null],
                            ['label' => 'Username', 'sort' => 'username', 'icons' => 'alpha', 'align' => 'left', 'width' => null],
                            ['label' => 'Email', 'sort' => 'email', 'icons' => 'alpha', 'align' => 'left', 'width' => null],
                            ['label' => 'Item', 'sort' => null, 'icons' => null, 'align' => 'left', 'width' => null],
                            ['label' => 'Order ID', 'sort' => 'order_id', 'icons' => 'alpha', 'align' => 'left', 'width' => null],
                            ['label' => 'Amount', 'sort' => 'invoice_amount', 'icons' => 'numeric', 'align' => 'left', 'width' => null],
                            ['label' => 'Method', 'sort' => null, 'icons' => null, 'align' => 'left', 'width' => null],
                            ['label' => 'Pay. status', 'sort' => 'payment_status', 'icons' => 'alpha', 'align' => 'left', 'width' => null],
                            ['label' => 'Inv. status', 'sort' => 'invoice_status', 'icons' => 'alpha', 'align' => 'left', 'width' => null],
                        ];
                    @endphp
                    @foreach($paymentColumns as $column)
                        @if($column['sort'] === null)
                            <x-admin.th>{{ $column['label'] }}</x-admin.th>
                        @else
                            <x-admin.th :align="$column['align']" :width="$column['width']">
                                <div class="{{ $column['align'] === 'center' ? 'flex items-center justify-center gap-2' : 'flex items-center gap-2' }}">
                                    <span>{{ $column['label'] }}</span>
                                    <div class="flex flex-col gap-0.5">
                                        @foreach(['asc' => 'Sort Ascending', 'desc' => 'Sort Descending'] as $direction => $directionTitle)
                                            <a href="{{ request()->fullUrlWithQuery(['sort' => $column['sort'], 'order' => $direction, 'page' => null]) }}" class="text-gray-400 hover:text-primary-600 dark:hover:text-primary-400 {{ ($sort === $column['sort'] && $order === $direction) ? 'text-primary-600 dark:text-primary-400' : '' }}" title="{{ $directionTitle }}">
                                                <i class="{{ $sortIcons[$column['icons']][$direction] }}"></i>
                                            </a>
                                        @endforeach
                                    </div>
                                </div>
                            </x-admin.th>
                        @endif
                    @endforeach
                </x-slot:head>

                @foreach($payments as $payment)
                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        <td class="px-6 py-4 whitespace-nowrap text-center text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $payment->id }}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700 dark:text-gray-300">
                            {{ $payment->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '—' }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">{{ $payment->username }}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600 dark:text-gray-400">{{ $payment->email }}</td>
                        <td class="px-6 py-4 text-sm text-gray-700 dark:text-gray-300 max-w-xs truncate" title="{{ $payment->item_description }}">{{ Str::limit($payment->item_description, 48) }}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-mono text-gray-600 dark:text-gray-400">{{ Str::limit($payment->order_id, 24) }}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">{{ $payment->invoice_amount }}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600 dark:text-gray-400">{{ Str::limit($payment->payment_method, 20) }}</td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if(strcasecmp((string) $payment->payment_status, \App\Models\Payment::PAYMENT_STATUS_SETTLED) === 0)
                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200">
                                    {{ $payment->payment_status }}
                                </span>
                            @else
                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-amber-100 dark:bg-amber-900 text-amber-800 dark:text-amber-200">
                                    {{ $payment->payment_status }}
                                </span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @php
                                $inv = $payment->invoice_status ?? \App\Models\Payment::INVOICE_STATUS_PENDING;
                            @endphp
                            @if(strcasecmp((string) $inv, \App\Models\Payment::INVOICE_STATUS_SETTLED) === 0)
                                <x-admin.badge tone="green">
                                    {{ $inv }}
                                </x-admin.badge>
                            @else
                                <x-admin.badge tone="yellow">
                                    {{ $inv }}
                                </x-admin.badge>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-admin.data-table>

            <div class="mt-4 px-6">
                {{ $payments->withQueryString()->links() }}
            </div>

            <div class="border-t border-gray-200 bg-gray-50 px-6 py-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm text-gray-600 dark:text-gray-400">
                    <span>Total: <strong class="text-gray-900 dark:text-gray-100">{{ $payments->total() }}</strong> payments (this filter)</span>
                </div>
            </div>
        @else
            <x-empty-state
                icon="fas fa-credit-card"
                title="No payments found"
                message="No payment records match your filters, or none have been recorded yet."
                :actionUrl="route('admin.payment-list')"
                actionLabel="Clear filters"
                actionIcon="fas fa-redo"
            />
        @endif
    </x-admin.card>
</div>
@endsection
