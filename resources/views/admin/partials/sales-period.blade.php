@php
    $selected = old('period', request('period', request()->hasAny(['date_from', 'date_to']) ? 'custom' : 'week'));
    $fields = [
        ['day', 'day', 'Sales date', 'date', $filters['date_to']],
        ['month', 'month', 'Sales month', 'month', substr($filters['date_to'], 0, 7)],
        ['custom', 'date_from', 'From date', 'date', $filters['date_from']],
        ['custom', 'date_to', 'To date', 'date', $filters['date_to']],
    ];
@endphp
<div class="col-sm-6 col-xl-3">
    <label class="form-label" for="sales-period">Reporting period</label>
    <select id="sales-period" class="form-select" name="period">
        @foreach(['day' => 'Single day', 'week' => 'Last 7 days', 'month' => 'Calendar month', 'custom' => 'Custom range'] as $key => $label)
            <option value="{{ $key }}" @selected($selected === $key)>{{ $label }}</option>
        @endforeach
    </select>
</div>
@foreach($fields as [$period, $name, $label, $type, $default])
    <div class="col-sm-6 col-xl-3" data-sales-period="{{ $period }}">
        <label class="form-label" for="sales-{{ $name }}">{{ $label }}</label>
        <input class="form-control" id="sales-{{ $name }}" type="{{ $type }}" name="{{ $name }}" value="{{ old($name, request($name, $default)) }}">
    </div>
@endforeach
<script>
    (() => {
        const select = document.getElementById('sales-period');
        function updateFields() {
            select.form.querySelectorAll('[data-sales-period]').forEach(field => {
                const active = field.dataset.salesPeriod === select.value;
                field.hidden = !active;
                const input = field.querySelector('input');
                input.disabled = !active;
                input.required = active;
            });
        }
        select.addEventListener('change', updateFields);
        updateFields();
    })();
</script>
