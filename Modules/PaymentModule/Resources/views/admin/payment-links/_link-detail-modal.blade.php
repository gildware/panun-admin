<div class="modal fade pl-colored-modal" id="paymentLinkDetailModal" tabindex="-1" aria-labelledby="paymentLinkDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered pl-detail-dialog">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="paymentLinkDetailModalLabel">{{ translate('Payment_link_details') }}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
            </div>
            <div class="modal-body pl-detail-body">
                <div class="pl-detail-hero">
                    <div>
                        <div class="pl-detail-amount" data-field="amount_label">—</div>
                        <div class="pl-subline" data-field="created_at">—</div>
                    </div>
                    <div class="pl-detail-pills">
                        <span class="pl-pill pl-pill--booking" data-field="purpose_label">—</span>
                        <span class="pl-status pl-status--pending" data-field="status_label">—</span>
                    </div>
                </div>
                <div class="pl-detail-table-wrap">
                    <table class="pl-detail-table">
                        <tbody>
                        <tr>
                            <th>{{ translate('Share_link') }}</th>
                            <td>
                                <div class="pl-detail-share">
                                    <input type="text" class="form-control" id="pl-detail-share" value="" readonly>
                                    <button type="button" class="pl-refund-info" id="pl-detail-share-hint" data-remark="{{ translate('Payment_link_share_hint') }}" title="{{ translate('Payment_link_share_hint') }}" aria-label="{{ translate('Payment_link_share_hint') }}">
                                        <span class="material-icons">info</span>
                                    </button>
                                    <button type="button" class="pl-action pl-copy" id="pl-detail-copy" data-url="" title="{{ translate('Copy_link') }}" aria-label="{{ translate('Copy_link') }}">
                                        <span class="material-icons">content_copy</span>
                                        <span>{{ translate('Copy') }}</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th>{{ translate('Payer') }}</th>
                            <td data-field="payer_name">—</td>
                        </tr>
                        <tr>
                            <th>{{ translate('Phone') }}</th>
                            <td data-field="payer_phone">—</td>
                        </tr>
                        <tr data-optional="context_label">
                            <th>{{ translate('Linked_record') }}</th>
                            <td data-field="context_label">—</td>
                        </tr>
                        <tr data-optional="applied_booking_label">
                            <th>{{ translate('Booking') }}</th>
                            <td data-field="applied_booking_label">—</td>
                        </tr>
                        <tr data-optional="note">
                            <th>{{ translate('Note') }}</th>
                            <td data-field="note">—</td>
                        </tr>
                        <tr>
                            <th>{{ translate('Created_by') }}</th>
                            <td data-field="created_by">—</td>
                        </tr>
                        <tr>
                            <th>{{ translate('Expires') }}</th>
                            <td data-field="expires_at">—</td>
                        </tr>
                        <tr data-optional="paid_at">
                            <th>{{ translate('Paid_at') }}</th>
                            <td data-field="paid_at">—</td>
                        </tr>
                        <tr data-optional="refunded_label">
                            <th>{{ translate('Refunded') }}</th>
                            <td data-field="refunded_label">—</td>
                        </tr>
                        <tr data-optional="refundable_label">
                            <th>{{ translate('Refundable') }}</th>
                            <td data-field="refundable_label">—</td>
                        </tr>
                        <tr data-optional="refund_status_label">
                            <th>{{ translate('Refund_status') }}</th>
                            <td data-field="refund_status_label">—</td>
                        </tr>
                        <tr data-optional="razorpay_payment_id">
                            <th>{{ translate('Razorpay_payment_id') }}</th>
                            <td class="pl-txid" data-field="razorpay_payment_id">—</td>
                        </tr>
                        <tr data-optional="razorpay_order_id">
                            <th>{{ translate('Razorpay_order_id') }}</th>
                            <td class="pl-txid" data-field="razorpay_order_id">—</td>
                        </tr>
                        <tr data-optional="razorpay_payment_link_id">
                            <th>{{ translate('Razorpay_payment_link_id') }}</th>
                            <td class="pl-txid" data-field="razorpay_payment_link_id">—</td>
                        </tr>
                        <tr data-optional="refund_id">
                            <th>{{ translate('Razorpay_refund_id') }}</th>
                            <td class="pl-txid" data-field="refund_id">—</td>
                        </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2 pl-detail-actions">
                <button type="button" class="pl-action pl-action--success pl-whatsapp d-none" id="pl-link-whatsapp" title="{{ translate('WhatsApp_link') }}" aria-label="{{ translate('WhatsApp_link') }}">
                    <span class="material-icons">chat</span>
                    <span>{{ translate('WhatsApp_link') }}</span>
                </button>
                <button type="button" class="pl-action pl-action--danger pl-delete-link d-none" id="pl-link-delete" title="{{ translate('Cancel_link') }}" aria-label="{{ translate('Cancel_link') }}">
                    <span class="material-icons">cancel</span>
                    <span>{{ translate('Cancel_link') }}</span>
                </button>
                @can('razorpay_refund')
                    <button type="button" class="pl-action pl-action--danger pl-pay-refund d-none" id="pl-link-refund" title="{{ translate('Refund') }}" aria-label="{{ translate('Refund') }}">
                        <span class="material-icons">undo</span>
                        <span>{{ translate('Refund') }}</span>
                    </button>
                @endcan
                <button type="button" class="pl-action" data-bs-dismiss="modal" title="{{ translate('Close') }}" aria-label="{{ translate('Close') }}">
                    <span class="material-icons">close</span>
                    <span>{{ translate('Close') }}</span>
                </button>
            </div>
        </div>
    </div>
</div>
