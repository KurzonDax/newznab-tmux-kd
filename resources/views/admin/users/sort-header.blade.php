{{-- Sortable user-list column header. Takes $key (the `ob` column prefix) and $label. --}}
<th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
    <a href="{{ url('admin/user-list?' . http_build_query(array_merge(request()->except('ob'), ['ob' => request('ob') === $key.'_asc' ? $key.'_desc' : $key.'_asc']))) }}" class="group inline-flex items-center hover:text-gray-700 dark:hover:text-gray-200">
        {{ $label }}
        @if(request('ob') === $key.'_asc')
            <i class="fas fa-sort-up ml-1"></i>
        @elseif(request('ob') === $key.'_desc')
            <i class="fas fa-sort-down ml-1"></i>
        @else
            <i class="fas fa-sort ml-1 opacity-50 group-hover:opacity-100"></i>
        @endif
    </a>
</th>
