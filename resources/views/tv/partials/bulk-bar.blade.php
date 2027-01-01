{{-- The floating selection bar of a list screen. $showCart (default true) shows Add to cart; the basket passes false. --}}
@php($showCart ??= true)
<div class="tv-bulk" x-show="selectedCount" x-cloak>
    <span><span x-text="selectedCount"></span> selected</span>
    <button type="button" class="tv-button" x-on:click="downloadSelected"><i class="fas fa-download" aria-hidden="true"></i>Download NZBs</button>
    @if($showCart)
    <button type="button" class="tv-button tv-button-secondary" x-on:click="addSelectedToCart"><i class="fas fa-cart-shopping" aria-hidden="true"></i>Add to cart</button>
    @endif
    <button type="button" class="tv-button tv-button-secondary" x-on:click="clearSelection">Clear selection</button>
</div>
