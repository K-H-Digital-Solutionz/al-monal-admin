<div class="col-12 col-sm-6 col-xl-3">
    <label for="payment-city" class="form-label">City</label>
    <select id="payment-city" name="city_id" class="form-select">
        <option value="">All cities</option>
        @foreach($cities as $city)
            <option value="{{ $city->id }}" @selected(old('city_id', $filters['city_id']) == $city->id)>{{ $city->name }}</option>
        @endforeach
    </select>
</div>
