<?php

namespace Atwx\Checkout\Service;

use Atwx\Checkout\Component\BillingAddressComponent;
use Atwx\Checkout\Component\CheckoutComponents;
use Atwx\Checkout\Component\CheckoutContext;
use Atwx\Checkout\Component\ShippingAddressComponent;
use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\ShippingZone;
use Atwx\Checkout\Payment\GatewayRegistry;
use InvalidArgumentException;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Extensible;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\ORM\DB;
use SilverStripe\Security\Security;

/**
 * Turns the cart into a placed order and starts its payment. Used by the
 * checkout form; usable on its own for custom checkouts.
 */
class CheckoutService
{
    use Injectable;
    use Configurable;
    use Extensible;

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
     * $data uses the field names of the checkout components (see
     * CheckoutComponents): Email, Phone, Note, Billing<Field>, SeparateShipping
     * and Shipping<Field>, CreateAccount and Password, …
     * $checkoutLink is where the thanks/cancelled pages live (<link>/thanks/<token>).
     *
     * Each active component stores its part on the cart (apply()) inside one
     * transaction with the placement, so a refused order (e.g. out of stock,
     * account not creatable) leaves nothing behind. A component may throw a
     * ValidationException. Hooks: onBeforePlaceOrder($cart, $data, $context)
     * and onAfterPlaceOrder($order, $data, $context).
     *
     * @return string URL to send the customer to (payment provider or thanks page)
     */
    public function placeOrder(
        Order $cart,
        array $data,
        string $paymentMethod,
        string $checkoutLink,
        ?CheckoutContext $context = null
    ): string {
        $this->assertOffered($paymentMethod);
        $context ??= CheckoutContext::create($cart, Security::getCurrentUser(), null, $checkoutLink);
        $components = CheckoutComponents::singleton()->active($context);

        if (ShippingZone::isEnabled()) {
            $this->applyDeliveryCountry($cart, $data);
        }
        $this->extend('onBeforePlaceOrder', $cart, $data, $context);
        DB::get_conn()->withTransaction(function () use ($cart, $data, $context, $components) {
            foreach ($components as $component) {
                $component->apply($cart, $data, $context);
            }
            OrderService::singleton()->placeCart($cart, [
                'MemberID' => $context->isGuest() ? null : $context->member->ID,
            ]);
        }, null, false, false);

        $order = $cart;
        $order->SuccessUrl = Director::absoluteURL(Controller::join_links($checkoutLink, 'thanks', $order->AccessToken));
        $order->CancelUrl = Director::absoluteURL(Controller::join_links($checkoutLink, 'cancelled', $order->AccessToken));
        $order->write();
        CartService::singleton()->forget();

        foreach ($components as $component) {
            $component->onPlaced($order, $data, $context);
        }
        $this->extend('onAfterPlaceOrder', $order, $data, $context);

        return $this->pay($order, $paymentMethod);
    }

    /**
     * With shipping regions (ShippingZone.enabled) the country of the delivery
     * address decides the shipping costs. Before the order is placed (outside its
     * transaction, so the cart keeps the country): the cart takes the country; a
     * country the shop does not ship to is refused, and so is a total that changed
     * with the country (without script the customer has not seen it yet).
     *
     * @throws ValidationException
     */
    public function applyDeliveryCountry(Order $cart, array $data): void
    {
        $field = !empty($data['SeparateShipping'])
            ? ShippingAddressComponent::PREFIX . 'Country'
            : BillingAddressComponent::PREFIX . 'Country';
        $country = strtoupper(trim((string) ($data[$field] ?? '')));
        if ($country === '' || !array_key_exists($country, Address::countryOptions())) {
            // Missing or not offered: the address component reports it.
            return;
        }
        $total = (float) $cart->TotalAmount;
        CartService::singleton()->setDeliveryCountry($cart, $country);

        $result = ValidationResult::create();
        if (!$cart->IsDeliverable()) {
            $result->addFieldError($field, _t(
                self::class . '.NotDeliverable',
                'Lieferungen in das gewählte Land ({country}) sind über den Shop leider nicht möglich. Bitte wenden Sie sich an uns.',
                ['country' => $cart->getDeliveryCountryName()]
            ));
        } elseif (abs($total - (float) $cart->TotalAmount) > 0.004) {
            $result->addError(_t(
                self::class . '.TotalChangedByCountry',
                'Mit dem Versand in das gewählte Land ({country}) beträgt die Gesamtsumme {total}. Bitte prüfen Sie die Bestellung und senden Sie sie erneut ab.',
                ['country' => $cart->getDeliveryCountryName(), 'total' => OrderService::formatAmount((float) $cart->TotalAmount)]
            ));
        }
        if (!$result->isValid()) {
            throw ValidationException::create($result);
        }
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
