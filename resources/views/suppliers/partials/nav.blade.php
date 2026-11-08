{{-- The pages of the Suppliers menu. --}}
<nav class="seg seg-page mb-3" aria-label="Suppliers">
    <a href="{{ route('suppliers.index') }}" class="{{ request()->routeIs('suppliers.*') ? 'active' : '' }}">Dashboard</a>
    <a href="{{ route('challans.index') }}" class="{{ request()->routeIs('challans.*') ? 'active' : '' }}">Challan</a>
    <a href="{{ route('purchases.index') }}" class="{{ request()->routeIs('purchases.*') ? 'active' : '' }}">Purchases and dues</a>
</nav>
