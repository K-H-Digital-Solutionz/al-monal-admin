<fieldset class="mb-3">
    <legend class="form-label fw-semibold float-none">Service Cities</legend>
    <input type="hidden" name="service_cities_present" value="1">
    @php
        $selectedCities = old('service_cities_present')
            ? (array) old('city_ids', [])
            : (isset($rider) ? $rider->cities->modelKeys() : []);
    @endphp
    @forelse($cities as $city)
        <div class="form-check">
            <input class="form-check-input" id="service-city-{{ $city->id }}" type="checkbox"
                   name="city_ids[]" value="{{ $city->id }}" @checked(in_array($city->id, $selectedCities))>
            <label class="form-check-label" for="service-city-{{ $city->id }}">{{ $city->name }}</label>
        </div>
    @empty
        <p class="text-muted">No service cities are configured.</p>
    @endforelse
    @error('city_ids') <div class="text-danger">{{ $message }}</div> @enderror
    @foreach($errors->get('city_ids.*') as $messages)
        @foreach($messages as $message)
            <div class="text-danger">{{ $message }}</div>
        @endforeach
    @endforeach
</fieldset>
