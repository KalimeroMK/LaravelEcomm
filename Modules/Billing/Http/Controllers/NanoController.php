<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Controllers;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Modules\Billing\Actions\Nano\CheckNanoPaymentAction;
use Modules\Billing\Models\NanoPayment;
use Modules\Core\Http\Controllers\CoreController;
use Throwable;

/**
 * Guests pay too, so these pages are reached by the payment's random uuid and show no customer data.
 */
class NanoController extends CoreController
{
    public function show(NanoPayment $payment): View
    {
        $qr = new Writer(new ImageRenderer(new RendererStyle(240), new SvgImageBackEnd));

        return view('billing::nano', [
            'payment' => $payment,
            'state' => $this->state($payment),
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($qr->writeString($payment->uri())),
        ]);
    }

    public function status(NanoPayment $payment, CheckNanoPaymentAction $check): JsonResponse
    {
        // Several open tabs still cost the node one lookup per 5 seconds.
        if ($this->state($payment) === 'waiting' && Cache::add("nano_check_{$payment->id}", true, 5)) {
            try {
                $check->execute($payment);
            } catch (Throwable $e) {
                report($e);
            }

            $payment->unsetRelation('order')->refresh();
        }

        return response()->json(['state' => $this->state($payment)]);
    }

    private function state(NanoPayment $payment): string
    {
        $order = $payment->order;

        return match (true) {
            $order->status === 'cancelled' => $payment->block_hash !== null ? 'late' : 'cancelled',
            $order->payment_status === 'paid' => 'paid',
            default => 'waiting',
        };
    }
}
