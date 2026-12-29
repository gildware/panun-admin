@extends('adminmodule::layouts.new-master')

@php
    $viewOnly = $viewOnly ?? false;
@endphp

@section('title')
    {{ $viewOnly ? translate('View_zone') : translate('zone_edit') }}
@endsection

@push('css_or_js')
    <link rel="stylesheet" href="{{asset('assets/admin-module/plugins/dataTables/jquery.dataTables.min.css')}}"/>
    <link rel="stylesheet" href="{{asset('assets/admin-module/plugins/dataTables/select.dataTables.min.css')}}"/>
    <link rel="stylesheet" href="{{asset('assets/admin-module/plugins/select2/select2.min.css')}}"/>
    <link rel="stylesheet" href="{{asset('assets/admin-module/css/zone-module.css')}}?v={{ @filemtime(public_path('assets/admin-module/css/zone-module.css')) ?: time() }}"/>
    <style>
        .zone-parent-select2-wrap .select2-container {
            width: 100% !important;
        }
        .zone-view-only .form-control[readonly],
        .zone-view-only textarea[readonly] {
            background-color: #f7f8fa;
        }
        .zone-view-only input[type="number"][readonly] {
            pointer-events: none;
        }
    </style>
    @php
        $api_key = optional(business_config('google_map', 'third_party'))->live_values ?? [];
        $zoneVectorMapId = trim((string) ($api_key['map_id'] ?? ''));
    @endphp
    <script>
        window.initZoneGoogleMap = function () {
            window.__zoneGoogleMapsReady = true;
            if (typeof window.ensureZoneMap === 'function') {
                window.ensureZoneMap();
            }
        };
    </script>
    <script async defer src="https://maps.googleapis.com/maps/api/js?key={{$api_key['map_api_key_client'] ?? ''}}&libraries=drawing,places,geometry&v=3.64&callback=initZoneGoogleMap"></script>
@endpush

@section('content')
    <div class="main-content zone-setup-page zone-editor-page">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    @php
                        $zoneBackUrl = filled($zone->parent_id ?? null)
                            ? route('admin.zone.children', $zone->parent_id)
                            : route('admin.zone.create');
                    @endphp
                    <div class="page-title-wrap mb-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <h2 class="page-title mb-0">{{ $viewOnly ? translate('View_zone') : translate('zone_update') }}</h2>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            @if($viewOnly)
                                @can('zone_update')
                                    <a href="{{ route('admin.zone.edit', [$zone->id]) }}" class="btn btn--primary d-inline-flex align-items-center gap-2">
                                        <span class="material-icons fs-5 lh-1">edit</span>
                                        {{ translate('edit') }}
                                    </a>
                                @endcan
                                <a href="{{ $zoneBackUrl }}" class="btn btn--secondary d-inline-flex align-items-center gap-2">
                                    <span class="material-icons fs-5 lh-1">arrow_back</span>
                                    {{ translate('back') }}
                                </a>
                            @else
                                <a href="{{ $zoneBackUrl }}" class="btn btn--secondary">{{ translate('cancel') }}</a>
                                <button class="btn btn--primary" type="submit" form="zone-edit-form">{{ translate('update') }}</button>
                            @endif
                        </div>
                    </div>

                    <div class="card zone-setup-instructions zone-setup-fill mb-0">
                        <div class="card-body p-30">
                            <form @unless($viewOnly) id="zone-edit-form" action="{{route('admin.zone.update',[$zone->id])}}" enctype="multipart/form-data" method="POST" @endunless
                                  class="{{ $viewOnly ? 'zone-view-only' : '' }}"
                                  @if($viewOnly) onsubmit="return false" @endif>
                                @unless($viewOnly)
                                    @csrf
                                    @method('PUT')
                                @endunless
                                <div class="row zone-setup-layout g-3 align-items-stretch">
                                    <div class="col-md-5 zone-form-col">
                                        <div class="zone-form-stack">
                                        @php
                                            $language = Modules\BusinessSettingsModule\Entities\BusinessSettings::where('key_name', 'system_language')->first();
                                            $default_lang = str_replace('_', '-', app()->getLocale());
                                            $zoneLanguageTabs = $language ? collect($language->live_values ?? []) : collect();
                                        @endphp
                                        @if($viewOnly)
                                            @include('zonemanagement::admin.partials._zone-view-summary')
                                        @elseif($zoneLanguageTabs->count() > 1)
                                            <ul class="nav nav--tabs border-color-primary">
                                                <li class="nav-item">
                                                    <a class="nav-link lang_link active"
                                                       href="#"
                                                       id="default-link">{{translate('default')}}</a>
                                                </li>
                                                @foreach ($zoneLanguageTabs as $lang)
                                                    <li class="nav-item">
                                                        <a class="nav-link lang_link"
                                                           href="#"
                                                           id="{{ $lang['code'] }}-link">{{ get_language_name($lang['code']) }}</a>
                                                    </li>
                                                @endforeach
                                            </ul>
                                            <div class="form-floating form-floating__icon lang-form" id="default-form">
                                                <input type="text" name="name[]" class="form-control"
                                                       placeholder="{{translate('zone_name')}}"
                                                       value="{{$zone?->getRawOriginal('name')}}" required>
                                                <label>{{translate('zone_name')}} ({{ translate('default') }})</label>
                                                <span class="material-icons">note_alt</span>
                                            </div>
                                            <input type="hidden" name="lang[]" value="default">
                                            @foreach ($zoneLanguageTabs as $lang)
                                                @php
                                                    $translatedZoneName = collect($zone->translations ?? [])->first(fn ($t) => ($t->locale ?? '') === ($lang['code'] ?? '') && ($t->key ?? '') === 'zone_name')?->value ?? '';
                                                @endphp
                                                <div class="form-floating form-floating__icon d-none lang-form"
                                                     id="{{$lang['code']}}-form">
                                                    <input type="text" name="name[]" class="form-control"
                                                           placeholder="{{translate('zone_name')}}"
                                                           value="{{ $translatedZoneName }}">
                                                    <label>{{translate('zone_name')}}
                                                        ({{strtoupper($lang['code'])}})</label>
                                                    <span class="material-icons">note_alt</span>
                                                </div>
                                                <input type="hidden" name="lang[]" value="{{$lang['code']}}">
                                            @endforeach
                                        @else
                                            <div class="lang-form">
                                                <div class="mb-0">
                                                    <div class="form-floating form-floating__icon">
                                                        <input type="text" class="form-control" name="name[]"
                                                               placeholder="{{translate('zone_name')}} *"
                                                               required value="{{$zone->name}}">
                                                        <label>{{translate('zone_name')}} *</label>
                                                        <span class="material-icons">note_alt</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <input type="hidden" name="lang[]" value="default">
                                            @foreach ($zoneLanguageTabs as $lang)
                                                @php
                                                    $translatedZoneName = collect($zone->translations ?? [])->first(fn ($t) => ($t->locale ?? '') === ($lang['code'] ?? '') && ($t->key ?? '') === 'zone_name')?->value ?? '';
                                                @endphp
                                                <div class="form-floating form-floating__icon mt-3">
                                                    <input type="text" name="name[]" class="form-control"
                                                           placeholder="{{ translate('zone_name') }}"
                                                           value="{{ $translatedZoneName }}">
                                                    <label>{{ translate('zone_name') }} ({{ strtoupper($lang['code']) }})</label>
                                                    <span class="material-icons">note_alt</span>
                                                </div>
                                                <input type="hidden" name="lang[]" value="{{ $lang['code'] }}">
                                            @endforeach
                                        @endif

                                        @unless($viewOnly)
                                        @if(isset($parentZoneTreeOptions))
                                            <div class="zone-parent-select2-wrap">
                                                <label class="input-label d-block mb-2">{{ translate('Parent_zone') }}</label>
                                                <select name="parent_id" id="zone-parent-select" class="form-select theme-input-style w-100 js-select" @disabled($viewOnly)>
                                                    <option value="">{{ translate('No_parent_root_zone') }}</option>
                                                    @foreach($parentZoneTreeOptions as $row)
                                                        <option value="{{ $row['id'] }}" @selected(old('parent_id', $zone->parent_id ?? '') == $row['id'])>{{ $row['label'] }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        @endif

                                        <div class="form-group mb-0 zone-form-grow">
                                            <label class="input-label d-block mb-1" for="zone-description">{{ translate('Zone_description') }}</label>
                                            <textarea name="description"
                                                      id="zone-description"
                                                      class="form-control theme-input-style"
                                                      rows="8"
                                                      placeholder="{{ translate('Zone_description_placeholder') }}"
                                                      @readonly($viewOnly)>{{ old('description', \Modules\ZoneManagement\Entities\Zone::descriptionIncludingBoundary($zone->description ?? null, $zone->boundary_demarcation ?? null)) }}</textarea>
                                        </div>
                                        @include('zonemanagement::admin.partials._zone-gazette-panel')
                                        @endunless

                                        <div class="form-group mb-3 coordinates">
                                            <label class="input-label"
                                                   for="exampleFormControlInput1">{{translate('coordinates')}}
                                                @unless($viewOnly)
                                                <span
                                                    class="input-label-secondary">{{translate('draw_your_zone_on_the_map')}}</span>
                                                @endunless
                                            </label>

                                            <input type="hidden" name="coordinates_unchanged" id="coordinates-unchanged" value="{{ old('coordinates_unchanged', '1') }}">
                                            <textarea type="text" rows="8" name="coordinates" id="coordinates"
                                                      class="form-control" readonly>@if((string) old('coordinates_unchanged') === '0'){{ old('coordinates') }}@endif</textarea>
                                        </div>
                                        </div>
                                    </div>
                                    <div class="col-md-7 zone-map-col">
                                        <div class="map-warper map__zone-setup overflow-hidden map_area">
                                            @unless($viewOnly)
                                                <input id="pac-input" class="controls rounded search_area"
                                                       title="{{translate('search_your_location_here')}}" type="text"
                                                       placeholder="{{translate('search_here')}}"/>
                                            @endunless
                                            <div class="map_canvas" id="map-canvas"></div>
                                        </div>
                                        @unless($viewOnly)
                                            <p id="zone-outside-parent" class="zone-outside-parent d-none" role="status">{{ translate('Child_zone_must_be_inside_parent_boundary') }}</p>
                                        @endunless
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script src="{{asset('assets/admin-module/plugins/select2/select2.min.js')}}"></script>

    <script>
    (function () {
        "use strict";
        const ZONE_MAP_PAGE_ID = 'edit-' + Date.now() + '-' + Math.random().toString(16).slice(2);
        window.__zoneMapPageId = ZONE_MAP_PAGE_ID;

        const ZONE_PARENT_GEO_URL = "{{ url('/admin/zone/parent-geometry') }}";
        const ZONE_BOUNDARY_FROM_PLACE_URL = "{{ route('admin.zone.boundary-from-place') }}";
        const ZONE_VECTOR_MAP_ID = @json($zoneVectorMapId);
        const MSG_CHILD_OUTSIDE_PARENT = @json(translate('Child_zone_must_be_inside_parent_boundary'));
        const initialZoneParentId = @json(old('parent_id', (string) ($zone->parent_id ?? '')));
        const ZONE_EXCLUDE_FOR_SIBLINGS = @json($zone->id);
        const ZONE_VIEW_ONLY = @json($viewOnly);

        const ZONE_GREEN_STYLE = {
            strokeColor: '#2e7d32',
            strokeOpacity: 1,
            strokeWeight: 2,
            fillColor: '#43a047',
            fillOpacity: 0.28,
        };

        function auto_grow() {
            const element = document.getElementById("coordinates");
            if (!element) {
                return;
            }
            element.style.height = "5px";
            element.style.height = (element.scrollHeight) + "px";
        }

        function writeZoneCoordinates(value) {
            const field = document.getElementById('coordinates');
            const flag = document.getElementById('coordinates-unchanged');
            if (field) {
                field.value = value == null ? '' : value;
            }
            if (flag) {
                flag.value = '0';
            }
            auto_grow();
        }

        const polygonCoords = @json($mapPaths ?? []);

        let map; // Global declaration of the map
        let lat_longs = new Array();
        let drawingManager;
        let lastpolygon = null;
        let zonePolygon = null;
        let parentBoundaryPolygon = null;
        let siblingBoundaryPolygons = [];
        let currentLocationMarker = null;

        function clearSiblingBoundaryOverlays() {
            if (siblingBoundaryPolygons.length) {
                siblingBoundaryPolygons.forEach(function (p) {
                    p.setMap(null);
                });
            }
            siblingBoundaryPolygons = [];
        }

        function buildParentGeometryUrl(zoneId) {
            let u = ZONE_PARENT_GEO_URL + '/' + zoneId;
            if (ZONE_EXCLUDE_FOR_SIBLINGS) {
                u += '?exclude_zone=' + encodeURIComponent(ZONE_EXCLUDE_FOR_SIBLINGS);
            }
            return u;
        }

        window.initZoneParentSelect2Once = function () {
            const $sel = $('#zone-parent-select');
            if (!$sel.length || $sel.data('select2')) {
                return;
            }
            $sel.select2({
                width: '100%',
                placeholder: @json(translate('No_parent_root_zone')),
                allowClear: !ZONE_VIEW_ONLY,
                dropdownParent: $('body'),
            });
        };

        function addCurrentLocationControl() {
            if (!map) return;

            const controlDiv = document.createElement('div');
            controlDiv.style.margin = '8px';

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn--primary';
            button.style.display = 'flex';
            button.style.alignItems = 'center';
            button.style.gap = '6px';
            button.style.padding = '6px 10px';
            button.style.borderRadius = '6px';
            button.style.boxShadow = '0 2px 6px rgba(0,0,0,.2)';
            button.title = 'Go to current location';
            button.innerHTML = '<span class="material-icons" style="font-size:18px;line-height:18px;">my_location</span><span>Current</span>';

            button.addEventListener('click', function () {
                if (!navigator.geolocation) {
                    toastr.warning('Geolocation not supported by this browser.');
                    return;
                }
                navigator.geolocation.getCurrentPosition(
                    function (position) {
                        const pos = { lat: position.coords.latitude, lng: position.coords.longitude };
                        map.setCenter(pos);
                        map.setZoom(14);
                        if (currentLocationMarker) {
                            currentLocationMarker.setMap(null);
                        }
                        currentLocationMarker = new google.maps.Marker({
                            position: pos,
                            map,
                            title: 'Current location',
                        });
                    },
                    function () {
                        toastr.warning('Unable to access current location. Please allow location permission.');
                    },
                    { enableHighAccuracy: true, timeout: 10000 }
                );
            });

            controlDiv.appendChild(button);
            map.controls[google.maps.ControlPosition.TOP_RIGHT].push(controlDiv);
        }
        // Boundary auto-overlay removed: zone boundary will be drawn manually.

        // Boundary auto-overlay removed: zone boundary will be drawn manually.

        function loadParentBoundary(zoneId) {
            if (!map) {
                return;
            }
            clearSiblingBoundaryOverlays();
            if (parentBoundaryPolygon) {
                parentBoundaryPolygon.setMap(null);
                parentBoundaryPolygon = null;
            }
            if (!zoneId) {
                return;
            }
            $.getJSON(buildParentGeometryUrl(zoneId))
                .done(function (data) {
                    const hasSiblings = data.siblings && data.siblings.some(function (s) {
                        return s.paths && s.paths.length;
                    });
                    if (!data.paths || !data.paths.length) {
                        if (!hasSiblings) {
                            toastr.warning(@json(translate('Parent_zone_has_no_drawn_boundary')));
                        }
                    } else {
                        parentBoundaryPolygon = new google.maps.Polygon({
                            paths: data.paths,
                            strokeColor: '#1565c0',
                            strokeOpacity: 0.45,
                            strokeWeight: 2,
                            fillColor: '#1565c0',
                            fillOpacity: 0.05,
                            clickable: false,
                            zIndex: 1,
                        });
                        parentBoundaryPolygon.setMap(map);
                        const childNow = getEffectiveChildPolygonForValidation();
                        if (childNow) {
                            setZoneOutsideParentState(childNow);
                        }
                    }
                    if (data.siblings && Array.isArray(data.siblings)) {
                        data.siblings.forEach(function (sib) {
                            if (!sib.paths || !sib.paths.length) {
                                return;
                            }
                            const poly = new google.maps.Polygon({
                                paths: sib.paths,
                                strokeColor: '#6a1b9a',
                                strokeOpacity: 0.95,
                                strokeWeight: 2,
                                fillColor: '#8e24aa',
                                fillOpacity: 0.2,
                                clickable: false,
                                zIndex: 2,
                            });
                            poly.setMap(map);
                            siblingBoundaryPolygons.push(poly);
                        });
                    }
                })
                .fail(function () {
                    toastr.warning(@json(translate('Could_not_load_parent_zone_boundary')));
                });
        }

        function validateChildInsideParentIfNeeded(childPolygon) {
            if (!childPolygon || !parentBoundaryPolygon) {
                return true;
            }
            const path = childPolygon.getPath();
            if (!path || path.getLength() < 3) {
                return true;
            }
            for (let i = 0; i < path.getLength(); i++) {
                if (!google.maps.geometry.poly.containsLocation(path.getAt(i), parentBoundaryPolygon)) {
                    return false;
                }
            }
            return true;
        }

        function setZoneOutsideParentState(polygon) {
            const banner = document.getElementById('zone-outside-parent');
            const outside = !!(polygon && parentBoundaryPolygon && !validateChildInsideParentIfNeeded(polygon));
            if (banner) {
                banner.classList.toggle('d-none', !outside);
            }
            if (polygon && typeof polygon.setOptions === 'function') {
                polygon.setOptions(outside ? {
                    strokeColor: '#c62828',
                    fillColor: '#e53935',
                    fillOpacity: 0.28,
                    strokeWeight: 2,
                } : {
                    strokeColor: ZONE_GREEN_STYLE.strokeColor,
                    fillColor: ZONE_GREEN_STYLE.fillColor,
                    fillOpacity: ZONE_GREEN_STYLE.fillOpacity,
                    strokeWeight: ZONE_GREEN_STYLE.strokeWeight,
                });
            }
        }

        function attachChildPolygonPathListeners(polygon) {
            if (!polygon || polygon.__pkZonePathHooked) {
                return;
            }
            polygon.__pkZonePathHooked = true;
            const path = polygon.getPath();
            const sync = function () {
                writeZoneCoordinates(path.getArray());
                setZoneOutsideParentState(polygon);
            };
            google.maps.event.addListener(path, 'set_at', sync);
            google.maps.event.addListener(path, 'insert_at', sync);
            google.maps.event.addListener(path, 'remove_at', sync);
        }

        function rectanglePathFromLatLngBounds(bounds) {
            const ne = bounds.getNorthEast();
            const sw = bounds.getSouthWest();
            const nw = new google.maps.LatLng(ne.lat(), sw.lng());
            const se = new google.maps.LatLng(sw.lat(), ne.lng());
            return [nw, ne, se, sw];
        }

        function boundsAroundLocation(loc, deltaDeg) {
            const lat = typeof loc.lat === 'function' ? loc.lat() : loc.lat;
            const lng = typeof loc.lng === 'function' ? loc.lng() : loc.lng;
            return new google.maps.LatLngBounds(
                new google.maps.LatLng(lat - deltaDeg, lng - deltaDeg),
                new google.maps.LatLng(lat + deltaDeg, lng + deltaDeg)
            );
        }

        function fitMapToBoundaryPaths(paths) {
            if (!paths || paths.length < 2 || !map) {
                return;
            }
            const b = new google.maps.LatLngBounds();
            paths.forEach((p) => b.extend(new google.maps.LatLng(Number(p.lat), Number(p.lng))));
            map.fitBounds(b);
        }

        /** Irregular admin boundary ring (Nominatim/OSM via server — same class of data as Google Maps city limits). */
        function replaceZoneWithAdministrativeBoundaryPaths(paths) {
            if (!paths || paths.length < 3) {
                return false;
            }
            const latLngPath = paths.map((p) => ({
                lat: Number(p.lat),
                lng: Number(p.lng),
            }));
            const poly = new google.maps.Polygon(Object.assign({}, ZONE_GREEN_STYLE, {
                paths: latLngPath,
                editable: true,
            }));
            if (!validateChildInsideParentIfNeeded(poly)) {
                toastr.error(MSG_CHILD_OUTSIDE_PARENT);
                return false;
            }
            if (lastpolygon) {
                lastpolygon.setMap(null);
                lastpolygon = null;
            }
            if (zonePolygon) {
                zonePolygon.setMap(null);
                zonePolygon = null;
            }
            lastpolygon = poly;
            lastpolygon.setMap(map);
            attachChildPolygonPathListeners(lastpolygon);
            writeZoneCoordinates(lastpolygon.getPath().getArray());
            return true;
        }

        /** Fallback rectangle when no admin polygon is returned. */
        function replaceZoneWithGeocodedBoundsFromSearch(geoBounds) {
            if (!geoBounds || geoBounds.isEmpty()) {
                return false;
            }
            const poly = new google.maps.Polygon(Object.assign({}, ZONE_GREEN_STYLE, {
                paths: rectanglePathFromLatLngBounds(geoBounds),
                editable: true,
            }));
            if (!validateChildInsideParentIfNeeded(poly)) {
                toastr.error(MSG_CHILD_OUTSIDE_PARENT);
                return false;
            }
            if (lastpolygon) {
                lastpolygon.setMap(null);
                lastpolygon = null;
            }
            if (zonePolygon) {
                zonePolygon.setMap(null);
                zonePolygon = null;
            }
            lastpolygon = poly;
            lastpolygon.setMap(map);
            attachChildPolygonPathListeners(lastpolygon);
            writeZoneCoordinates(lastpolygon.getPath().getArray());
            return true;
        }

        function getEffectiveChildPolygonForValidation() {
            if (lastpolygon && lastpolygon.getMap && lastpolygon.getMap()) {
                return lastpolygon;
            }
            if (zonePolygon && zonePolygon.getMap && zonePolygon.getMap()) {
                return zonePolygon;
            }
            return null;
        }


        function resetMap(controlDiv) {
            const controlUI = document.createElement("div");
            controlUI.style.backgroundColor = "#fff";
            controlUI.style.border = "2px solid #fff";
            controlUI.style.borderRadius = "3px";
            controlUI.style.boxShadow = "0 2px 6px rgba(0,0,0,.3)";
            controlUI.style.cursor = "pointer";
            controlUI.style.marginTop = "8px";
            controlUI.style.marginBottom = "22px";
            controlUI.style.textAlign = "center";
            controlUI.title = "Reset map";
            controlDiv.appendChild(controlUI);

            const controlText = document.createElement("div");
            controlText.style.color = "rgb(25,25,25)";
            controlText.style.fontFamily = "Roboto,Arial,sans-serif";
            controlText.style.fontSize = "10px";
            controlText.style.lineHeight = "16px";
            controlText.style.paddingLeft = "2px";
            controlText.style.paddingRight = "2px";
            controlText.innerHTML = "X";
            controlUI.appendChild(controlText);
            controlUI.addEventListener("click", () => {
                if (lastpolygon) {
                    lastpolygon.setMap(null);
                }
                lastpolygon = null;
                writeZoneCoordinates('');
            });
        }

        function initialize() {
            const canvas = document.getElementById('map-canvas');
            if (!canvas) {
                return;
            }
            if (map && canvas.querySelector('.gm-style') && canvas.offsetHeight >= 120) {
                return;
            }
            map = null;
            let myLatlng = new google.maps.LatLng({{ $centerLat }}, {{ $centerLng }});
            let myOptions = {
                zoom: 13,
                center: myLatlng,
                mapTypeId: google.maps.MapTypeId.ROADMAP,
                gestureHandling: 'greedy',
                clickableIcons: false,
            };
            if (ZONE_VECTOR_MAP_ID) {
                myOptions.mapId = ZONE_VECTOR_MAP_ID;
            }
            map = new google.maps.Map(document.getElementById("map-canvas"), myOptions);
            const geocoder = new google.maps.Geocoder();
            addCurrentLocationControl();

            const zoneBounds = new google.maps.LatLngBounds();
            polygonCoords.forEach(function (point) {
                zoneBounds.extend(point);
            });

            function mountExistingZonePolygon() {
                if (zonePolygon || polygonCoords.length < 3 || !map) {
                    return;
                }
                zonePolygon = new google.maps.Polygon(Object.assign({}, ZONE_GREEN_STYLE, {
                    paths: polygonCoords,
                    editable: false,
                    clickable: !ZONE_VIEW_ONLY,
                }));
                zonePolygon.setMap(map);
                if (!ZONE_VIEW_ONLY) {
                    attachChildPolygonPathListeners(zonePolygon);
                    zonePolygon.setEditable(true);
                }
            }

            if (!ZONE_VIEW_ONLY) {
                drawingManager = new google.maps.drawing.DrawingManager({
                    drawingMode: null,
                    drawingControl: true,
                    drawingControlOptions: {
                        position: google.maps.ControlPosition.TOP_CENTER,
                        drawingModes: [google.maps.drawing.OverlayType.POLYGON]
                    },
                    polygonOptions: Object.assign({}, ZONE_GREEN_STYLE, { editable: true, clickable: true })
                });
                drawingManager.setMap(map);

                google.maps.event.addListener(drawingManager, "overlaycomplete", function (event) {
                    if (lastpolygon) {
                        lastpolygon.setMap(null);
                    }
                    if (zonePolygon) {
                        zonePolygon.setMap(null);
                        zonePolygon = null;
                    }
                    const overlay = event.overlay;
                    if (!validateChildInsideParentIfNeeded(overlay)) {
                        overlay.setMap(null);
                        toastr.error(MSG_CHILD_OUTSIDE_PARENT);
                        return;
                    }
                    writeZoneCoordinates(overlay.getPath().getArray());
                    lastpolygon = overlay;
                    attachChildPolygonPathListeners(lastpolygon);
                    auto_grow();
                    drawingManager.setDrawingMode(null);
                });
                const resetDiv = document.createElement("div");
                resetMap(resetDiv, lastpolygon);
                map.controls[google.maps.ControlPosition.TOP_CENTER].push(resetDiv);
            }

            google.maps.event.addListenerOnce(map, 'idle', function () {
                mountExistingZonePolygon();
                if (!zoneBounds.isEmpty()) {
                    window.__zoneFitBounds = zoneBounds;
                    window.__zoneFitBoundsPending = false;
                    map.fitBounds(zoneBounds);
                }
                refreshZoneMapLayout();
            });
            if (!zoneBounds.isEmpty()) {
                window.__zoneFitBounds = zoneBounds;
                window.__zoneFitBoundsPending = true;
                map.fitBounds(zoneBounds);
            }
            setTimeout(mountExistingZonePolygon, 250);

            const input = document.getElementById("pac-input");
            if (input) {
            const searchBox = new google.maps.places.SearchBox(input);
            map.addListener("bounds_changed", () => {
                searchBox.setBounds(map.getBounds());
            });
            let markers = [];
            searchBox.addListener("places_changed", () => {
                const places = searchBox.getPlaces();

                if (places.length == 0) {
                    return;
                }
                markers.forEach((marker) => {
                    marker.setMap(null);
                });
                markers = [];
                const bounds = new google.maps.LatLngBounds();
                places.forEach((place) => {
                    if (!place.geometry || !place.geometry.location) {
                        return;
                    }
                    if (place.geometry.viewport) {
                        bounds.union(place.geometry.viewport);
                    } else if (place.geometry.bounds) {
                        bounds.union(place.geometry.bounds);
                    } else {
                        bounds.extend(place.geometry.location);
                    }
                });

                const primary = places.find((p) => p.geometry && p.geometry.location);
                const geocodeRequest = primary && primary.place_id
                    ? { placeId: primary.place_id }
                    : primary && (primary.formatted_address || primary.name)
                        ? { address: primary.formatted_address || primary.name }
                        : null;

                const showMarkersFallback = () => {
                    places.forEach((place) => {
                        if (!place.geometry || !place.geometry.location) {
                            return;
                        }
                        const icon = {
                            url: place.icon,
                            size: new google.maps.Size(71, 71),
                            origin: new google.maps.Point(0, 0),
                            anchor: new google.maps.Point(17, 34),
                            scaledSize: new google.maps.Size(25, 25),
                        };
                        markers.push(
                            new google.maps.Marker({
                                map,
                                icon,
                                title: place.name,
                                position: place.geometry.location,
                            })
                        );
                    });
                    map.fitBounds(bounds);
                };

                if (ZONE_VIEW_ONLY || !geocodeRequest || !primary) {
                    showMarkersFallback();
                    return;
                }

                geocoder.geocode(geocodeRequest, (results, status) => {
                    if (status !== google.maps.GeocoderStatus.OK || !results || !results[0]) {
                        showMarkersFallback();
                        return;
                    }
                    const g = results[0].geometry;
                    const geoBounds =
                        g.bounds ||
                        g.viewport ||
                        (g.location ? boundsAroundLocation(g.location, 0.006) : null);
                    if (!geoBounds || geoBounds.isEmpty()) {
                        showMarkersFallback();
                        return;
                    }

                    const boundaryQuery =
                        (results[0].formatted_address || '').trim() ||
                        (primary.formatted_address || '').trim() ||
                        (primary.name || '').trim();

                    const applyRectFallback = () => {
                        map.fitBounds(geoBounds);
                        if (!replaceZoneWithGeocodedBoundsFromSearch(geoBounds)) {
                            showMarkersFallback();
                        }
                    };

                    if (!boundaryQuery) {
                        applyRectFallback();
                        return;
                    }

                    const loc = g.location;
                    const boundaryParams = { q: boundaryQuery };
                    const placeName = (primary.name || '').trim();
                    if (placeName && placeName.toLowerCase() !== boundaryQuery.toLowerCase()) {
                        boundaryParams.name = placeName;
                    }
                    const addrComps = results[0].address_components || [];
                    for (let ac = 0; ac < addrComps.length; ac++) {
                        const types = addrComps[ac].types || [];
                        if (types.indexOf('country') !== -1 && addrComps[ac].short_name) {
                            boundaryParams.countrycodes = String(addrComps[ac].short_name).toLowerCase();
                            break;
                        }
                    }
                    if (loc) {
                        boundaryParams.lat = typeof loc.lat === 'function' ? loc.lat() : loc.lat;
                        boundaryParams.lng = typeof loc.lng === 'function' ? loc.lng() : loc.lng;
                    }

                    $.getJSON(ZONE_BOUNDARY_FROM_PLACE_URL, boundaryParams)
                        .done(function (data) {
                            if (data.paths && data.paths.length >= 3) {
                                fitMapToBoundaryPaths(data.paths);
                                if (replaceZoneWithAdministrativeBoundaryPaths(data.paths)) {
                                    return;
                                }
                            }
                            applyRectFallback();
                        })
                        .fail(function () {
                            applyRectFallback();
                        });
                });
            });
            }

            $(document).off('change.zoneParent', 'select[name="parent_id"]').on('change.zoneParent', 'select[name="parent_id"]', function () {
                loadParentBoundary($(this).val());
            });
            if (initialZoneParentId) {
                loadParentBoundary(initialZoneParentId);
            }
        }

        // Isolate map setup so a Google Maps failure cannot abort the rest of this
        // script (form handlers, parent select, etc.) defined further below.
        function safeInitialize() {
            try {
                initialize();
            } catch (e) {
                console.error('Zone map initialization failed:', e);
            }
        }

        function zoneMapContainerIsVisible() {
            const canvas = document.getElementById('map-canvas');
            return !!(canvas && canvas.offsetWidth >= 120 && canvas.offsetHeight >= 120);
        }

        function googleMapsIsReady() {
            return typeof google !== 'undefined' && google.maps && typeof google.maps.Map === 'function';
        }

        function fitZoneSetupToFooter() {
            const card = document.querySelector('.zone-setup-fill:not(.d-none)');
            const footer = document.querySelector('footer.footer');
            if (!card || !footer) {
                return;
            }
            card.style.minHeight = '';
            card.style.height = '';
        }

        function sizeZoneMapCanvas() {
            const col = document.querySelector('.zone-editor-page .zone-map-col');
            const wrap = document.querySelector('.zone-map-col .map-warper');
            const canvas = document.getElementById('map-canvas');
            if (!wrap || !canvas) {
                return false;
            }
            const input = wrap.querySelector('#pac-input');
            const inputH = input ? (input.offsetHeight + 12) : 0;
            const note = document.getElementById('zone-outside-parent');
            const noteH = note && !note.classList.contains('d-none') ? (note.offsetHeight + 8) : 0;
            const available = Math.max(col ? col.clientHeight : 0, 512);
            const height = Math.max(512, available - inputH - noteH);
            wrap.style.height = (height + inputH) + 'px';
            wrap.style.minHeight = (height + inputH) + 'px';
            canvas.style.width = '100%';
            canvas.style.height = height + 'px';
            canvas.style.minHeight = height + 'px';
            return canvas.offsetWidth >= 120 && canvas.offsetHeight >= 120;
        }

        function refreshZoneMapLayout() {
            if (!map || !googleMapsIsReady() || !google.maps.event) {
                return;
            }
            try {
                google.maps.event.trigger(map, 'resize');
                if (window.__zoneFitBoundsPending && window.__zoneFitBounds && !window.__zoneFitBounds.isEmpty()) {
                    window.__zoneFitBoundsPending = false;
                    map.fitBounds(window.__zoneFitBounds);
                    return;
                }
                const center = map.getCenter();
                if (center) {
                    map.setCenter(center);
                }
            } catch (e) {
                console.error('Zone map resize failed:', e);
            }
        }

        let zoneMapWait = 0;
        function ensureZoneMap() {
            if (window.__zoneMapPageId !== ZONE_MAP_PAGE_ID) {
                return;
            }
            const canvas = document.getElementById('map-canvas');
            if (!canvas) {
                return;
            }
            if (!googleMapsIsReady()) {
                if (zoneMapWait++ < 100) {
                    setTimeout(ensureZoneMap, 80);
                }
                return;
            }
            sizeZoneMapCanvas();
            if (!zoneMapContainerIsVisible()) {
                if (zoneMapWait++ < 100) {
                    setTimeout(ensureZoneMap, 80);
                }
                return;
            }
            zoneMapWait = 0;
            if (map && !canvas.querySelector('.gm-style')) {
                map = null;
            }
            if (!map) {
                safeInitialize();
            }
            requestAnimationFrame(function () {
                if (window.__zoneMapPageId !== ZONE_MAP_PAGE_ID) {
                    return;
                }
                sizeZoneMapCanvas();
                refreshZoneMapLayout();
                setTimeout(function () {
                    if (window.__zoneMapPageId !== ZONE_MAP_PAGE_ID) {
                        return;
                    }
                    sizeZoneMapCanvas();
                    refreshZoneMapLayout();
                }, 80);
                setTimeout(function () {
                    if (window.__zoneMapPageId !== ZONE_MAP_PAGE_ID) {
                        return;
                    }
                    sizeZoneMapCanvas();
                    refreshZoneMapLayout();
                    const live = document.getElementById('map-canvas');
                    if (live && !live.querySelector('.gm-style')) {
                        map = null;
                        safeInitialize();
                        refreshZoneMapLayout();
                    }
                }, 350);
            });
        }
        window.ensureZoneMap = ensureZoneMap;

        function bindZoneMapVisibilityWatch() {
            const canvas = document.getElementById('map-canvas');
            if (!canvas) {
                return;
            }
            if (canvas.dataset.zoneMapWatch !== '1' && typeof ResizeObserver !== 'undefined') {
                canvas.dataset.zoneMapWatch = '1';
                new ResizeObserver(function () {
                    if (!map || !canvas.querySelector('.gm-style')) {
                        ensureZoneMap();
                        return;
                    }
                    sizeZoneMapCanvas();
                    refreshZoneMapLayout();
                }).observe(canvas);
            }
            if (window.__zoneMapPageHandler) {
                ['turbo:load', 'turbo:frame-load', 'turbo:render', 'admin:page-loaded'].forEach(function (evt) {
                    document.removeEventListener(evt, window.__zoneMapPageHandler);
                });
            }
            window.__zoneMapPageHandler = function () {
                zoneMapWait = 0;
                ensureZoneMap();
                setTimeout(ensureZoneMap, 100);
                setTimeout(ensureZoneMap, 400);
            };
            ['turbo:load', 'turbo:frame-load', 'turbo:render', 'admin:page-loaded'].forEach(function (evt) {
                document.addEventListener(evt, window.__zoneMapPageHandler);
            });
        }

        bindZoneMapVisibilityWatch();
        ensureZoneMap();
        setTimeout(ensureZoneMap, 80);
        setTimeout(ensureZoneMap, 250);
        window.addEventListener('load', ensureZoneMap);

        $(function () {
            if (typeof window.initZoneParentSelect2Once === 'function') {
                window.initZoneParentSelect2Once();
            }
        });

        if (!ZONE_VIEW_ONLY) {
            function performValidation(event) {
                const child = getEffectiveChildPolygonForValidation();
                if (!child) {
                    event.preventDefault();
                    toastr.warning('{{ translate('Please draw your zone on the map') }}');
                    return;
                }
                if (!validateChildInsideParentIfNeeded(child)) {
                    event.preventDefault();
                    toastr.error(MSG_CHILD_OUTSIDE_PARENT);
                }
            }

            $('form').submit(function(event) {
                performValidation(event);
            });

            $('#pac-input').keydown(function(event) {
                if (event.keyCode === 13) {
                    performValidation(event);
                }
            });
        } else {
            $('#pac-input').keydown(function (event) {
                if (event.keyCode === 13) {
                    event.preventDefault();
                }
            });
        }

        $(".lang_link").on('click', function (e) {
            e.preventDefault();
            $(".lang_link").removeClass('active');
            $(".lang-form").addClass('d-none');
            $(this).addClass('active');

            let form_id = this.id;
            let lang = form_id.substring(0, form_id.length - 5);
            console.log(lang);
            $("#" + lang + "-form").removeClass('d-none');
        });
    })();
    </script>
@endpush
