<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta http-equiv="x-ua-compatible" content="ie=edge">
    <title>{{translate('invoice')}}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans:wght@400;500;700&display=swap" rel="stylesheet">
    <script src="{{asset('assets/js/bootstrap.min.js')}}"></script>
    <script src="{{asset('assets/js/jquery.min.js')}}"></script>
    <style>
        body {
            background-color: #F9FCFF;
            font-size: 10px !important;
            line-height: 1.6;
            font-family: "Noto Sans", "DejaVu Sans", "Inter", ui-sans-serif, system-ui, sans-serif;
        }

        a {
            color: rgb(65, 83, 179) !important;
            text-decoration: none !important;
        }

        @media print {
            a {
                text-decoration: none !important;
                -webkit-print-color-adjust: exact;
            }
        }

        #invoice {
            padding: 30px;
        }

        .invoice {
            position: relative;
            min-height: 972px;
            max-width: 972px;
            margin-left: auto;
            margin-right: auto;

        }

        .white-box-content {
            background-color: #FFF;
            border: 1px solid #e5e5e5;
            padding: 15px
        }

        .invoice header {
            margin-bottom: 16px;
        }

        .invoice .contacts {
            margin-bottom: 16px
        }

        .invoice .company-details,
        .invoice .invoice-details {
            text-align: right
        }

        .invoice .thanks {
            margin-top: 60px;
            margin-bottom: 30px
        }

        .invoice .footer {
            background-color: rgba(4, 97, 165, 0.05);
        }

        @media print {
            .invoice .notices {
                background-color: #F7F7F7 !important;
                -webkit-print-color-adjust: exact;
            }
        }

        .invoice table {
            width: 100%;
            border-collapse: collapse;
            border-spacing: 0;
        }

        .invoice table td, .invoice table th {
            padding: 15px;
        }

        .invoice table th {
            white-space: nowrap;
            font-weight: 500;
            background-color: rgba(4, 97, 165, 0.05);
        }

        @media print {
            .invoice table th {
                background-color: rgba(4, 97, 165, 0.05) !important;
                -webkit-print-color-adjust: exact;
            }
        }

        .invoice table tfoot td {
            background: 0 0;
            border: none;
            white-space: nowrap;
            text-align: right;
            padding: 8px 14px;
        }

        .invoice table tfoot tr:first-child td {
            padding-top: 16px;
        }

        .fw-700 {
            font-weight: 700;
        }

        .fs-9 {
            font-size: 9px !important;
        }

        .fs-8 {
            font-size: 8px !important;
        }

        .lh-1 {
            line-height: 1;
        }

        .rounded-12 {
            border-radius: 12px;
        }

        .fz-12 {
            font-size: 12px;
        }
        .d-flex {
            display: flex;
        }
        .flex-column {
            flex-direction: column;
        }
.border-bottom {
    border-bottom: 1px solid #e5e5e5
}
.text-right {
    text-align: right;
}
.text-left {
    text-align: left;
}
.text-center {
    text-align:center
}
h1, h2,h3,h4, h5, h6 {
    margin: 0
}
.p-0 {
    padding: 0 !important
}
    </style>
</head>
<body>
<div id="invoice">
    <div class="invoice d-flex flex-column">
        <div>
            <table>
                <tbody>
                @php
                    $invoice_business_name = business_config('business_name','business_information');
                @endphp
                <tr>
                    <td colspan="2" class="text-center" style="padding-bottom: 12px; padding-top: 0;">
                        <div class="fw-700" style="font-size: 17px;">{{ $invoice_business_name->live_values ?? '' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <h3 class="text-uppercase fw-700">{{translate("invoice")}}</h3>
                        <div>{{translate('Booking')}} #{{$booking->readable_id}} <img src="{{ asset('assets/admin-module/img/repeat.png') }}" width="15px" height="15px" alt=""></div>
                        <div>{{translate('date')}}: {{date('d-M-Y h:ia',strtotime($booking->created_at))}}</div>
                    </td>
                    <td class="company-details">
                        <a target="_blank" href="#">
                            @php
                                $logo = getBusinessSettingsImageFullPath(key: 'business_logo', settingType: 'business_information', path: 'business/', defaultPath: 'assets/placeholder.png');
                            @endphp
                            <img width="84" height="17"
                                 src="{{$logo}}" alt="{{ translate('logo') }}"
                                 data-holder-rendered="true"/>
                        </a>
                        @php
                            $business_email = business_config('business_email','business_information');
                            $business_phone = business_config('business_phone','business_information');
                            $business_address = business_config('business_address','business_information');
                        @endphp
                        <div class="mt-2">{{$business_address->live_values}}</div>
                        <div>{{$business_phone->live_values}}</div>
                        <div>Official call / WhatsApp: {{ config('leadmanagement.progress.official_phone', '+91-8899881555') }}</div>
                        <div>{{$business_email->live_values}}</div>
                    </td>
                </tr>
                </tbody>
            </table>

            @php
                $customer_name = $booking->booking->customer ? $booking?->booking?->customer?->first_name.' '.$booking?->booking?->customer?->last_name : $booking?->booking?->service_address?->contact_person_name;
                $customer_phone = $booking->booking->customer ? $booking?->booking?->customer?->phone : $booking?->booking?->service_address?->contact_person_number;
            @endphp

            <div class="white-box-content border rounded-12 border">
                <table>
                    <tr>
                        <td class="border-bottom p-0">
                            <table>
                                <tr>
                                <td>
                                    <div class="fs-9">{{translate('Customer')}}</div>
                                    <div>{{$customer_name}}</div>
                                </td>
                                <td>
                                    <div class="fs-9">{{translate('phone')}}</div>
                                    <div>{{$customer_phone}}</div>
                                </td>
                                <td>
                                    <div class="fs-9">{{translate('email')}}</div>
                                    <div>{{$booking?->booking?->customer?->email}}</div>
                                </td>
                                </tr>
                            </table>
                        </td>
                        <td class="border-bottom">
                            <div class="text-right">
                                <div>{{translate('Invoice of')}} ({{currency_code()}})</div>
                                <h5 style="font-size:20px; font-weight: 700;margin:0;color:#007bff">{{with_currency_symbol($visitInvoiceGrandTotal)}}</h5>
                            </div>
                        </td>
                    </tr>
                </table>

                <div class="p-3">
                    <table>
                        <tr class="row contacts">
                            <td class="border-left">
                                <h6 class="fz-12">{{translate('Service Address')}}</h6>
                                <div class="fs-9">
                                    @if($booking->service_location == 'provider')
                                        @if($booking->provider_id != null)
                                            @if($booking->provider)
                                                {{ translate('Provider address') }} : {{ $booking->provider->company_address ?? '' }}
                                            @else
                                                {{ translate('Provider Unavailable') }}
                                            @endif
                                        @else
                                            {{ translate('Provider address') }} : {{ translate('The Service Location will be available after this booking accepts or assign to a provider') }}
                                        @endif
                                    @else
                                        {{ translate('Customer address') }} : {{$booking?->booking->service_address?->address??translate('not_available')}}
                                    @endif
                                </div>

                                <div class="fs-9" style="margin-left: 10px">
                                    @if($booking->service_location == 'provider')
                                        #{{ translate('Note') }} : {{ translate('Customer has to go to Service location') }} <b>({{ translate('Provider location') }})</b> {{ translate('in order to receive this service') }}
                                    @else
                                        #{{ translate('Note') }} : {{ translate('Provider will be arrived at Service location') }} <b>({{ translate('Customer location') }})</b> {{ translate('to provide the selected services') }}
                                    @endif
                                </div>
                            </td>

                            <td class="border-left">
                                <h6 class="fz-12">{{translate('Service Time')}}</h6>
                                <div class="fs-9">{{translate('Request Date')}}
                                    : {{date('d-M-Y h:ia',strtotime($booking->created_at))}}</div>
                                <div class="fs-9">{{translate('Service Date')}}
                                    : {{date('d-M-Y h:ia',strtotime($booking->service_schedule))}}</div>
                            </td>

                            <td>
                                <div>
                                    <div class="fs-9">{{translate('Payment')}}</div>
                                    <div class="mt-1">{{ str_replace(['_', '-'], ' ', $booking->payment_method) }}</div>
                                </div>
{{--                                <div class="mt-3">--}}
{{--                                    <div class="fs-9">{{translate('Reference ID')}}</div>--}}
{{--                                    <div class="mt-1">{{$booking->booking->readable_id}}</div>--}}
{{--                                </div>--}}
                            </td>
                        </tr>
                    </table>

                    <table cellspacing="0" cellpadding="0">
                        <thead>
                        <tr>
                            <th class="text-left">{{translate('SL')}}</th>
                            <th class="text-left text-uppercase">{{translate('description')}}</th>
                            <th class="text-center text-uppercase">{{translate('qty')}}</th>
                            <th class="text-right text-uppercase">{{translate('cost')}}</th>
                            <th class="text-right text-uppercase">{{translate('total')}}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @php
                            $sub_total = 0;
                            $sl = 0;
                            $extraServices = $visitInvoiceExtras ?? collect();
                            $extraServicesTotal = $visitInvoiceExtrasTotal ?? $extraServices->sum('total');
                            $fbsInvSvcDiscP = round(($booking->total_discount_amount ?? 0) + get_booking_extra_service_line_discount_total($booking), 2);
                            $showCampaignDiscount = ($booking->total_campaign_discount_amount ?? 0) > 0;
                            $showCouponDiscount = ($booking->total_coupon_discount_amount ?? 0) > 0;
                            $showTax = ($booking->total_tax_amount ?? 0) > 0;
                            $showExtraFee = ($booking->extra_fee ?? 0) > 0;
                            $invoiceAcRows = [];
                            if (is_array($booking->additional_charges_breakdown)) {
                                foreach ($booking->additional_charges_breakdown as $acRow) {
                                    if (($acRow['amount'] ?? 0) > 0) {
                                        $invoiceAcRows[] = $acRow;
                                    }
                                }
                            }
                            $showAcBreakdown = count($invoiceAcRows) > 0;
                            $invoiceTotal = $visitInvoiceGrandTotal ?? (($booking->total_booking_amount ?? 0) + $extraServicesTotal);
                            $showRefund = ! empty($visitInvoiceShowRefund);
                        @endphp
                        @foreach($booking->detail as $item)
                            @php
                                $sl = $sl + 1;
                                $slLabel = strlen((string) $sl) == 1 ? '0' . $sl : (string) $sl;
                                $sub_total = $sub_total + ($item->service_cost * $item->quantity);
                                $itemServiceName = $item->service ? $item->service->name : '';
                            @endphp
                            <tr>
                                <td class="border-bottom text-left">{{ $slLabel }}</td>
                                <td class="border-bottom text-left">
                                    <div>{{ $itemServiceName }}</div>
                                    <div>{{ $item->variant_key }}</div>
                                </td>
                                <td class="border-bottom text-center">{{ $item->quantity }}</td>
                                <td class="border-bottom text-right">{{ with_currency_symbol($item->service_cost) }}</td>
                                <td class="border-bottom text-right">{{ with_currency_symbol($item->total_cost) }}</td>
                            </tr>
                        @endforeach
                        @foreach($extraServices as $extra)
                            @php
                                $sl = $sl + 1;
                                $slLabel = strlen((string) $sl) == 1 ? '0' . $sl : (string) $sl;
                                $extraTypeLabel = $extra->type === 'spare_part' ? translate('Spare_Part') : translate('Service');
                            @endphp
                            <tr>
                                <td class="border-bottom text-left">{{ $slLabel }}</td>
                                <td class="border-bottom text-left">
                                    <div>{{ $extra->title }}</div>
                                    @if($extra->details)
                                        <div class="text-muted">{{ Str::limit($extra->details, 50) }}</div>
                                    @endif
                                    <div class="text-capitalize">{{ $extraTypeLabel }}</div>
                                </td>
                                <td class="border-bottom text-center">{{ $extra->quantity }}</td>
                                <td class="border-bottom text-right">{{ with_currency_symbol($extra->price) }}</td>
                                <td class="border-bottom text-right">{{ with_currency_symbol($extra->total) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot>
                        <tr>
                            <td colspan="3"></td>
                            <td class="">{{translate('subtotal')}}</td>
                            <td>{{with_currency_symbol($sub_total)}}</td>
                        </tr>
                        @if($fbsInvSvcDiscP > 0)
                        <tr>
                            <td colspan="3"></td>
                            <td>{{translate('Discount')}}</td>
                            <td>- {{with_currency_symbol($fbsInvSvcDiscP)}}</td>
                        </tr>
                        @endif
                        @if($showCampaignDiscount)
                        <tr>
                            <td colspan="3"></td>
                            <td>{{translate('Campaign_Discount')}}</td>
                            <td>- {{with_currency_symbol($booking->total_campaign_discount_amount)}}</td>
                        </tr>
                        @endif
                        @if($showCouponDiscount)
                        <tr>
                            <td colspan="3"></td>
                            <td class="">{{translate('Coupon_Discount')}} </td>
                            <td>- {{with_currency_symbol($booking->total_coupon_discount_amount)}}</td>
                        </tr>
                        @endif
                        <tr>
                            <td colspan="3"></td>
                            <td class="">{{translate('Referral_Discount')}} </td>
                            <td>- {{with_currency_symbol($booking->total_referral_discount_amount)}}</td>
                        </tr>
                        @if($showTax)
                        <tr>
                            <td colspan="3"></td>
                            <td class="">{{ company_default_tax_label() }} (%)</td>
                            <td>+ {{with_currency_symbol($booking->total_tax_amount)}}</td>
                        </tr>
                        @endif
                        @if($showExtraFee)
                            @if($showAcBreakdown)
                                @foreach($invoiceAcRows as $acRow)
                                    <tr>
                                        <td colspan="2"></td>
                                        <td colspan="2" class="text-uppercase">{{ $acRow['name'] ?? translate('Additional_charges') }}</td>
                                        <td>+ {{ with_currency_symbol($acRow['amount'] ?? 0) }}</td>
                                    </tr>
                                @endforeach
                            @else
                                <tr>
                                    <td colspan="2"></td>
                                    <td colspan="2" class="text-uppercase">{{ translate('Additional_charges') }}</td>
                                    <td>+ {{ with_currency_symbol($booking->extra_fee) }}</td>
                                </tr>
                            @endif
                        @endif
                        @if($extraServicesTotal > 0)
                            <tr>
                                <td colspan="3"></td>
                                <td>{{ translate('Extra_Services') }}</td>
                                <td>+ {{ with_currency_symbol($extraServicesTotal) }}</td>
                            </tr>
                        @endif
                        <tr>
                            <td colspan="3"></td>
                            <td class="fw-700 border-top">{{translate('Total')}}</td>
                            <td class="fw-700 border-top">{{ with_currency_symbol($invoiceTotal) }}</td>
                        </tr>

                        @if($showRefund)
                            <tr>
                                <td colspan="3"></td>
                                <td class="fw-700">{{translate('Refund')}}</td>
                                <td class="fw-700">{{with_currency_symbol(abs($booking->additional_charge))}}</td>
                            </tr>
                        @endif
                        </tfoot>
                    </table>
                </div>

                <div class="mt-5 text-center mb-4">{{translate('Thanks for using our service')}}.</div>
            </div>
        </div>

        <div style="padding:24px 0">
            <div class="fw-700">{{translate('Terms & Conditions')}}</div>
            <div>{{translate('Change of mind is not applicable as a reason for refund')}}</div>
        </div>

        <table class="footer">
            <tr>
                <td>
                    <div class="text-left">
                        {{Request()->getHttpHost()}}
                    </div>
                </td>
                <td>
                    <div class="text-center">
                        {{$business_phone->live_values}}
                    </div>
                </td>
                <td>
                    <div class="text-right">
                        {{$business_email->live_values}}
                    </div>
                </td>
            </tr>
        </table>
    </div>
</div>

<script>
    "use strict";

    function printContent(el) {
        var restorepage = $('body').html();
        var printcontent = $('#' + el).clone();
        $('body').empty().html(printcontent);
        window.print();
        $('body').html(restorepage);
    }

    printContent('invoice');
</script>
</body>
</html>
