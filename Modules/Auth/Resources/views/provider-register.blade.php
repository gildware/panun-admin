<!DOCTYPE html>
<html lang="en">
<head>
    <title>{{translate('Provider_Registration')}}</title>

    <meta http-equiv="X-UA-Compatible" content="IE=edge"/>
    <meta http-equiv="content-type" content="text/html; charset=utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <meta name="description" content=""/>
    <meta name="keywords" content=""/>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <?php
    $favIcon = getBusinessSettingsImageFullPath(key: 'business_favicon', settingType: 'business_information', path: 'business/',  defaultPath : 'assets/admin-module/img/placeholder.png')
    ?>
    <link rel="shortcut icon" href="{{ $favIcon }}"/>

    <link rel="preconnect" href="https://fonts.googleapis.com"/>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
    <link
        href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet"/>

    <link href="{{asset('assets/provider-module')}}/css/material-icons.css" rel="stylesheet"/>
    <link rel="stylesheet" href="{{asset('assets/provider-module')}}/css/bootstrap.min.css"/>
    <link rel="stylesheet" href="{{asset('assets/provider-module')}}/plugins/perfect-scrollbar/perfect-scrollbar.min.css"/>
    <link rel="stylesheet" href="{{asset('assets/provider-module')}}/css/toastr.css">
    <link rel="stylesheet" href="{{asset('assets/admin-module/plugins/swiper/swiper-bundle.min.css')}}">

    <link rel="stylesheet" href="{{asset('assets/provider-module')}}/css/style.css"/>
    <link rel="stylesheet" href="{{asset('assets/provider-module')}}/plugins/select2/select2.min.css"/>
    @include('adminmodule::layouts.partials._admin-ui-controls-assets')
    <link rel="stylesheet" href="{{asset('assets/common')}}/plugins/cropperjs/cropper.min.css"/>
    <link rel="stylesheet" href="{{asset('assets/common')}}/css/image-crop-upload.css"/>
</head>

<body>
    <div class="preloader"></div>

    <?php
    $logo = getBusinessSettingsImageFullPath(key: 'business_logo', settingType: 'business_information', path: 'business/',  defaultPath : 'assets/admin-module/img/placeholder.png');
    ?>

    <div class="dark-support">
        <div class="register-wrap style__two">
            <div class="register-left d-flex justify-content-center align-items-center bg-center" data-bg-img="{{asset('assets/provider-module')}}/img/media/login-bg.png">
                <div class="tf-box d-flex flex-column gap-3 align-items-center justify-content-center p-5 mx-5 h-75">
                    <div class="px-xl-5 text-center">
                        <img class="login-img login-logo mb-2"
                            src="{{ $logo  }}"
                            alt="{{ translate('logo') }}">
                        <h2 class="text-center text-dark mt-2">Your <strong class="c1">Right <br> Choice</strong> for On <br> Demand Business</h2>
                    </div>
                </div>
            </div>

            <div class="register-right-wrap bg-white">
                <div class="register-right mx-auto p-3">
                    <div class="text-center mb-5 d-flex flex-column gap-2 mt-3">
                        <h2 class="c1 fw-medium">{{translate('Self_Registration')}}</h2>
                        <p>{{translate('Sign up to provide service broadly')}}</p>
                    </div>

                    <form action="{{route('provider.auth.sign-up-submit')}}" method="POST" enctype="multipart/form-data" id="register-vertical-steps">
                        @csrf

                        <h3>{{translate('Step 1')}}</h3>
                        <section>
                            <div class="" id="register-form-p-0">
                                <h3 class="border-bottom mb-4 pb-2">{{translate('Basic Information')}}</h3>
                                <h5 class="border-bottom mb-4 pb-2">{{translate('General_Information')}}</h5>
                                <div class="mb-4">
                                    <div class="mb-30">
                                        <label class="mb-2 title-color">{{ translate('Provider_Type') }}</label>
                                        <div class="d-flex flex-wrap gap-3">
                                            <div class="form-check">
                                                <input class="form-check-input"
                                                       type="radio"
                                                       name="provider_type"
                                                       id="provider_type_individual"
                                                       value="individual"
                                                       {{ old('provider_type', 'individual') === 'individual' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="provider_type_individual">
                                                    {{ translate('Individual') }}
                                                </label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input"
                                                       type="radio"
                                                       name="provider_type"
                                                       id="provider_type_company"
                                                       value="company"
                                                       {{ old('provider_type', 'individual') === 'company' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="provider_type_company">
                                                    {{ translate('Company') }}
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mb-30 provider-company-fields">
                                        <div class="form-floating form-floating__icon">
                                            <input type="text" class="form-control"
                                                    value="{{old('company_name')}}" name="company_name"
                                                    placeholder="{{translate('Company_Name')}}">
                                            <label>{{translate('Company_Name')}} <span class="text-danger">*</span></label>
                                            <span class="material-icons">apartment</span>
                                        </div>
                                    </div>
                                    <div class="mb-30 provider-company-fields">
                                        <div class="form-floating form-floating__icon">
                                            <input type="email" id="company_email" class="form-control"
                                                    value="{{old('company_email')}}" name="company_email"
                                                    placeholder="{{translate('email')}}">
                                            <label>{{translate('email')}} <span class="text-danger">*</span></label>
                                            <span class="material-icons">mail</span>
                                        </div>
                                    </div>
                                    <div class="mb-30 provider-company-fields">
                                        <div class="country-picker-1">
                                            <input type="tel"
                                                   class="form-control"
                                                    value="{{old('company_phone')}}"
                                                   name="company_phone"
                                                    id="company_phone"
                                                    placeholder="{{translate('123 456 789')}}" maxlength="255">
                                        </div>
                                    </div>
                                    <div class="mb-30">
                                        <div class="form-floating form-floating__icon">
                                                <input type="text" class="form-control" name="company_address"
                                                            placeholder="{{translate('Address')}}" value="{{old('company_address')}}">
                                            <label>{{translate('Address')}} <span class="text-danger">*</span></label>
                                            <span class="material-icons">location_on</span>
                                        </div>
                                    </div>
                                    <div class="mb-30">
                                        <div class="d-flex flex-column align-items-center gap-3 text-center">
                                            <h5 class="mb-0">{{ translate('company_logo') }} (1:1) <span class="text-danger">*</span></h5>
                                            <div class="form-error-wrap upload-file">
                                                <input type="file" class="upload-file__input"
                                                        name="logo"
                                                       accept=".{{ implode(',.', array_column(IMAGEEXTENSION, 'key')) }}, |image/*"
                                                       data-maxFileSize="{{ readableUploadMaxFileSize('image') }}">
                                                <span class="upload-file__edit">
                                                        <span class="material-icons">edit</span>
                                                    </span>
                                                <div class="upload-file__img">
                                                    <img src="{{asset('assets/provider-module')}}/img/media/upload-file.png" alt="">
                                                </div>
                                            </div>
                                            <p class="opacity-75 max-w220 mb-0">
                                                {{ translate('Image format')}} - {{ implode(', ', array_column(IMAGEEXTENSION, 'key')) }}
                                                {{ translate("Image Size") }} - {{ translate('maximum size') }} {{ readableUploadMaxFileSize('image') }}
                                                {{ translate('Image Ratio') }} - 1:1
                                            </p>
                                        </div>
                                    </div>

                                    <div class="border-bottom d-flex align-items-center justify-content-between gap-2 pb-2 mb-4">
                                        <h5>{{translate('Contact Person Information')}}</h5>
                                        <div class="d-flex gap-2 align-items-center company-only">
                                            <label for="sameAsGI">{{translate('Same as general info')}}</label>
                                            <input type="checkbox" value="" id="sameAsGI">
                                        </div>
                                    </div>

                                    <div class="sameAsGI_div">
                                        <div class="mb-30">
                                            <div class="form-floating form-floating__icon">
                                                <input type="text" class="form-control"
                                                        value="{{old('contact_person_name')}}"
                                                        name="contact_person_name"
                                                        placeholder="{{translate('Contact_Person_Name')}}">
                                                <label>{{translate('Name')}} <span class="text-danger">*</span></label>
                                                <span class="material-icons">person</span>
                                            </div>
                                        </div>
                                        <div class="mb-30">
                                            <div class="country-picker-2">
                                                <input type="tel"
                                                       class="form-control"
                                                        value="{{old('contact_person_phone')}}"
                                                        id="contact_person_phone"
                                                        name="contact_person_phone"
                                                        placeholder="{{translate('123 456 789')}}">
                                            </div>
                                        </div>
                                        <div class="mb-30">
                                            <div class="form-floating form-floating__icon">
                                                <input type="email" class="form-control"
                                                        value="{{old('contact_person_email')}}"
                                                        name="contact_person_email"
                                                        placeholder="{{translate('Email')}}">
                                                <label>{{translate('Email')}} <span class="text-danger">*</span></label>
                                                <span class="material-icons">mail</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <h3>{{translate('Step 2')}}</h3>
                        <section>
                            <div class="">
                                <h5 class="border-bottom mb-4 pb-2">{{translate('Business_Information')}}</h5>
                                <div class="mb-4">
                                    <div class="mb-30">
                                        <div class="form-error-wrap">
                                            <select name="zone_id" id="zone_id" class="form-select js-select">
                                                <option value="0" selected
                                                        disabled>{{translate('Select_Zone')}}</option>
                                                @foreach($zones as $zone)
                                                    <option
                                                        value="{{$zone->id}}" {{old('zone_id')==$zone->id?'selected':''}}>{{$zone->name}}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="mb-30">
                                        <div id="location_map_div">
                                            <input id="pac-input" class="form-control w-auto"
                                                    data-toggle="tooltip"
                                                    data-placement="right"
                                                    data-original-title="{{ translate('search_your_location_here') }}"
                                                    type="text"
                                                    placeholder="{{ translate('search_here') }}"/>
                                            <div id="location_map_canvas"
                                                    class="overflow-hidden rounded h-100"></div>
                                        </div>
                                    </div>

                                    <div class="row">
                                        <div class="col-lg-6">
                                            <div class="mb-30">
                                                <div class="form-floating">
                                                    <input type="text" id="latitude" name="latitude"
                                                            class="form-control"
                                                            placeholder="{{ translate('Ex:') }} 23.8118428"
                                                            value="{{ old('latitude') }}" required
                                                            data-bs-toggle="tooltip" data-bs-placement="top"
                                                            title="{{translate('Select from map')}}" readonly>
                                                    <label for="latitude">{{ translate('latitude') }}</label>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-lg-6">
                                            <div class="mb-30">
                                                <div class="form-floating">
                                                    <input type="text" step="0.1" name="longitude"
                                                            class="form-control"
                                                            placeholder="{{ translate('Ex:') }} 90.356331"
                                                            id="longitude"
                                                            value="{{ old('longitude') }}" required
                                                            data-bs-toggle="tooltip" data-bs-placement="top"
                                                            title="{{translate('Select from map')}}" readonly>
                                                    <label for="longitude">{{ translate('longitude') }}</label>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-30">
                                        <div class="form-error-wrap">
                                            <select name="identity_type" id="identity_type"
                                                    class="form-select js-select">
                                                <option value="0" selected disabled>{{translate('Identity_Type')}}</option>
                                                <option value="passport" data-for="individual"
                                                        {{old('identity_type')=='passport'?'selected':''}}>
                                                    {{translate('passport')}}</option>
                                                <option value="nid" data-for="individual"
                                                        {{old('identity_type')=='nid'?'selected':''}}>
                                                    {{translate('Aadhar_Card')}}</option>
                                                <option value="driving_license" data-for="individual"
                                                        {{old('identity_type')=='driving_license'?'selected':''}}>
                                                    {{translate('driving_license')}}</option>
                                                <option value="trade_license" data-for="company"
                                                        {{old('identity_type')=='trade_license'?'selected':''}}>
                                                    {{translate('trade_license')}}</option>
                                                <option value="company_id" data-for="company"
                                                        {{old('identity_type')=='company_id'?'selected':''}}>
                                                    {{translate('Company_Id')}}</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="mb-30">
                                        <div class="form-floating form-floating__icon">
                                            <input type="text" class="form-control"
                                                    value="{{old('identity_number')}}" name="identity_number"
                                                    placeholder="{{translate('Identity_Number')}}">
                                            <label>{{translate('Identity_Number')}}</label>
                                            <span class="material-icons">badge</span>
                                        </div>
                                    </div>
                                    <div class="mb-4">
                                        <div class="form-error-wrap">
                                            <div class="mb-3">{{translate('Identity_Image')}}(2:1) <span class="text-danger">*</span></div>
                                            <div id="multi_image_picker2" class="row"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <h3>{{translate('Step 3')}}</h3>
                        <section>
                            <div class="">
                                <h5 class="border-bottom mb-4 pb-2">{{translate('account_Information')}}</h5>
                                <div class="mb-4">
                                    <div class="mb-30" data-bs-toggle="tooltip" data-bs-title="if you want to change
                                    mail you need to go to first stage">
                                        <div class="form-floating form-floating__icon">
                                            <input type="email" id="account_email" class="form-control"
                                                    value="{{old('account_email')}}" name="account_email"
                                                    placeholder="{{translate('Email')}}" readonly>
                                            <label>{{translate('Email')}} <span class="text-danger">*</span></label>
                                            <span class="material-icons">mail</span>
                                        </div>
                                    </div>
                                    <p class="text-muted small mb-0">
                                        {{ translate('New_providers_use_contact_phone_as_login_password') }}
                                    </p>
                                </div>
                            </div>
                        </section>

                        <h3>{{translate('Step 4')}}</h3>
                        <section>
                            <div class="">
                                <h5 class="border-bottom mb-4 pb-2">{{translate('Choose_Business_Plan')}}</h5>
                                <div class="choose_business_plan_wrap">
                                    <div class="d-flex flex-column gap-3">
                                        @if($commission)
                                            <label class="business-plan-option border active rounded p-3 d-flex justify-content-between gap-2">
                                                <div class="d-flex flex-column gap-2">
                                                    <h4>{{translate('Commision Base')}}</h4>
                                                    <div>{{translate('You_have_to_give_a_certain_percentage_of_commission_to_admin_for_every_booking_request')}}</div>
                                                </div>

                                                <input value="commision_base" type="radio" name="choose_business_plan" class="position-static w-26" checked>
                                            </label>
                                        @endif
                                        @if($subscription && count($formattedPackages) > 0)
                                            <label class="business-plan-option border rounded p-3 d-flex justify-content-between gap-2">
                                                <div class="d-flex flex-column gap-2">
                                                    <h4>{{translate('Subscription Base')}}</h4>
                                                    <div>{{translate('You_have_to_pay_a_certain_amount_in_every_month_/_year_to_admin_as_subscription_fee')}}</div>
                                                </div>

                                                <input value="subscription_base" type="radio" name="choose_business_plan" class="position-static w-26">
                                            </label>
                                        @endif
                                    </div>
                                </div>

                                @if($subscription)
                                    <div class="priceBoxSwiper-wrap">
                                        <h5 class="mt-4 mb-3 text-center">{{translate('Select Plan')}}</h5>
                                        <div class="w-100 mw-440">
                                            <div dir="ltr" class="swiper priceBoxSwiper">
                                                <div class="swiper-wrapper">
                                                    <input type="hidden" name="selected_package_id" id="selected-package-input" value="">

                                                    @foreach($formattedPackages as $index => $package)
                                                        <div class="swiper-slide h-auto">
                                                            <div class="price-box {{ $index == 1 ? 'active' : '' }} d-flex flex-column rounded-3 border h-100 package-option" data-id="{{ $package->id }}">
                                                                <div class="price-box__top d-flex gap-2 align-items-center justify-content-center px-2 py-4 text-center mb-3">
                                                                    <span class="material-symbols-outlined uncheck-icon">radio_button_unchecked</span>
                                                                    <span class="material-icons text-warning check-icon">check_circle</span>
                                                                    <h5 class="line-clamp-1">{{ $package->name }}</h5>
                                                                </div>

                                                                <div class="text-center min-h-62 d-flex flex-column justify-content-center">
                                                                    <strong class="h3">{{ with_currency_symbol($package->price) }}</strong>
                                                                    <div>{{ $package->duration }} {{translate('Days')}}</div>
                                                                </div>

                                                                <div class="px-2">
                                                                    <hr>
                                                                </div>

                                                                <div class="p-3 flex-grow-1 d-flex flex-column">
                                                                    <ul class="d-flex flex-column align-items-center gap-2 p-0 fs-12 mb-30">
                                                                        @foreach($package->feature_list as $feature)
                                                                            <li>{{ $feature }}</li>
                                                                        @endforeach
                                                                    </ul>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                                <div class="swiper-button-next"></div>
                                                <div class="swiper-button-prev"></div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="free_trial_or_payment_wrap">
                                    <div class="d-flex flex-column gap-3 mt-4">
                                        @if($freeTrialStatus)
                                            <label class="business-plan-option border active rounded p-3 d-flex justify-content-between gap-2">
                                                <div class="d-flex flex-column gap-2">
                                                    <h4>{{translate('Continue with')}} {{ $duration }} {{translate('Days')}} {{translate('Free Trial')}}</h4>
                                                    <div>{{translate('Use the system free for')}} {{ $duration }} {{translate('days')}}. {{translate('After that you
                                                        have to complete payments to continue')}}</div>
                                                </div>

                                                <input value="free_trial" type="radio" name="free_trial_or_payment" class="position-static w-26" checked>
                                            </label>
                                        @endif

                                        @if($digitalPayment)
                                            <label class="business-plan-option payment_methods_list_container border rounded p-3">
                                                <div class="d-flex justify-content-between gap-2">
                                                    <div class="d-flex flex-column gap-2">
                                                        <h4>{{translate('Select Payment Method')}}</h4>
                                                        <div>{{translate('You can use any of our secure payment method & get selected subscription plan features')}}</div>
                                                    </div>

                                                    <input value="payment" type="radio" name="free_trial_or_payment" class="position-static w-26">
                                                </div>
                                                <div class="payment_methods_list d-flex flex-column gap-3">
                                                    <input type="hidden" name="payment_platform" value="web">
                                                    <input type="hidden" name="callback" value="{{route('provider.auth.login')}}">
                                                    @foreach($paymentGateways ?? [] as $gateway)
                                                    <label class="payment-method-option border active rounded p-3 d-flex justify-content-between">
                                                        <div class="d-flex gap-2 align-items-center">
                                                            <img width="70" src="{{onErrorImage(
                                                                    $gateway['gateway_image'],
                                                                    asset('storage/app/public/payment_modules/gateway_image').'/' . $gateway['gateway_image'],
                                                                    asset('assets/admin-module/img/placeholder.png') ,
                                                                    'payment_modules/gateway_image/')}}" alt="{{translate('gateway image')}}">
                                                            <div>{{ $gateway['label'] }}</div>
                                                        </div>

                                                        <input value="{{ $gateway['gateway'] }}" type="radio" name="payment_method" class="position-static" {{ $loop->first ? 'checked' : '' }}>
                                                    </label>
                                                    @endforeach
                                                </div>
                                            </label>
                                        @endif
                                    </div>
                                </div>
                                @endif
                            </div>
                        </section>
                    </form>
                </div>
            </div>
        </div>
        <?php
            $addressLat = \Modules\BusinessSettingsModule\Entities\BusinessSettings::where('key_name','address_latitude')->first()?->live_values ?? 23.811842872190;
            $addressLong = \Modules\BusinessSettingsModule\Entities\BusinessSettings::where('key_name','address_longitude')->first()?->live_values ?? 23.811842872190;
        ?>
    </div>

    <script src="{{asset('assets/provider-module')}}/js/jquery-3.6.0.min.js"></script>
    <script src="{{asset('assets/provider-module')}}/js/bootstrap.bundle.min.js"></script>
    <script src="{{asset('assets/provider-module')}}/plugins/select2/select2.min.js"></script>
    <script src="{{asset('assets/common')}}/plugins/cropperjs/cropper.min.js"></script>
    <script src="{{asset('assets/common')}}/js/image-crop-upload.js"></script>
    <script src="{{asset('assets/provider-module')}}/plugins/perfect-scrollbar/perfect-scrollbar.min.js"></script>
    <script src="{{asset('assets/provider-module')}}/js/main.js"></script>
    <script src="{{asset('assets/admin-module')}}/plugins/swiper/swiper-bundle.min.js"></script>

    <script src="{{asset('assets/provider-module')}}/js/sweet_alert.js"></script>
    <script src="{{asset('assets/provider-module')}}/js/toastr.js"></script>
    {!! Toastr::message() !!}

    <script src="{{asset('assets/provider-module')}}/plugins/jquery-steps/jquery.steps.min.js"></script>
    <script src="{{asset('assets/provider-module')}}/plugins/jquery-validation/jquery.validate.min.js"></script>
    <script src="{{asset('assets/admin-module')}}/js/helper.js"></script>

    {{--country code --}}
    <span class="system-default-country-code" data-value="in" data-initial-country="in"></span>
    <link rel="stylesheet" href="{{asset('assets/libs/intl-tel-input/css/intlTelInput.css')}}"/>
    <script src="{{ asset('assets/libs/intl-tel-input/js/intlTelInput.js') }}"></script>
    <script src="{{ asset('assets/libs/intl-tel-input/js/utils.js') }}"></script>
    <script src="{{ asset('assets/libs/intl-tel-input/js/intlTelInout-validation.js') }}"></script>

    <script src="{{ asset('assets/common/js/file-size-type-validation.js') }}"></script>

    <script>
        "use strict";

        document.addEventListener('DOMContentLoaded', function () {
            const packageOptions = document.querySelectorAll('.package-option');
            const selectedPackageInput = document.getElementById('selected-package-input');
            const initialSelectedPackage = document.querySelector('.package-option.active');
            if (initialSelectedPackage) {
                selectedPackageInput.value = initialSelectedPackage.dataset.id;
            }

            packageOptions.forEach(option => {
                option.addEventListener('click', function () {
                    packageOptions.forEach(opt => opt.classList.remove('active'));
                    this.classList.add('active');
                    selectedPackageInput.value = this.dataset.id;
                });
            });
        });

        $(document).ready(function () {
            function toggleProviderTypeUI() {
                const providerType = $("input[name='provider_type']:checked").val();
                const isIndividual = providerType === "individual";

                if (isIndividual) {
                    $(".provider-company-fields").hide();
                    $(".company-only").hide();
                } else {
                    $(".provider-company-fields").show();
                    $(".company-only").show();
                }

                const $identityType = $("select[name='identity_type']");
                const $options = $identityType.find("option[data-for]");
                $options.each(function () {
                    const forType = $(this).data('for');
                    const shouldEnable = isIndividual ? forType === 'individual' : forType === 'company';
                    $(this).prop('disabled', !shouldEnable);
                });

                if ($identityType.find("option:selected").prop('disabled')) {
                    $identityType.find("option:not(:disabled)").first().prop('selected', true);
                }
            }

            toggleProviderTypeUI();
            $("input[name='provider_type']").on("change", toggleProviderTypeUI);

            function updateAccountFromContactPerson() {
                $('#account_email').val($('[name="contact_person_email"]').val());

                const dialCode = $('.country-picker-2 .iti__selected-dial-code').text();
                const contactPhone = $('#contact_person_phone').val();
                if (dialCode) {
                    $('#account_phone').val(`${dialCode} ${contactPhone}`);
                } else {
                    $('#account_phone').val(contactPhone);
                }
            }

            $('[name="contact_person_email"]').on("change keyup paste", function () {
                updateAccountFromContactPerson();
            });
            $("#contact_person_phone").on("change keyup paste", function () {
                updateAccountFromContactPerson();
            });

            // Initial set.
            updateAccountFromContactPerson();

            $('#sameAsGI').on('change', function() {
                if ($("input[name='provider_type']:checked").val() === 'individual') return;
                if ($(this).is(':checked')) {
                    $('[name="contact_person_name"]').val($('[name="company_name"]').val());
                    $('[name="contact_person_email"]').val($('#company_email').val());

                    let companyPhone = $('#company_phone').val();
                    let dialCode = $('.country-picker-1 .iti__selected-dial-code').text();
                    let fullPhoneNumber = dialCode + companyPhone.replace(dialCode, '');

                    $('#contact_person_phone').val(fullPhoneNumber);

                    $('[name="contact_person_phone"]').val(companyPhone.replace(dialCode, ''));
                    $('.country-picker-phone-number2').val(fullPhoneNumber);

                    $('.country-picker-2').find('.iti__selected-dial-code').text(dialCode);
                    $('.country-picker-2').find('.iti__selected-flag .iti__flag').attr('class', $('.country-picker-1').find('.iti__flag').attr('class'));

                } else {
                    $('[name="contact_person_name"]').val('');
                    $('[name="contact_person_email"]').val('');
                    $('#contact_person_phone').val('');
                    $('.country-picker-phone-number2').val('');
                }
                updateAccountFromContactPerson();
            });



            let swiper = new Swiper(".priceBoxSwiper", {
                slidesPerView: 1.8,
                spaceBetween: 10,
                centeredSlides: true,
                initialSlide: 1,
                navigation: {
                    nextEl: ".swiper-button-next",
                    prevEl: ".swiper-button-prev",
                },
            });
        });

    </script>

    <script>
        (function ($) {
            "use strict";


            let company_phone = undefined;
            let contact_person_phone = undefined;


            let formWizard = $("#register-vertical-steps");

            // Form validation with jQuery
            formWizard.validate({
                errorPlacement: function (error, element) {
                    element.parents('.form-floating, .form-error-wrap').after(error);
                },
            });

            function setValidationRulesAndMessages(rules, messages) {
                formWizard.validate().settings.rules = rules;
                formWizard.validate().settings.messages = messages;
            }

            function handleImageUploadValidation() {
                let uploaded = $("#multi_image_picker2 > .spartan_item_wrapper").length < 2;
                if (uploaded) {
                    var errorMessageElement = formWizard.find(".coba-identity-img-err");

                    if (errorMessageElement.length > 0) {
                        errorMessageElement.text("Please Upload identity Image");
                    } else {
                        formWizard.find("#multi_image_picker2").parents(".form-error-wrap").after(`<span class="text-danger coba-identity-img-err">Please Upload identity Image</span>`);
                    }
                    return false;
                } else {
                    formWizard.find(".coba-identity-img-err").remove();
                }
                return true;
            }

            let firstClick = true;
            formWizard.steps({
                headerTag: "h3",
                bodyTag: "section",
                transitionEffect: "fade",
                stepsOrientation: "vertical",
                autoFocus: true,
                labels: {
                    finish: "Complete",
                    next: "Next",
                    previous: "Previous"
                },
                onStepChanging: function (event, currentIndex, newIndex) {
                    if (newIndex < currentIndex) {
                        return true;
                    }

                    switch (currentIndex) {
                        case 0:
                            const providerType = $("input[name='provider_type']:checked").val();

                            if (providerType === 'individual') {
                                setValidationRulesAndMessages({
                                    provider_type: "required",
                                    company_name: {},
                                    company_email: {},
                                    company_phone: {},
                                    company_address: "required",
                                    logo: "required",
                                    contact_person_name: "required",
                                    contact_person_phone: "required",
                                    contact_person_email: "required",
                                }, {
                                    company_address: "Please enter your address",
                                    logo: "Please upload logo",
                                    contact_person_name: "Please enter your name",
                                    contact_person_phone: "Please enter your phone",
                                    contact_person_email: "Please enter a valid email address",
                                });
                            } else {
                                setValidationRulesAndMessages({
                                    provider_type: "required",
                                    company_name: "required",
                                    company_email: {
                                        required: true,
                                        email: true
                                    },
                                    company_phone: "required",
                                    company_address: "required",
                                    logo: "required",
                                    contact_person_name: "required",
                                    contact_person_phone: "required",
                                    contact_person_email: "required",
                                }, {
                                    company_name: "Please enter your name",
                                    company_phone: "Please enter your phone",
                                    company_phone_2: "Please enter your phone",
                                    company_email: "Please enter a valid email address",
                                    company_address: "Please enter your address",
                                    logo: "Please upload logo",
                                    contact_person_name: "Please enter your name",
                                    contact_person_phone: "Please enter your phone",
                                    contact_person_email: "Please enter a valid email address",
                                });
                            }

                            formWizard.validate().settings.ignore = ":disabled,:hidden";
                            if (!formWizard.valid()) {
                                return false;
                            }

                            // Account info defaults to contact person details.
                            let email = $('[name="contact_person_email"]').val();
                            let contactPhone = $('#contact_person_phone').val();
                            let dialCode = $('.country-picker-2 .iti__selected-dial-code').text();
                            let phone = dialCode + contactPhone.replace(dialCode, '');

                            let isValid = false;

                            $.ajax({
                                url: "{{ route('check-unique-user') }}",
                                type: "POST",
                                headers: {
                                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                                },
                                data: {
                                    email: email,
                                    phone: phone,
                                },
                                async: false,
                                success: function (response) {
                                    if (response.success) {
                                        isValid = true;
                                    } else {
                                        if (response.email_exists) {
                                            toastr.error('Email already exists')
                                        }
                                        if (response.phone_exists) {
                                            toastr.error('Phone already exists')
                                        }
                                        isValid = false;
                                    }
                                },
                                error: function () {
                                    isValid = false;
                                }
                            });
                            return isValid;

                        //    break;
                        case 1:
                            setValidationRulesAndMessages({
                                zone_id: "required",
                                latitude: "required",
                                longitude: "required",
                                identity_type: "required",
                                identity_number: "required",
                            }, {
                                zone_id: "Please enter your Zone",
                                latitude: "Please enter latitude",
                                longitude: "Please enter longitude",
                                identity_type: "Please enter identity type",
                                identity_number: "Please enter identity number",
                            });

                            if (!handleImageUploadValidation()) {
                                return false;
                            }
                            break;
                        case 2:
                            setValidationRulesAndMessages({
                                account_email: "required",
                            }, {
                                account_email: "Please enter email",
                            });
                            break;
                    }

                    formWizard.validate().settings.ignore = ":disabled,:hidden";

                    return formWizard.valid();
                },
                onFinished: function (event, currentIndex) {
                    event.preventDefault();
                    firstClick = $('body').hasClass('subscription_base');

                    if(firstClick){
                        $(".choose_business_plan_wrap").slideUp();
                        $(".priceBoxSwiper-wrap").slideUp();
                        $(".free_trial_or_payment_wrap").slideDown();
                        $("a[href='#finish']").text('Register');
                        $('body').removeClass('subscription_base');
                    } else {
                        formWizard.submit();
                    }
                }
            });

        })(jQuery);
    </script>


    <script src="{{asset('assets/provider-module')}}/js//tags-input.min.js"></script>
    <script src="{{asset('assets/provider-module')}}/js/spartan-multi-image-picker.js"></script>
    <script src="https://maps.googleapis.com/maps/api/js?key={{business_config('google_map', 'third_party')?->live_values['map_api_key_client']}}&libraries=places&v=3.45.8"></script>
    <script>
        "use strict";

        let maxSizeReadable = "{{ readableUploadMaxFileSize('image') }}"; // "2MB"
        let maxFileSize = 2 * 1024 * 1024; // default 2MB

        if (maxSizeReadable.toLowerCase().includes('mb')) {
            maxFileSize = parseFloat(maxSizeReadable) * 1024 * 1024;
        } else if (maxSizeReadable.toLowerCase().includes('kb')) {
            maxFileSize = parseFloat(maxSizeReadable) * 1024;
        }

        function setAcceptForAllInputs() {
            const allowedExtensions = ".{{ implode(',.', array_column(IMAGEEXTENSION, 'key')) }},"

            $('#multi_image_picker2 input[type=file]').each(function() {
                $(this).attr('accept', allowedExtensions);
            });
        }

        setAcceptForAllInputs();

        $("#multi_image_picker2").spartanMultiImagePicker({
            fieldName: 'identity_images[]',
            maxCount: 2,
            allowedExt: 'png|jpg|jpeg|webp|gif',
            rowHeight: 'auto',
            groupClassName: 'col-6',
            maxFileSize: maxFileSize,
            dropFileLabel: "{{translate('Drop_here')}}",
            placeholderImage: {
                image: '{{asset('assets/admin-module')}}/img/media/banner-upload-file.png',
                width: '100%',
            },

            onAddRow() {
                setAcceptForAllInputs()
            },
            onRenderedPreview: function (index) {
                toastr.success('{{translate('Image_added')}}', {
                    CloseButton: true,
                    ProgressBar: true
                });
            },
            onExtensionErr: function (index, file) {
                toastr.error('{{ translate("Please only input png|jpg|jpeg|gif|webp type file") }}', {
                    CloseButton: true,
                    ProgressBar: true
                });
            },
            onSizeErr: function () {
                toastr.error('File size must be less than ' + maxSizeReadable);
            }
        });

        @if ($errors->any())
        @foreach($errors->all() as $error)
        toastr.error('{{$error}}', Error, {
            CloseButton: true,
            ProgressBar: true
        });
        @endforeach
        @endif

        function readURL(input) {
            if (input.files && input.files[0]) {
                var reader = new FileReader();

                reader.onload = function (e) {
                    $('#viewer').attr('src', e.target.result);
                }

                reader.readAsDataURL(input.files[0]);
            }
        }

        $("#customFileEg1").change(function () {
            readURL(this);
        });




        $(document).ready(function () {
            function initAutocomplete(mapCanvasId) {
                var myLatLng = {
                    lat: {{ $addressLat }},
                    lng: {{ $addressLong }}
                };
                const map = new google.maps.Map(document.getElementById(mapCanvasId), {
                    center: {
                        lat: {{ $addressLat }},
                        lng: {{ $addressLong }}
                    },
                    zoom: 13,
                    mapTypeId: "roadmap",
                });

                var marker = new google.maps.Marker({
                    position: myLatLng,
                    map: map,
                });

                marker.setMap(map);
                var geocoder = geocoder = new google.maps.Geocoder();
                google.maps.event.addListener(map, 'click', function (mapsMouseEvent) {
                    var coordinates = JSON.stringify(mapsMouseEvent.latLng.toJSON(), null, 2);
                    var coordinates = JSON.parse(coordinates);
                    var latlng = new google.maps.LatLng(coordinates['lat'], coordinates['lng']);
                    marker.setPosition(latlng);
                    map.panTo(latlng);

                    document.getElementById('latitude').value = coordinates['lat'];
                    document.getElementById('longitude').value = coordinates['lng'];


                    geocoder.geocode({
                        'latLng': latlng
                    }, function (results, status) {
                        if (status == google.maps.GeocoderStatus.OK) {
                            if (results[1]) {
                                document.getElementById('address').innerHtml = results[1].formatted_address;
                            }
                        }
                    });
                });

                const input = document.getElementById("pac-input");
                const searchBox = new google.maps.places.SearchBox(input);
                map.controls[google.maps.ControlPosition.TOP_CENTER].push(input);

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
                        var mrkr = new google.maps.Marker({
                            map,
                            title: place.name,
                            position: place.geometry.location,
                        });
                        google.maps.event.addListener(mrkr, "click", function (event) {
                            document.getElementById('latitude').value = this.position.lat();
                            document.getElementById('longitude').value = this.position.lng();
                        });

                        markers.push(mrkr);

                        if (place.geometry.viewport) {
                            bounds.union(place.geometry.viewport);
                        } else {
                            bounds.extend(place.geometry.location);
                        }
                    });
                    map.fitBounds(bounds);
                });
            };
            initAutocomplete("location_map_canvas");
        });


        $('.__right-eye').on('click', function () {
            if ($(this).hasClass('active')) {
                $(this).removeClass('active')
                $(this).find('i').removeClass('tio-invisible')
                $(this).find('i').addClass('tio-hidden-outlined')
                $(this).siblings('input').attr('type', 'password')
            } else {
                $(this).addClass('active')
                $(this).siblings('input').attr('type', 'text')


                $(this).find('i').addClass('tio-invisible')
                $(this).find('i').removeClass('tio-hidden-outlined')
            }
        })

        $('.js-select').select2({ width: '100%', minimumResultsForSearch: 0 });
    </script>
    @include('adminmodule::layouts.partials._admin-ui-dialog')
    @include('adminmodule::layouts.partials._admin-ui-controls-scripts')
</body>
</html>
