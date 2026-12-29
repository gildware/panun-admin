@php
    $createProviderZoneIds = array_values(array_filter(array_map('strval', (array) old('zone_ids', []))));
@endphp
<fieldset id="lead-create-provider-details" class="mb-30 border-top pt-4"
          data-category="{{ old('provider_service_category') }}"
          data-subcategory="{{ old('provider_service_subcategory') }}">
    <h5 class="mb-3">{{ translate('Provider_Lead_Information') }}</h5>
    <div class="row g-3">
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-provider-district">{{ translate('District') }}</label>
            <select name="district_id" id="lead-create-provider-district" class="form-select js-select">
                <option value="">{{ translate('Select_District') }}</option>
                @foreach($districts as $district)
                    <option value="{{ $district->id }}" @selected((string) old('district_id') === (string) $district->id)>{{ $district->name }}</option>
                @endforeach
            </select>
            @error('district_id')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-provider-zones">{{ translate('Zone') }}</label>
            <select name="zone_ids[]" id="lead-create-provider-zones" class="form-control zone-tree-select" multiple>
                @foreach($zoneTreeOptions as $zOpt)
                    <option value="{{ $zOpt['id'] }}"
                            data-zone-prefix="{{ $zOpt['prefix'] ?? '' }}"
                            data-zone-name="{{ $zOpt['name'] ?? '' }}"
                            data-zone-description="{{ $zOpt['description'] ?? '' }}"
                            @selected(in_array((string) $zOpt['id'], $createProviderZoneIds, true))>{{ $zOpt['label'] }}</option>
                @endforeach
            </select>
            @error('zone_ids')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            @error('zone_ids.*')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            @include('leadmanagement::admin.leads.partials._area-select', [
                'areaSelectId' => 'lead-create-provider-area',
                'areaSelected' => old('area_id', ''),
                'areaZoneIds' => $createProviderZoneIds,
                'areaZoneScoped' => true,
            ])
            @error('area_id')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-provider-category">{{ translate('Service_Category') }}</label>
            <select name="provider_service_category" id="lead-create-provider-category" class="form-control js-select-manual" disabled>
                <option value="">{{ translate('Select_Category') }}</option>
            </select>
            @error('provider_service_category')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-provider-subcategory">{{ translate('Sub_Category') }}</label>
            <select name="provider_service_subcategory" id="lead-create-provider-subcategory" class="form-control js-select-manual" disabled>
                <option value="">{{ translate('Select_Sub_Category') }}</option>
            </select>
            @error('provider_service_subcategory')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-provider-service-areas">{{ translate('Service_Areas') }}</label>
            <textarea name="service_areas" id="lead-create-provider-service-areas" class="form-control" rows="2" maxlength="1000"
                      placeholder="{{ translate('Service_Areas') }}">{{ old('service_areas') }}</textarea>
            @error('service_areas')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-provider-address">{{ translate('Full_Address') }}</label>
            <textarea name="full_address" id="lead-create-provider-address" class="form-control" rows="2" maxlength="1000"
                      placeholder="{{ translate('Full_Address') }}">{{ old('full_address') }}</textarea>
            @error('full_address')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label" for="lead-create-provider-service-details">{{ translate('Service_Details') }}</label>
            <textarea name="provider_service_details" id="lead-create-provider-service-details" class="form-control" rows="2" maxlength="1000"
                      placeholder="{{ translate('Service_Details') }}">{{ old('provider_service_details') }}</textarea>
            @error('provider_service_details')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
    </div>
</fieldset>
