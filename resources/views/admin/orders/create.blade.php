@extends('layouts.admin')

@section('title', 'Create Order')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<style>
    .map-box {
        height: 280px;
        border-radius: 0.75rem;
        border: 1px solid #e2e8f0;
        z-index: 1;
    }
    .search-results {
        position: absolute;
        left: 0; right: 0;
        z-index: 1000;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 0.5rem;
        max-height: 220px;
        overflow-y: auto;
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12);
        display: none;
    }
    .search-results .list-group-item {
        cursor: pointer;
        border: 0;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.875rem;
    }
    .search-results .list-group-item:hover {
        background: #f8fafc;
    }
    .coord-readonly {
        background: #f8fafc;
        font-family: ui-monospace, monospace;
        font-size: 0.85rem;
    }
</style>
@endpush

@section('content')
<div class="admin-page-heading">
    <div>
        <h1>Create order</h1>
        <p class="text-muted mb-0">Add the customer, items, payment, and delivery details.</p>
    </div>
    <a href="{{ route('admin.orders.index') }}" class="btn btn-outline-secondary"><x-admin.icon name="arrow-left" class="me-1" /> Orders</a>
</div>

@if($errors->any())
<div class="alert alert-danger">
    <ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
</div>
@endif

<form method="POST" action="{{ route('admin.orders.store') }}" id="orderForm" enctype="multipart/form-data">
    @csrf

@php
    $products = [
        'Al Monal GOLD Perfume' => 89,
        'Al Monal OUD Perfume' => 89,
        'Al Monal QUEEN Perfume' => 89,
        'Al Monal SAFI Perfume' => 89,
        'Al Monal V.I.P Perfume' => 89,
        'Al Monal Special Gift Box' => 267,
    ];
@endphp


    {{-- Customer --}}
    <div class="card mb-3">
        <div class="card-body">
            <h5 class="mb-3">Customer Details</h5>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Customer Name <span class="text-danger">*</span></label>
                    <input type="text" name="customer_name" class="form-control" value="{{ old('customer_name') }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Customer Phone <span class="text-danger">*</span></label>
                    <input type="text" name="customer_phone" class="form-control" value="{{ old('customer_phone') }}" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Notes (optional)</label>
                    <textarea name="customer_notes" class="form-control" rows="2">{{ old('customer_notes') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    {{-- Items --}}
    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">Order Items</h5>
                <button type="button" class="btn btn-sm btn-outline-primary" id="addItem">
                    <x-admin.icon name="plus-lg" /> Add Item
                </button>
            </div>
            <div id="itemsBox">
                <div class="row g-2 item-row mb-2 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label">Product name</label>
                        <select name="items[0][name]" class="form-select product-select" required>
                            <option value="">Select product</option>
                            @foreach($products as $pname => $pprice)
                                <option value="{{ $pname }}" data-price="{{ $pprice }}" @selected(old('items.0.name', 'Al Monal GOLD Perfume') === $pname)>{{ $pname }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Unit price</label>
                        <input type="number" step="0.01" min="0" name="items[0][unit_price]" class="form-control item-price" placeholder="89.00" required value="{{ old('items.0.unit_price', 89) }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Qty</label>
                        <input type="number" min="1" name="items[0][quantity]" class="form-control item-qty" required value="{{ old('items.0.quantity', 1) }}">
                    </div>
                    <div class="col-md-2">
                        <button type="button" class="btn btn-outline-danger w-100 remove-item" disabled>Remove</button>
                    </div>
                </div>
            </div>
            <hr>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Shipping</label>
                    <input type="number" step="0.01" min="0" name="shipping" id="shipping" class="form-control" value="{{ old('shipping', 11) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Currency</label>
                    <input type="text" name="currency" class="form-control" value="{{ old('currency', 'SAR') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Total (auto)</label>
                    <div class="form-control bg-light fw-semibold text-dark" id="liveTotal">SAR 0.00</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Payment --}}
    <div class="card mb-3">
        <div class="card-body">
            <h5 class="mb-3">Payment</h5>
            <div class="d-flex flex-wrap gap-4">
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="payment_type" id="payClear" value="clear" {{ old('payment_type') === 'clear' ? 'checked' : '' }}>
                    <label class="form-check-label" for="payClear">
                        <strong>Slip / Online</strong> <span class="text-muted">— already paid in full</span>
                    </label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="payment_type" id="payCod" value="cod" {{ old('payment_type', 'cod') === 'cod' ? 'checked' : '' }}>
                    <label class="form-check-label" for="payCod">
                        <strong>COD</strong> <span class="text-muted">— collect on delivery</span>
                    </label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="payment_type" id="paySplit" value="split" @checked(old('payment_type') === 'split')>
                    <label class="form-check-label" for="paySplit"><strong>Split Payment</strong></label>
                </div>
            </div>
            <div id="splitFields" class="row g-3 mt-1" @if(old('payment_type') !== 'split') hidden @endif>
                <div class="col-sm-6">
                    <label for="onlineAmount" class="form-label">Amount paid by slip</label>
                    <input id="onlineAmount" name="online_amount" type="number" min="0.01" step="0.01"
                           class="form-control" value="{{ old('online_amount') }}">
                </div>
                <div class="col-sm-6">
                    <label for="cashDue" class="form-label">COD to collect</label>
                    <output id="cashDue" class="form-control bg-light">—</output>
                </div>
            </div>
            <div id="slipField" class="mt-3" @if(!in_array(old('payment_type'), ['clear', 'split'])) hidden @endif>
                <label for="paymentSlip" class="form-label">Payment slip (optional)</label>
                <input id="paymentSlip" name="payment_slip" type="file" accept="image/*" class="form-control">
            </div>
        </div>
    </div>

        {{-- Pickup fixed (section hidden temporarily) --}}
    <input type="hidden" name="pickup_address" id="pickup_address" value="{{ old('pickup_address', 'Al Monal Perfume, 8036 Al Imam Turki Ibn Abd Allah Ibn Muhammad, Umm Salim, 4798, RBGH4798, Riyadh 12744, Saudi Arabia') }}">
    <input type="hidden" name="pickup_lat" id="pickup_lat" value="{{ old('pickup_lat', '24.63094339924832') }}">
    <input type="hidden" name="pickup_lng" id="pickup_lng" value="{{ old('pickup_lng', '46.70285323642397') }}">

{{-- Destination --}}
    <div class="card mb-3">
        <div class="card-body">
            <h5 class="mb-3"><x-admin.icon name="geo-alt" class="text-danger" /> Destination</h5>

            <div class="mb-3">
                <label for="destinationCity" class="form-label">Destination city <span class="text-danger">*</span></label>
                <select id="destinationCity" name="city_id" class="form-select" required>
                    <option value="">Select city</option>
                    @foreach(($cities ?? []) as $city)
                        <option value="{{ $city->id }}" @selected((string) old('city_id') === (string) $city->id)>{{ $city->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="mb-3">
                <label for="assignedRider" class="form-label">Assign Rider <span class="text-muted">(optional)</span></label>
                <select name="rider_id" id="assignedRider" class="form-select">
                    <option value="">Leave available for riders to accept</option>
                    <optgroup id="matchingRiders" label="Serves selected city" hidden></optgroup>
                    <optgroup id="otherRiders" label="Other riders">
                        @foreach($riders as $rider)
                            <option value="{{ $rider->id }}" data-cities="{{ implode(',', $rider->cities->modelKeys()) }}"
                                    @selected((string) old('rider_id') === (string) $rider->id)>
                                {{ $rider->user?->name ?? 'Rider #' . $rider->id }} ({{ ucfirst($rider->status) }})
                            </option>
                        @endforeach
                    </optgroup>
                </select>
                <div class="form-text">Riders who serve the destination city appear first.</div>
            </div>

            <div class="mb-3 position-relative">
                <label class="form-label">Search place</label>
                <div class="input-group">
                    <input type="text" id="dest_search" class="form-control" placeholder="e.g. Dubai Mall" autocomplete="off">
                    <button type="button" class="btn btn-outline-secondary" id="dest_search_btn" aria-label="Search for a destination">
                        <x-admin.icon name="search" />
                    </button>
                </div>
                <div id="dest_results" class="search-results list-group"></div>
            </div>
            <div class="mb-3">
                <label class="form-label">Google Maps link <span class="text-muted small">(optional)</span></label>
                <div class="input-group">
                    <input type="url" id="dest_maps_link" class="form-control" placeholder="https://maps.app.goo.gl/..." autocomplete="off">
                    <button type="button" class="btn btn-outline-danger" id="dest_maps_btn">
                        <x-admin.icon name="link-45deg" /> Use link
                    </button>
                </div>
                <div class="form-text">Paste Google Maps share link — address + lat/lng auto fill.</div>
            </div>
            <div class="mb-3">
                <label class="form-label">Delivery Address <span class="text-danger">*</span></label>
                <input type="text" name="destination_address" id="destination_address" class="form-control" value="{{ old('destination_address') }}" required>
            </div>
            <div id="dest_map" class="map-box mb-3"></div>
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Latitude</label>
                    <input type="text" name="destination_lat" id="destination_lat" class="form-control" value="{{ old('destination_lat') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Longitude</label>
                    <input type="text" name="destination_lng" id="destination_lng" class="form-control" value="{{ old('destination_lng') }}">
                </div>
                <div class="col-md-4">
                    <button type="button" class="btn btn-outline-dark w-100" id="copy_dest_coords">
                        <x-admin.icon name="clipboard" /> Copy coordinates
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="admin-order-submit">
        <div class="me-auto admin-submit-total">
            <span class="small text-muted">Order total</span>
            <strong id="orderSubmitTotal">—</strong>
        </div>
        <button type="submit" class="btn btn-primary order-2" id="btnCreateOrder">
            <x-admin.icon name="check-lg" /> Create Order
        </button>
        <a href="{{ route('admin.orders.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
@endsection

@push('scripts')
<script>
document.getElementById('orderForm')?.addEventListener('submit', function (e) {
    const btn = document.getElementById('btnCreateOrder');
    if (btn && btn.dataset.submitting === '1') {
        e.preventDefault();
        return false;
    }
    if (btn) {
        btn.dataset.submitting = '1';
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving…';
    }
});
</script>

<script>
(function () {
    // ---- Order items total ----
    let itemIndex = 1;
    const PRODUCTS = [
        { name: 'Al Monal GOLD Perfume', price: 89 },
        { name: 'Al Monal OUD Perfume', price: 89 },
        { name: 'Al Monal QUEEN Perfume', price: 89 },
        { name: 'Al Monal SAFI Perfume', price: 89 },
        { name: 'Al Monal V.I.P Perfume', price: 89 },
        { name: 'Al Monal Special Gift Box', price: 267 },
    ];

    function productOptionsHtml(selected) {
        let html = '<option value="">Select product</option>';
        PRODUCTS.forEach(p => {
            const sel = selected === p.name ? ' selected' : '';
            html += `<option value="${p.name}" data-price="${p.price}"${sel}>${p.name}</option>`;
        });
        return html;
    }

    function bindProductSelect(row) {
        const sel = row.querySelector('.product-select');
        const price = row.querySelector('.item-price');
        if (!sel || !price) return;
        sel.addEventListener('change', () => {
            const opt = sel.options[sel.selectedIndex];
            if (opt && opt.dataset.price) {
                price.value = opt.dataset.price;
                recalc();
            }
        });
    }

    document.querySelectorAll('.item-row').forEach(bindProductSelect);

    document.getElementById('addItem').addEventListener('click', () => {
        const box = document.getElementById('itemsBox');
        const row = document.createElement('div');
        row.className = 'row g-2 item-row mb-2 align-items-end';
        row.innerHTML = `
            <div class="col-md-5">
                <label class="form-label">Product name</label>
                <select name="items[${itemIndex}][name]" class="form-select product-select" required>
                    ${productOptionsHtml('')}
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Unit price</label>
                <input type="number" step="0.01" min="0" name="items[${itemIndex}][unit_price]" class="form-control item-price" placeholder="89.00" required value="89">
            </div>
            <div class="col-md-2">
                <label class="form-label">Qty</label>
                <input type="number" min="1" name="items[${itemIndex}][quantity]" class="form-control item-qty" value="1" required>
            </div>
            <div class="col-md-2">
                <button type="button" class="btn btn-outline-danger w-100 remove-item">Remove</button>
            </div>`;
        box.appendChild(row);
        bindProductSelect(row);
        itemIndex++;
        recalc();
    });
    document.getElementById('itemsBox').addEventListener('click', e => {
        if (e.target.classList.contains('remove-item')) {
            if (document.querySelectorAll('.item-row').length > 1) {
                e.target.closest('.item-row').remove();
                recalc();
            }
        }
    });
    document.getElementById('orderForm').addEventListener('input', recalc);
    const onlineAmount = document.getElementById('onlineAmount');
    const splitFields = document.getElementById('splitFields');
    const paymentSlip = document.getElementById('paymentSlip');
    const slipField = document.getElementById('slipField');
    document.querySelectorAll('input[name="payment_type"]').forEach(input => input.addEventListener('change', recalc));

    function recalc() {
        let sub = 0;
        document.querySelectorAll('.item-row').forEach(row => {
            const p = parseFloat(row.querySelector('.item-price')?.value) || 0;
            const q = parseInt(row.querySelector('.item-qty')?.value) || 0;
            sub += Math.round(p * q * 100);
        });
        const ship = parseFloat(document.getElementById('shipping').value) || 0;
        const total = sub + Math.round(ship * 100);
        const currency = document.querySelector('[name="currency"]').value.trim() || 'SAR';
        const formatMoney = cents => currency + ' ' + (cents / 100).toFixed(2);
        const formattedTotal = formatMoney(total);
        document.getElementById('liveTotal').textContent = formattedTotal;
        document.getElementById('orderSubmitTotal').textContent = formattedTotal;

        const split = document.getElementById('paySplit').checked;
        const showSlip = split || document.getElementById('payClear').checked;
        splitFields.hidden = !split;
        slipField.hidden = !showSlip;
        onlineAmount.disabled = !split;
        onlineAmount.required = split;
        onlineAmount.max = ((total - 1) / 100).toFixed(2);
        paymentSlip.disabled = !showSlip;

        const paid = Math.round(onlineAmount.valueAsNumber * 100);
        document.getElementById('cashDue').textContent = split && paid > 0 && paid < total
            ? formatMoney(total - paid) : '—';
    }
    recalc();

    const destinationCity = document.querySelector('[name="city_id"]');
    const matchingRiders = document.getElementById('matchingRiders');
    const otherRiders = document.getElementById('otherRiders');
    const riderOptions = Array.from(document.querySelectorAll('#assignedRider option[data-cities]'));

    function groupRiders() {
        const picker = document.getElementById('assignedRider');
        const selectedRider = picker.value;
        riderOptions.forEach(option => {
            const servesCity = destinationCity.value && option.dataset.cities.split(',').includes(destinationCity.value);
            (servesCity ? matchingRiders : otherRiders).appendChild(option);
        });
        matchingRiders.hidden = matchingRiders.children.length === 0;
        otherRiders.hidden = otherRiders.children.length === 0;
        picker.value = selectedRider;
    }

    destinationCity.addEventListener('change', groupRiders);
    groupRiders();

})();
</script>
<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
(function () {
    if (typeof L === 'undefined') return;

    // ---- Leaflet + Nominatim helpers ----
    const DEFAULT_CENTER = [24.63094339924832, 46.70285323642397]; // Al Monal Perfume, Umm Salim
    const DEFAULT_ZOOM = 15;

    const MAPS_RESOLVE_URL = @json(route('admin.orders.resolveMaps'));
    const MAPS_CSRF = @json(csrf_token());

    async function resolveMapsLink(url) {
        const res = await fetch(MAPS_RESOLVE_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': MAPS_CSRF,
            },
            body: JSON.stringify({ url }),
        });
        let body = {};
        try { body = await res.json(); } catch (_) {}
        if (!res.ok || !body.success) {
            const msg = (body && body.message) ? body.message : ('HTTP ' + res.status + ' — could not resolve map link');
            throw new Error(msg);
        }
        return body.data;
    }

    function bindMapsLink(inputId, btnId, addressId, latId, lngId, picker) {
        const btn = document.getElementById(btnId);
        const input = document.getElementById(inputId);
        if (!btn || !input) return;
        btn.addEventListener('click', async () => {
            const url = (input.value || '').trim();
            if (!url) {
                alert('Paste a Google Maps link first');
                return;
            }
            const oldHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
            try {
                const data = await resolveMapsLink(url);
                document.getElementById(addressId).value = data.address || '';
                document.getElementById(latId).value = data.lat;
                document.getElementById(lngId).value = data.lng;
                if (picker && typeof picker.setPoint === 'function') {
                    picker.setPoint(data.lat, data.lng, data.address || null, true);
                }
            } catch (e) {
                alert(e.message || 'Failed to resolve link');
            } finally {
                btn.disabled = false;
                btn.innerHTML = oldHtml;
            }
        });
    }


    function createPicker(opts) {
        const map = L.map(opts.mapId).setView(DEFAULT_CENTER, DEFAULT_ZOOM);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap'
        }).addTo(map);

        let marker = null;

        function setPoint(lat, lng, address, moveView) {
            lat = parseFloat(lat);
            lng = parseFloat(lng);
            if (Number.isNaN(lat) || Number.isNaN(lng)) return;

            document.getElementById(opts.latId).value = lat.toFixed(7);
            document.getElementById(opts.lngId).value = lng.toFixed(7);
            if (address) {
                document.getElementById(opts.addressId).value = address;
            }

            if (marker) {
                marker.setLatLng([lat, lng]);
            } else {
                marker = L.marker([lat, lng], { draggable: true }).addTo(map);
                marker.on('dragend', function () {
                    const p = marker.getLatLng();
                    setPoint(p.lat, p.lng, null, false);
                    reverseGeocode(p.lat, p.lng, opts.addressId);
                });
            }
            if (opts.fixedView) {
                // Pickup: keep fixed zoom, no jump-zoom
                map.setView([lat, lng], opts.fixedZoom || DEFAULT_ZOOM, { animate: false });
            } else if (moveView !== false) {
                map.setView([lat, lng], 16);
            }
        }

        // Click on map
        map.on('click', function (e) {
            setPoint(e.latlng.lat, e.latlng.lng, null, false);
            reverseGeocode(e.latlng.lat, e.latlng.lng, opts.addressId);
        });

        // Restore old values
        const oldLat = document.getElementById(opts.latId).value;
        const oldLng = document.getElementById(opts.lngId).value;
        if (oldLat && oldLng) {
            setPoint(oldLat, oldLng, null, true);
        }

        // Search
        const searchInput = document.getElementById(opts.searchId);
        const resultsBox = document.getElementById(opts.resultsId);
        let debounceTimer = null;

        function hideResults() {
            resultsBox.style.display = 'none';
            resultsBox.innerHTML = '';
        }

        async function runSearch(q) {
            q = (q || '').trim();
            if (q.length < 3) {
                hideResults();
                return;
            }
            resultsBox.innerHTML = '<div class="list-group-item text-muted">Searching…</div>';
            resultsBox.style.display = 'block';
            try {
                const url = 'https://nominatim.openstreetmap.org/search?format=json&addressdetails=1&limit=6&q='
                    + encodeURIComponent(q);
                const res = await fetch(url, {
                    headers: { 'Accept': 'application/json' }
                });
                const data = await res.json();
                if (!data.length) {
                    resultsBox.innerHTML = '<div class="list-group-item text-muted">No results</div>';
                    return;
                }
                resultsBox.innerHTML = '';
                data.forEach(item => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'list-group-item list-group-item-action';
                    btn.textContent = item.display_name;
                    btn.addEventListener('click', () => {
                        setPoint(item.lat, item.lon, item.display_name, true);
                        searchInput.value = item.display_name;
                        hideResults();
                    });
                    resultsBox.appendChild(btn);
                });
            } catch (err) {
                resultsBox.innerHTML = '<div class="list-group-item text-danger">Search failed. Try again.</div>';
            }
        }

        searchInput.addEventListener('input', () => {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => runSearch(searchInput.value), 450);
        });
        searchInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(debounceTimer);
                runSearch(searchInput.value);
            }
        });
        document.getElementById(opts.searchBtnId).addEventListener('click', () => {
            clearTimeout(debounceTimer);
            runSearch(searchInput.value);
        });
        document.addEventListener('click', (e) => {
            if (!resultsBox.contains(e.target) && e.target !== searchInput) {
                hideResults();
            }
        });

        // Copy coords
        document.getElementById(opts.copyBtnId).addEventListener('click', async () => {
            const lat = document.getElementById(opts.latId).value;
            const lng = document.getElementById(opts.lngId).value;
            if (!lat || !lng) {
                alert('Pehle location select karein');
                return;
            }
            const text = lat + ', ' + lng;
            try {
                await navigator.clipboard.writeText(text);
                const btn = document.getElementById(opts.copyBtnId);
                const old = btn.innerHTML;
                btn.innerHTML = '<i aria-hidden="true" class="bi bi-check2"></i> Copied';
                setTimeout(() => { btn.innerHTML = old; }, 1500);
            } catch (_) {
                prompt('Copy coordinates:', text);
            }
        });

        // Invalidate size after layout (Bootstrap cards)
        setTimeout(() => map.invalidateSize(), 200);
        return { map, setPoint };
    }

    async function reverseGeocode(lat, lng, addressId) {
        try {
            const url = 'https://nominatim.openstreetmap.org/reverse?format=json&lat=' + lat + '&lon=' + lng;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (data && data.display_name) {
                document.getElementById(addressId).value = data.display_name;
            }
        } catch (_) {}
    }

    const pickupPicker = null;

    const destPicker = createPicker({
        mapId: 'dest_map',
        latId: 'destination_lat',
        lngId: 'destination_lng',
        addressId: 'destination_address',
        searchId: 'dest_search',
        searchBtnId: 'dest_search_btn',
        resultsId: 'dest_results',
        copyBtnId: 'copy_dest_coords',
    });

    // Default pickup marker (editable lat/lng)

    function bindManualCoords(latId, lngId, picker) {
        const sync = () => {
            const lat = parseFloat(document.getElementById(latId).value);
            const lng = parseFloat(document.getElementById(lngId).value);
            if (!isNaN(lat) && !isNaN(lng)) {
                picker.setPoint(lat, lng, null, true);
            }
        };
        document.getElementById(latId).addEventListener('change', sync);
        document.getElementById(lngId).addEventListener('change', sync);
    }
    bindManualCoords('destination_lat', 'destination_lng', destPicker);

    bindMapsLink('dest_maps_link', 'dest_maps_btn', 'destination_address', 'destination_lat', 'destination_lng', destPicker);
})();
</script>
@endpush
