@php
    $from = old('date_from', $filters['date_from']);
    $to = old('date_to', $filters['date_to']);
@endphp
<div class="col-6 col-xl-3">
    <label for="payment-date-from" class="form-label">From date</label>
    <input id="payment-date-from" type="date" name="date_from" class="form-control" value="{{ is_string($from) ? $from : '' }}">
</div>
<div class="col-6 col-xl-3">
    <label for="payment-date-to" class="form-label">To date</label>
    <input id="payment-date-to" type="date" name="date_to" class="form-control" value="{{ is_string($to) ? $to : '' }}">
</div>
@include('admin.partials.city-filter')
<div class="col-12 col-sm-6 col-xl-3">
    <label for="payment-rider" class="form-label">Rider</label>
    <select id="payment-rider" name="rider_id" class="form-select">
        <option value="">All riders</option>
        @foreach($riders as $rider)
            <option value="{{ $rider->id }}" @selected(old('rider_id', $filters['rider_id']) == $rider->id)>
                {{ $rider->user->name ?? 'Rider #'.$rider->id }}{{ $rider->trashed() ? ' (removed)' : '' }}
            </option>
        @endforeach
    </select>
</div>
