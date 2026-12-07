<?php

namespace Atwx\Checkout\Service;

use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Payment\GatewayRegistry;
use InvalidArgumentException;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Security\Security;

/**
 * Turns the cart into a placed order and starts its payment. Used by the
 * checkout form; usable on its own for custom checkouts.
 */
class CheckoutService
{
    use Injectable;
    use Configurable;

    /**
     * Gateway codes offered in the checkout, in this order. Empty: only the
     * registry's default gateway. Codes must be registered in GatewayRegistry.
     */
    private static array $payment_methods = [];

    /** Show the required "I have read the privacy policy" checkbox. */
    private static bool $privacy_confirmation = true;

    /**
     * Let guests create a customer account while ordering (needs the customer
     * account, i.e. CheckoutLinks::accountLink() not null).
     */
    private static bool $account_creation = true;

    /**
     * @return array<string, string> code => label
     */
    public function paymentMethods(): array
    {
        $codes = static::config()->get('payment_methods') ?: [GatewayRegistry::config()->get('default')];
        $methods = [];
        foreach ($codes as $code) {
            $methods[$code] = GatewayRegistry::get($code)->getLabel();
        }
        return $methods;
    }

    /**
     * Place the cart as an order and start the payment.
     *
     * $data uses the checkout form's field names: Email, Phone, Note,
     * Billing<Field> and — with SeparateShipping — Shipping<Field> (see Address::FORM_FIELDS).
     * $checkoutLink is where the thanks/cancelled pages live (<link>/thanks/<token>).
     *
     * @return string URL to send the customer to (payment provider or thanks page)
     */
    public function placeOrder(Order $cart, array $data, string $paymentMethod, string $checkoutLink): string
    {
        $this->assertOffered($paymentMethod);

        $billing = Address::fromData($data, 'Billing');
        $billing->write();
        $cart->BillingAddressID = $billing->ID;
        if (!empty($data['SeparateShipping'])) {
            $shipping = Address::fromData($data, 'Shipping');
            $shipping->write();
            $cart->ShippingAddressID = $shipping->ID;
        }
        $cart->CustomerPhone = trim((string) ($data['Phone'] ?? ''));
        $cart->CustomerNote = trim((string) ($data['Note'] ?? ''));

        $member = Security::getCurrentUser();
        $order = OrderService::singleton()->placeCart($cart, [
            'Email' => trim((string) ($data['Email'] ?? '')),
            'Name' => $billing->getName(),
            'MemberID' => $member?->ID,
        ]);
        $order->SuccessUrl = Director::absoluteURL(Controller::join_links($checkoutLink, 'thanks', $order->AccessToken));
        $order->CancelUrl = Director::absoluteURL(Controller::join_links($checkoutLink, 'cancelled', $order->AccessToken));
        $order->write();

        CartService::singleton()->forget();
        return $this->pay($order, $paymentMethod);
    }

    /**
     * Start a payment for a placed order (also to retry after a cancelled one).
     *
     * @return string URL to send the customer to
     */
    public function pay(Order $order, string $paymentMethod): string
    {
        if ($order->isCart() || in_array($order->Status, ['cancelled', 'refunded'], true)) {
            throw new InvalidArgumentException('Order cannot be paid in status ' . $order->Status);
        }
        if ($order->isCompleted()) {
            return (string) $order->SuccessUrl;
        }
        $this->assertOffered($paymentMethod);
        $gateway = GatewayRegistry::get($paymentMethod);
        $result = PaymentService::singleton()->begin($order, $gateway);

        if ($result->isRedirect()) {
            return (string) $result->redirectUrl;
        }
        if ($result->isAccepted()) {
            $order->markAsCompleted();
            return (string) $order->SuccessUrl;
        }
        // Settled immediately: let reconcile move the order on.
        $payment = $order->Payments()->sort('Created', 'DESC')->first();
        if ($payment) {
            PaymentService::singleton()->reconcile($payment, $gateway);
        }
        $order = Order::get()->byID($order->ID);
        return (string) ($order->isCompleted() ? $order->SuccessUrl : $order->CancelUrl);
    }

    private function assertOffered(string $paymentMethod): void
    {
        if (!array_key_exists($paymentMethod, $this->paymentMethods())) {
            throw new InvalidArgumentException('Payment method not offered: ' . $paymentMethod);
        }
    }
}
