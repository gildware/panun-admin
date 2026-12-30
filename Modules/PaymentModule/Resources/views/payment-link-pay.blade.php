<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $businessName }} · {{ translate('Payment') }}</title>
    <style>
        :root { color-scheme: light; }
        body {
            margin: 0;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, sans-serif;
            background: #f6f3ef;
            color: #1f2937;
        }
        .wrap {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            width: 100%;
            max-width: 440px;
            background: #fff;
            border-radius: 20px;
            box-shadow: 0 18px 50px rgba(31, 41, 55, 0.08);
            padding: 28px;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 22px;
        }
        .brand img {
            width: 42px;
            height: 42px;
            object-fit: contain;
            border-radius: 10px;
            background: #fff7f1;
        }
        .brand h1 {
            font-size: 18px;
            margin: 0;
        }
        .muted { color: #6b7280; font-size: 14px; }
        .amount {
            font-size: 36px;
            font-weight: 700;
            margin: 8px 0 18px;
        }
        .row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 0;
            border-top: 1px solid #f1ece6;
            font-size: 14px;
        }
        .status {
            display: inline-flex;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
        }
        .status-pending { background: #fff4e5; color: #b45309; }
        .status-paid { background: #e8f8ee; color: #15803d; }
        .status-expired, .status-cancelled { background: #f3f4f6; color: #4b5563; }
        button.pay {
            width: 100%;
            margin-top: 22px;
            border: 0;
            border-radius: 12px;
            background: #ff7529;
            color: #fff;
            font-size: 16px;
            font-weight: 600;
            padding: 14px 16px;
            cursor: pointer;
        }
        button.pay[disabled] { opacity: 0.6; cursor: wait; }
        .error { color: #b91c1c; font-size: 14px; margin-top: 12px; }
        .ok { color: #15803d; font-size: 14px; margin-top: 12px; }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="card">
            <div class="brand">
                @if(!empty($businessLogo))
                    <img src="{{ $businessLogo }}" alt="{{ $businessName }}" onerror="this.style.display='none'">
                @endif
                <div>
                    <h1>{{ $businessName }}</h1>
                    <div class="muted">{{ translate('Secure_payment_link') }}</div>
                </div>
            </div>

            <div class="muted">{{ translate('Amount_due') }}</div>
            <div class="amount">{{ with_currency_symbol($link->amount) }}</div>

            <div class="row"><span class="muted">{{ translate('Payer') }}</span><strong>{{ $link->payer_name }}</strong></div>
            @if($link->payer_phone)
                <div class="row"><span class="muted">{{ translate('Phone') }}</span><strong>{{ $link->payer_phone }}</strong></div>
            @endif
            @if($link->note)
                <div class="row"><span class="muted">{{ translate('Note') }}</span><strong>{{ $link->note }}</strong></div>
            @endif
            <div class="row">
                <span class="muted">{{ translate('Status') }}</span>
                <span class="status status-{{ $link->status }}">{{ translate(ucfirst($link->status)) }}</span>
            </div>
            @if($link->expires_at && $link->status === 'pending')
                <div class="row"><span class="muted">{{ translate('Expires') }}</span><strong>{{ $link->expires_at->format('d M Y, h:i A') }}</strong></div>
            @endif

            @if($canPay)
                <button type="button" class="pay" id="pay-button">{{ translate('Pay_now') }}</button>
                <div class="error" id="pay-error" hidden></div>
            @elseif($link->status === 'paid')
                <p class="ok">{{ translate('Payment_received_thank_you') }}</p>
            @elseif($link->status === 'expired')
                <p class="error">{{ translate('This_payment_link_has_expired') }}</p>
            @else
                <p class="error">{{ translate('This_payment_link_is_no_longer_payable') }}</p>
            @endif
        </div>
    </div>

    @if($canPay)
        <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
        <script>
            const payButton = document.getElementById('pay-button');
            const payError = document.getElementById('pay-error');

            function showError(message) {
                payError.hidden = false;
                payError.textContent = message || '{{ translate('Unable_to_start_payment') }}';
                payButton.disabled = false;
            }

            payButton.addEventListener('click', startCheckout);
            startCheckout();

            async function startCheckout() {
                payButton.disabled = true;
                payError.hidden = true;

                try {
                    const response = await fetch(@json(route('payment-link.create-order', $link->share_token)), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ share_token: @json($link->share_token) })
                    });
                    const order = await response.json();
                    if (!response.ok || !order.status) {
                        showError(order.message);
                        return;
                    }

                    const checkout = new Razorpay({
                        key: order.key,
                        amount: order.amount,
                        currency: order.currency,
                        name: order.name,
                        description: order.description,
                        order_id: order.order_id,
                        prefill: order.prefill || {},
                        theme: { color: '#ff7529' },
                        handler: function (payment) {
                            const params = new URLSearchParams({
                                payment_id: payment.razorpay_payment_id,
                                order_id: payment.razorpay_order_id,
                                signature: payment.razorpay_signature
                            });
                            window.location.href = @json(route('payment-link.verify', $link->share_token)) + '?' + params.toString();
                        },
                        modal: {
                            ondismiss: function () {
                                payButton.disabled = false;
                            }
                        }
                    });
                    checkout.open();
                } catch (error) {
                    showError();
                }
            }
        </script>
    @endif
    @if($link->status === 'pending' && request()->routeIs('payment-link.done'))
        <p class="muted" style="margin-top:16px;">{{ translate('Confirming_payment') }}</p>
        <script>
            setTimeout(function () { window.location.reload(); }, 4000);
        </script>
    @endif
</body>
</html>
