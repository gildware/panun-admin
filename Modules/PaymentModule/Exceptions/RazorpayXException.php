<?php

namespace Modules\PaymentModule\Exceptions;

use RuntimeException;

class RazorpayXException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $userMessage,
        public readonly ?string $razorpayDescription = null,
        public readonly int $httpStatus = 400,
    ) {
        parent::__construct($message);
    }
}
