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
