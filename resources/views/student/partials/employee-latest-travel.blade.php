@php
    $travelCountries = config('travel_countries', []);
    $travelDestination = (string) $employeeValue('latest_travel_destination');
    $travelIsOther = $travelDestination !== '' && !in_array($travelDestination, $travelCountries, true);
    $travelCountry = $travelIsOther ? '__other__' : $travelDestination;
    $travelOtherCountry = $travelDestination === '__other__' ? old('latest_travel_other_country', '') : ($travelIsOther ? $travelDestination : '');
@endphp
<div id="employeeLatestTravelFields" class="form-grid personal-form-grid mt-3" @if($selectedTraveledAbroad !== '1') hidden @endif>
    <div class="form-field">
        <label class="form-label" for="latest_travel_date">When (latest travel) <span class="required">*</span></label>
        <input type="date" id="latest_travel_date" name="latest_travel_date" class="form-control" max="{{ now()->toDateString() }}" value="{{ $employeeValue('latest_travel_date') }}" @if($selectedTraveledAbroad === '1') required @else disabled @endif>
        @error('latest_travel_date')<small class="form-error">{{ $message }}</small>@enderror
    </div>
    <div class="form-field">
        <label class="form-label" id="latestTravelCountryLabel" for="latest_travel_destination">Where (country) <span class="required">*</span></label>
        <div id="latestTravelCountrySelect" class="clinic-select-wrap compact-select" data-clinic-select data-select-placeholder="Select country">
            <select id="latest_travel_destination" name="latest_travel_destination" class="form-select clinic-select-native" @if($selectedTraveledAbroad === '1') required @else disabled @endif>
                <option value="">Select country</option>
                @foreach($travelCountries as $country)
                    <option value="{{ $country }}" @selected($travelCountry === $country)>{{ $country }}</option>
                @endforeach
                <option value="__other__" @selected($travelCountry === '__other__')>Others (please specify)</option>
            </select>
            <button type="button" class="clinic-select-display" aria-haspopup="listbox" aria-expanded="false" aria-controls="latestTravelCountryMenu" aria-labelledby="latestTravelCountryLabel latestTravelCountryValue" @disabled($selectedTraveledAbroad !== '1')>
                <span id="latestTravelCountryValue" class="clinic-select-value">{{ $travelCountry === '__other__' ? 'Others (please specify)' : ($travelCountry ?: 'Select country') }}</span>
            </button>
            <div id="latestTravelCountryMenu" class="clinic-select-menu" role="listbox" aria-labelledby="latestTravelCountryLabel">
                <input type="search" class="location-select-search" placeholder="Search country..." aria-label="Search country" autocomplete="off" @disabled($selectedTraveledAbroad !== '1')>
                @foreach($travelCountries as $country)
                    <button type="button" class="clinic-select-option" role="option" data-select-value="{{ $country }}">{{ $country }}</button>
                @endforeach
                <button type="button" class="clinic-select-option" role="option" data-select-value="__other__">Others (please specify)</button>
                <div class="location-select-empty" role="status" hidden>No matching country. Select Others to enter it.</div>
            </div>
        </div>
        @error('latest_travel_destination')<small class="form-error">{{ $message }}</small>@enderror
        <div id="latestTravelOtherFields" class="other-detail-field" @if(!$travelIsOther || $selectedTraveledAbroad !== '1') hidden @endif>
            <label class="form-label" for="latest_travel_other_country">Specify country <span class="required">*</span></label>
            <input type="text" id="latest_travel_other_country" name="latest_travel_other_country" class="form-control" maxlength="150" value="{{ $travelOtherCountry }}" placeholder="Enter country" @if($travelIsOther && $selectedTraveledAbroad === '1') required @else disabled @endif>
            @error('latest_travel_other_country')<small class="form-error">{{ $message }}</small>@enderror
        </div>
    </div>
</div>
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    #employeeLatestTravelFields [hidden], #employeeLatestTravelFields[hidden] { display: none !important; }
    #employeeLatestTravelFields { width: 100%; min-width: 0; }
    #employeeLatestTravelFields > .form-field { min-width: 0; }
    #latestTravelCountrySelect .clinic-select-menu { max-height: 240px; overscroll-behavior: contain; }
    #latestTravelCountrySelect .clinic-select-option { overflow-wrap: anywhere; }
    #latestTravelCountrySelect .location-select-search { min-width: 0; }
</style>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/employee-latest-travel.js') }}?v={{ filemtime(public_path('js/employee-latest-travel.js')) }}" defer></script>
