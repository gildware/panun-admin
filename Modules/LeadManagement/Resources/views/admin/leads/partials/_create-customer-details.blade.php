@php
    $zoneTreeOptions = $zoneTreeOptions ?? [];
    $leadCreateDropdownParent = $leadCreateDropdownParent ?? '';
@endphp
<fieldset id="lead-create-customer-details" class="mb-30 border-top pt-4"
          data-category="{{ old('service_category') }}"
          data-subcategory="{{ old('service_subcategory') }}"
          data-service="{{ old('service_name') }}"
          data-variant="{{ old('variant_key') }}">
    <h5 class="mb-3">{{ translate('Customer_Lead_Information') }}</h5>
    <p class="text-muted small mb-3">Remarks fill these job fields. Change any field that looks wrong before you submit.</p>
    <div class="row g-3">
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-zone">{{ translate('Zone') }}</label>
            <select name="zone_id" id="lead-create-zone" class="form-control zone-tree-select"
                    @if($leadCreateDropdownParent !== '') data-dropdown-parent="{{ $leadCreateDropdownParent }}" @endif>
                <option value="">{{ translate('Select_Zone') }}</option>
                @include('zonemanagement::admin.partials._zone-select-options', [
                    'zoneTreeOptions' => $zoneTreeOptions,
                    'selected' => old('zone_id', ''),
                ])
            </select>
            @error('zone_id')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            @include('leadmanagement::admin.leads.partials._area-select', [
                'areaSelectId' => 'lead-create-area',
                'areaSelected' => old('area_id', ''),
                'areaZoneId' => old('zone_id', ''),
                'areaZoneScoped' => true,
                'areaDropdownParent' => $leadCreateDropdownParent,
            ])
            @error('area_id')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-category">{{ translate('Category') }}</label>
            <select name="service_category" id="lead-create-category" class="form-control js-select-manual" disabled
                    @if($leadCreateDropdownParent !== '') data-dropdown-parent="{{ $leadCreateDropdownParent }}" @endif>
                <option value="">{{ translate('Select_Category') }}</option>
            </select>
            @error('service_category')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-subcategory">{{ translate('Sub_Category') }}</label>
            <select name="service_subcategory" id="lead-create-subcategory" class="form-control js-select-manual" disabled
                    @if($leadCreateDropdownParent !== '') data-dropdown-parent="{{ $leadCreateDropdownParent }}" @endif>
                <option value="">{{ translate('Select_Sub_Category') }}</option>
            </select>
            @error('service_subcategory')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-service">{{ translate('Service') }} ({{ translate('optional') }})</label>
            <select name="service_name" id="lead-create-service" class="form-control js-select-manual" disabled
                    @if($leadCreateDropdownParent !== '') data-dropdown-parent="{{ $leadCreateDropdownParent }}" @endif>
                <option value="">{{ translate('Select_Service_or_leave_for_custom') }}</option>
            </select>
            @error('service_name')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-variant">{{ translate('Select_Service_Variant') }}</label>
            <select name="variant_key" id="lead-create-variant" class="form-control js-select-manual" disabled
                    @if($leadCreateDropdownParent !== '') data-dropdown-parent="{{ $leadCreateDropdownParent }}" @endif>
                <option value="">{{ translate('Select_Service_Variant') }}</option>
            </select>
            @error('variant_key')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-estimated-at">{{ translate('Estimated_Date_Time_of_Service') }}</label>
            <input type="datetime-local" name="estimated_service_at" id="lead-create-estimated-at" class="form-control" value="{{ old('estimated_service_at') }}">
            @error('estimated_service_at')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-estimated-value">{{ translate('Estimated_Service_Value') }} ({{ translate('optional') }})</label>
            <input type="number" name="estimated_service_value" id="lead-create-estimated-value" class="form-control" min="0" step="0.01"
                   value="{{ old('estimated_service_value') }}" placeholder="{{ translate('Estimated_job_value_for_providers') }}">
            @error('estimated_service_value')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-urgency">{{ translate('Urgency') }}</label>
            <select name="urgency" id="lead-create-urgency" class="form-control js-select"
                    @if($leadCreateDropdownParent !== '') data-dropdown-parent="{{ $leadCreateDropdownParent }}" @endif>
                <option value="">{{ translate('Select_Urgency') }}</option>
                @foreach(\Modules\LeadManagement\Support\LeadProgressCatalog::URGENCY as $value => $label)
                    <option value="{{ $value }}" {{ old('urgency') === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            @error('urgency')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-12">
            <label class="form-label" for="lead-create-service-description">{{ translate('Service_Additional_Details_(Optional)') }}</label>
            <textarea name="service_description" id="lead-create-service-description" class="form-control" rows="3" maxlength="1000"
                      placeholder="{{ translate('Add_any_extra_information_or_requirements_for_this_service') }}">{{ old('service_description') }}</textarea>
            @error('service_description')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
    </div>
</fieldset>
