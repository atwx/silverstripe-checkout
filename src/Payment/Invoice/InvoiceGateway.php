<?php

namespace Atwx\Checkout\Payment\Invoice;

use Atwx\Checkout\Model\Payment;
use Atwx\Checkout\Payment\GatewayResult;
use Atwx\Checkout\Payment\PaymentGateway;
use Atwx\Checkout\Payment\PaymentStatus;
use SilverStripe\Control\HTTPRequest;

/**
 * Purchase on account: no provider, no redirect. The order is accepted (and
 * completes, so confirmation mails go out) right away; the payment stays
 * 'pending' until someone sets it to 'paid' — or never, if invoicing and
 * dunning happen elsewhere (e.g. in an ERP).
 *
 *   gateways:
 *     invoice:
 *       class: Atwx\Checkout\Payment\Invoice\InvoiceGateway
 *       label: 'Kauf auf Rechnung'   # optional
 */
class InvoiceGateway implements PaymentGateway
{
    private string $label;

    public function __construct(array $config = [])
    {
        $this->label = (string) ($config['label'] ?? '');
    }

    public function getCode(): string
    {
        return 'invoice';
    }

    public function getLabel(): string
    {
        return $this->label ?: _t(self::class . '.LABEL', 'Kauf auf Rechnung');
    }

    public function initiate(Payment $payment, string $returnUrl, string $webhookUrl): GatewayResult
    {
        $payment->GatewayPaymentID = 'invoice_' . $payment->ID;
        $payment->Status = PaymentStatus::Pending->value;
        $payment->write();
        return GatewayResult::accepted();
    }

    /** Whatever was recorded locally; there is no provider to ask. */
    public function fetchStatus(Payment $payment): PaymentStatus
    {
        return PaymentStatus::tryFrom((string) $payment->Status) ?? PaymentStatus::Pending;
    }

    public function handleWebhook(HTTPRequest $request): ?Payment
    {
        return null;
    }
}
