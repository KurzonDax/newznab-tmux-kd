{{-- Period filter shared by the promotion statistics pages. Takes $action and $periodLabel; reads the page's $selectedPeriod, $startDate and $endDate. --}}
<x-admin.card class="p-6 mb-6">
    <form method="GET" action="{{ $action }}" class="flex flex-wrap gap-4 items-end" x-data="periodFilter({{ $selectedPeriod === 'custom' ? 'true' : 'false' }})" x-ref="periodForm">
        <div>
            <x-label>{{ $periodLabel }}</x-label>
            <x-select name="period" @change="onPeriodChange()">
                <option value="7days" @selected($selectedPeriod === '7days')>Last 7 Days</option>
                <option value="30days" @selected($selectedPeriod === '30days')>Last 30 Days</option>
                <option value="90days" @selected($selectedPeriod === '90days')>Last 90 Days</option>
                <option value="year" @selected($selectedPeriod === 'year')>Last Year</option>
                <option value="all" @selected($selectedPeriod === 'all')>All Time</option>
                <option value="custom" @selected($selectedPeriod === 'custom')>Custom Range</option>
            </x-select>
        </div>
        <div x-show="showCustom" x-cloak class="flex gap-4">
            <div>
                <x-label>Start Date</x-label>
                <x-input type="date" name="start_date" :value="$startDate ? formatDate($startDate) : ''" />
            </div>
            <div>
                <x-label>End Date</x-label>
                <x-input type="date" name="end_date" :value="formatDate($endDate)" />
            </div>
            <div>
                <x-button type="submit" icon="fas fa-filter">Apply</x-button>
            </div>
        </div>
    </form>
</x-admin.card>
