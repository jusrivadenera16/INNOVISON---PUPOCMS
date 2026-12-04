@php
    $disabilityOptions = \App\Support\EmployeeDisabilityDetails::options();
    $savedDisabilityType = (string) $employeeValue('disability_type');
    $disabilityIsOther = $savedDisabilityType !== '' && !in_array($savedDisabilityType, $disabilityOptions, true);
    $selectedDisabilityType = $disabilityIsOther ? '__other__' : $savedDisabilityType;
    $otherDisabilityType = $savedDisabilityType === '__other__' ? old('disability_type_other', '') : ($disabilityIsOther ? $savedDisabilityType : '');
@endphp
<div class="form-field {{ $selectedEmployeePwd === '1' ? '' : 'is-hidden' }}" id="employeeDisabilityTypeWrap">
    <label class="form-label" id="employeeDisabilityTypeLabel" for="disability_type">Type of Disability <span class="required">*</span></label>
    <div id="employeeDisabilitySelect" class="clinic-select-wrap compact-select" data-clinic-select data-select-placeholder="Select disability type">
        <select id="disability_type" name="disability_type" class="form-select clinic-select-native" @if($selectedEmployeePwd === '1') required @else disabled @endif>
            <option value="">Select disability type</option>
            @foreach($disabilityOptions as $type)
                <option value="{{ $type }}" @selected($selectedDisabilityType === $type)>{{ $type }}</option>
            @endforeach
            <option value="__other__" @selected($selectedDisabilityType === '__other__')>Others (please specify)</option>
        </select>
        <button type="button" class="clinic-select-display" aria-haspopup="listbox" aria-expanded="false" aria-controls="employeeDisabilityMenu" aria-labelledby="employeeDisabilityTypeLabel employeeDisabilityValue" @disabled($selectedEmployeePwd !== '1')>
            <span id="employeeDisabilityValue" class="clinic-select-value">{{ $selectedDisabilityType === '__other__' ? 'Others (please specify)' : ($selectedDisabilityType ?: 'Select disability type') }}</span>
        </button>
        <div id="employeeDisabilityMenu" class="clinic-select-menu" role="listbox" aria-labelledby="employeeDisabilityTypeLabel">
            @foreach($disabilityOptions as $type)
                <button type="button" class="clinic-select-option" role="option" data-select-value="{{ $type }}">{{ $type }}</button>
            @endforeach
            <button type="button" class="clinic-select-option" role="option" data-select-value="__other__">Others (please specify)</button>
        </div>
    </div>
    @error('disability_type')<small class="form-error">{{ $message }}</small>@enderror
    <div id="employeeDisabilityOtherFields" class="other-detail-field" @if(!$disabilityIsOther || $selectedEmployeePwd !== '1') hidden @endif>
        <label class="form-label" for="disability_type_other">Specify disability <span class="required">*</span></label>
        <input id="disability_type_other" type="text" name="disability_type_other" class="form-control" maxlength="255" value="{{ $otherDisabilityType }}" placeholder="Enter type of disability" @if($disabilityIsOther && $selectedEmployeePwd === '1') required @else disabled @endif>
        @error('disability_type_other')<small class="form-error">{{ $message }}</small>@enderror
    </div>
</div>
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    #employeeDisabilityTypeWrap [hidden] { display: none !important; }
    #employeeDisabilityTypeWrap { min-width: 0; }
    #employeeDisabilitySelect .clinic-select-menu { max-height: 240px; overscroll-behavior: contain; }
    #employeeDisabilitySelect .clinic-select-option { overflow-wrap: anywhere; }
</style>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/employee-disability-type.js') }}?v={{ filemtime(public_path('js/employee-disability-type.js')) }}" defer></script>
