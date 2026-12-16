<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentReceiptResource;
use App\Models\Payment;
use Illuminate\Support\Facades\Gate;

class PaymentReceiptController extends Controller
{
    public function __invoke(Payment $payment): PaymentReceiptResource
    {
        Gate::authorize('view', $payment);
        abort_unless($payment->hasReceipt(), 404);

        return new PaymentReceiptResource($payment->load(['subscription', 'member.user', 'latestLog']));
    }
}
