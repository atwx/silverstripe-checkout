# atwx/silverstripe-checkout

Product-agnostic cart, order and payment module for Silverstripe 6.

The module owns the path **from purchasable → order → payment → paid order**. It does *not*
define what a "product" is, how a gateway works internally, or how goods are delivered after
payment — that stays in your application, wired up through extensions and hooks.

> Status: early MVP. See [Implemented vs. planned](#implemented-vs-planned).

## Requirements

- PHP 8.3+
- Silverstripe 6 (framework + admin); `silverstripe/cms` is optional (adds the `CartPage` page type)
- `mollie/mollie-api-php` (pulled in automatically; only needed if you use the Mollie gateway)

## Installation

```bash
composer require atwx/silverstripe-checkout
vendor/bin/sake dev/build flush=1
```

## Core concepts

| Piece | Class | Role |
|-------|-------|------|
| Purchasable | `Atwx\Checkout\Extension\PurchasableExtension` | Attach to any app DataObject to give it `Price` + `IsActive`. The module has no `Product` class. |
| Order / OrderItem | `Atwx\Checkout\Model\Order`, `OrderItem` | What was bought, by whom, at what price. Items snapshot title + price. |
| Payment | `Atwx\Checkout\Model\Payment` | One transaction. An order can have several (retries are first-class). |
| Gateway | `Atwx\Checkout\Payment\PaymentGateway` | Interface. Concrete gateways are swappable and registered in YAML. |
| Services | `OrderService`, `PaymentService` | Create orders, start + reconcile payments. |

## Making something purchasable

```yaml
# app/_config/checkout.yml
App\VideoProduct:
  extensions:
    - Atwx\Checkout\Extension\PurchasableExtension
```

`PurchasableExtension` adds `Price` (Currency) and `IsActive` (Boolean), plus
`PriceFormatted()` and `CanPurchase($member)`. Veto a purchase from the app via the
`canPurchase` extension hook.

### Price and former price

`PurchasableExtension` adds `Price`, `RegularPrice` (former price) and `IsActive`. Use `$PriceTag`
in templates: it shows the former price struck through when it is higher than the price
(`HasReducedPrice`, `RegularPriceFormatted`; markup in `Atwx/Checkout/Includes/PriceTag.ss`).

## Creating an order and starting payment

```php
use Atwx\Checkout\Payment\GatewayRegistry;
use Atwx\Checkout\Service\OrderService;
use Atwx\Checkout\Service\PaymentService;
use SilverStripe\Control\Director;

$order = OrderService::create()->createDirect(
    [$purchasableA, $purchasableB],          // any DataObjects with PurchasableExtension
    ['Email' => $email, 'Name' => $name]
);
$order->SuccessUrl = Director::absoluteURL('/danke');   // optional, see "Return handling"
$order->CancelUrl  = Director::absoluteURL('/checkout'); // optional
$order->write();

$gateway = GatewayRegistry::getDefault();    // or GatewayRegistry::get('mollie')
// The return URL defaults to checkout/return/{AccessToken}; pass your own as third argument if needed.
$result  = PaymentService::singleton()->begin($order, $gateway);

if ($result->isRedirect()) {
    return $controller->redirect($result->redirectUrl);  // hosted gateway checkout
}
```

## Cart

A cart is an `Order` in status `cart`. `Atwx\Checkout\Service\CartService` keeps its ID in the
session; for a logged-in member the cart is also linked to the member (so it follows them across
devices), and a guest cart is adopted — or merged into the member's existing cart — on login.
While in the cart, item titles and prices follow the purchasables (`recalculate()`; items that are
gone or no longer purchasable drop out). `OrderService::placeCart($cart, $customerData)` freezes
the snapshots, assigns the order number (carts never consume one) and moves the order to `pending`.

```php
$cartService = CartService::singleton();
$cartService->add($product, 2);          // creates the cart if needed
$cart = $cartService->current();         // null if the visitor has none (never starts a session)
$order = OrderService::singleton()->placeCart($cart, ['Email' => $email, 'Name' => $name]);
$cartService->forget();
```

Purchasables must be viewable by the visitor (`canView()`), or the cart endpoints treat them as
not found.

### Templates and front end

| In your template | Renders |
|---|---|
| `$AddToCartForm` / `$AddToCartForm(1)` | on a purchasable: add-to-cart button, optionally with quantity field |
| `$CartLink` | cart icon with item count for the navigation (link to the cart page) |
| `$CartDrawer` | the cart drawer, opened by `$CartLink` (put it once in `Page.ss`) |
| `$CartDrawer('floating')` | the same plus a floating cart button at the right edge, shown once the cart has items |

`$CartDrawer` requires `client/dist/cart.js` and `cart.css` (plain files, no build step). The
script posts the forms in the background and swaps in the server-rendered cart
(`Atwx/Checkout/Includes/CartContents.ss`), so themes only override templates. Without
JavaScript every form posts normally and redirects back. The drawer markup is the same for every
visitor and its content is fetched from `checkout/cart/json` only if the `checkout_cart` cookie
(item count, readable by scripts) is set — pages stay cacheable.

Theme the default styles with custom properties (`--checkout-accent`, `--checkout-radius`,
`--checkout-drawer-width`, … see the top of `cart.css`) or override the templates in
`templates/Atwx/Checkout/Includes/`.

### Cart page

The full cart (no-JS and mobile fallback) is shown by any controller that uses
`Atwx\Checkout\Control\CartPageControllerTrait` and includes
`Atwx/Checkout/Includes/CartPageContent`:

- **Without the CMS** the module serves it at `/checkout/cart` (`CartController`, template
  `Atwx/Checkout/Control/CartController.ss` — override it to use your layout). Add the template
  helpers to your own base controller:

  ```yaml
  App\Control\BaseController:
    extensions:
      - Atwx\Checkout\Extension\CheckoutControllerExtension
  ```

  Or use the trait in a controller of your own and route it where you like.

- **With `silverstripe/cms`** there is the `Atwx\Checkout\Page\CartPage` page type (one is
  created on `dev/build`, `create_default_page: false` to switch off), the helpers are on every
  page, and `/checkout/cart` redirects to the page. The class is only declared when the CMS and
  the project's `Page` exist, so do not reference it directly — use
  `CheckoutLinks::singleton()->cartPage()`.

`Atwx\Checkout\Service\CheckoutLinks` decides where the cart lives (`cartLink()`) and what the
next step is (`checkoutLink()`, null hides the button). Change them with extensions:

```php
public function updateCheckoutLink(?string &$link): void { $link = '/kasse'; }
```

### Cart endpoints

| Route | Purpose |
|-------|---------|
| `GET checkout/cart/json` | cart state + rendered drawer content |
| `POST checkout/cart/add` | `PurchasableClass`, `PurchasableID`, `Quantity` |
| `POST checkout/cart/update` | `ItemID`, `Quantity` (0 removes) |
| `POST checkout/cart/remove` | `ItemID` |
| `POST checkout/cart/discount` | `Code`, plus any field an extension reads (see Discounts) |
| `POST checkout/cart/removediscount` | |
| `POST checkout/cart/country` | `Country`; only with shipping regions (404 otherwise) |

POSTs need the `SecurityID` token and answer JSON to script requests (`Accept: application/json`),
otherwise they redirect back (`BackURL` or referer, on-site only).

### Configuration and hooks

```yaml
Atwx\Checkout\Service\CartService:
  max_quantity: 99
Atwx\Checkout\Control\CartController:
  redirect_after_add: false             # no-JS add: go to the cart instead of back
Atwx\Checkout\Task\PruneCartsTask:   # sake tasks:checkout-prune-carts, run daily
  guest_cart_lifetime_days: 30
  member_cart_lifetime_days: 180
```

Template globals: `$CheckoutCartPageLink`, `$CheckoutLink`, `$CheckoutCartEndpoint`,
`$CheckoutMaxQuantity`, `$CheckoutShippingNotice` (shipping pause, see Shop settings),
`$CheckoutShippingCostsLink` (the `ShippingCostsPage`, if there is one). Hooks: `updateCanAddToCart(&$can, $quantity, $cart)` on the purchasable (e.g. stock),
`onCartCreated`, `onCartChanged`, `updateCartTotal(&$total)` and `onOrderPlaced` on the order.

## Checkout

A one-page checkout: contact, billing address, optional separate shipping address, payment
method, an optional new customer account, note, terms and privacy checkboxes and the
"Zahlungspflichtig bestellen" button, with the order summary
next to it. It is built like the cart page — a trait plus an optional page type:

- `Atwx\Checkout\Control\CheckoutPageControllerTrait` adds `CheckoutForm`, `doPlaceOrder` and
  the actions `thanks`, `cancelled` and `retry` (`<link>/thanks/<token>` etc.) to any controller.
- **Without the CMS** the module serves it at `/checkout` (`CheckoutController`, one template
  `Atwx/Checkout/Control/CheckoutController.ss` with `$Mode` = `index`/`thanks`/`cancelled`).
- **With `silverstripe/cms`** there is the `Atwx\Checkout\Page\CheckoutPage` page type (created
  on `dev/build` as `/kasse`, `create_default_page: false` to switch off) with an intro, a thanks
  text (`ThanksContent`) and the pages for the terms, the withdrawal policy and the privacy policy. `/checkout` then
  redirects to it. Layouts: `Page/Layout/CheckoutPage(_thanks|_cancelled).ss`.

The bodies are includes you can reuse or override: `CheckoutPageContent`, `OrderSummary`,
`CheckoutThanksContent`, `CheckoutCancelledContent`.

### Checkout components

The form is not hard-wired: it is assembled from **checkout components**, each responsible for
one part — its fields, which of them are required, further checks, and what it stores on the
order. The form, its validator and `CheckoutService::placeOrder()` all run through the same
components, so a project changes the checkout in one place:

| Name | Class | Fields |
|---|---|---|
| `contact` (10) | `ContactComponent` | `Email`, `Phone` |
| `billing` (20) | `BillingAddressComponent` | `Billing<Field>` (see `Address::FORM_FIELDS`) |
| `shipping` (30) | `ShippingAddressComponent` | `SeparateShipping`, `Shipping<Field>` |
| `account` (40) | `AccountComponent` | `CreateAccount`, `Password` (guests only) |
| `payment` (50) | `PaymentMethodComponent` | `PaymentMethod` |
| `note` (60) | `NoteComponent` | `Note` |
| `terms` (70) | `TermsComponent` | `AcceptTerms` |
| `privacy` (80) | `PrivacyComponent` | `AcceptPrivacy` (if `privacy_confirmation`) |

```yaml
Atwx\Checkout\Component\CheckoutComponents:
  components:
    shipping: null                                                # switch one off
    billing: App\Checkout\BillingWithVatIdComponent               # replace one (keeps its sort)
    reference: { class: App\Checkout\ReferenceComponent, sort: 25 }  # add one
    note: { sort: 15 }                                            # move one
```

A component extends `Atwx\Checkout\Component\CheckoutComponent`:

```php
class ReferenceComponent extends CheckoutComponent
{
    public function getHeading(CheckoutContext $context): ?string { return 'Bestellreferenz'; }

    protected function getFields(CheckoutContext $context): array
    {
        return [TextField::create('OrderReference', 'Ihre Bestellnummer')];
    }

    // May depend on the submission, e.g. only when a checkbox is ticked.
    protected function getRequiredFields(CheckoutContext $context, array $data): array
    {
        return ['OrderReference'];
    }

    protected function validateData(array $data, CheckoutContext $context, ValidationResult $result): void
    {
        if (!preg_match('/^PO-\d+$/', self::value($data, 'OrderReference'))) {
            $result->addFieldError('OrderReference', 'Bitte im Format PO-1234 angeben.');
        }
    }

    // Inside the transaction that places the order; throw a ValidationException to refuse it.
    protected function applyData(Order $cart, array $data, CheckoutContext $context): void
    {
        $cart->PurchaseOrderReference = self::value($data, 'OrderReference');
    }
}
```

Further: `isActive($context)` (e.g. only for guests), `afterPlaced($order, $data, $context)` (after
placement, before payment), `filterSessionData($data)` (what may be kept in the session to refill
the form after an error, e.g. no passwords). Each group of fields is wrapped in a
`<div class="checkout-component checkout-component--<name>">` for styling.

Design notes, compared to silvershop's checkout components:

- The list is **configuration** (add, replace, move, remove in YAML), not a config class built in
  PHP that has to be subclassed.
- **No field-name prefixing**: components use plain names of their own, so templates, CSS and JS
  see `BillingCity`, not a generated class-based prefix.
- **One validation pass**: the form validator asks the components for their required fields
  (with the submitted data, so conditional fields work) and their checks; all errors show at once.
- **Placement is one transaction**: all components write their part and the cart becomes an order
  together; a refusal anywhere (stock, an account that cannot be created, a component's veto)
  rolls everything back, no half-created customer account.
- **No globals in components**: cart, customer, request and checkout link come in a
  `CheckoutContext`, so components run without a request (custom checkouts, APIs, tests).
- Hooks everywhere: on each component `updateFields`, `updateRequiredFields`, `updateValidation`,
  `onApply`, `onAfterPlaced` (adjust a module component with an Extension instead of a subclass);
  on `CheckoutService` `onBeforePlaceOrder` / `onAfterPlaceOrder`; on the controller
  `updateCheckoutComponents(&$components, $context)` for one checkout only.

Placing an order (`CheckoutService::placeOrder()`) copies the addresses onto the order
(`BillingAddress`, `ShippingAddress` — empty when it equals the billing address), assigns the
order number, removes the cart from the session and starts the payment. The order is refused when
the cart total changed after the form was shown. A gateway answering `accepted` (invoice)
completes the order at once; a redirecting gateway (Mollie) completes it on return or webhook.
If the payment fails, the cancelled page offers a new attempt with any offered payment method.

```yaml
Atwx\Checkout\Service\CheckoutService:
  payment_methods: [invoice, mollie]   # offered in this order; empty = GatewayRegistry default
  privacy_confirmation: true           # required "Datenschutzerklärung zur Kenntnis genommen" box
  account_creation: true               # guests may create a customer account with the order
Atwx\Checkout\Model\Address:
  allowed_countries: [DE]              # one country hides the field
  default_country: DE
Atwx\Checkout\Service\CheckoutLinks:
  terms_url: '/agb'                    # without a CheckoutPage
  withdrawal_url: '/widerruf'
  privacy_url: '/datenschutz'
```

With "Kundenkonto anlegen" ticked, a guest chooses a password; the account is created in the
placement transaction (name from the billing address, e-mail must not be in use yet), the order is
placed for the account, whose addresses are taken from the order, and the customer is logged in.

Hooks on the controller: `updateCheckoutComponents(&$components, $context)`,
`updateCheckoutForm($form, $context)`, `updateCheckoutRequiredFields(&$fields)`.

### Order mails

When an order completes, `OrderMailer` sends a confirmation to the customer
(`Atwx/Checkout/Email/OrderConfirmation.ss`) and a notification to the shop
(`Atwx/Checkout/Email/OrderNotification.ss`, reply-to the customer). Mail errors are logged and
never break the checkout.

```yaml
Atwx\Checkout\Service\OrderMailer:
  from: 'shop@example.org'             # default: Email.admin_email
  shop_email: 'bestellungen@example.org' # string or list; empty: no notification
  send_customer_confirmation: true
```

With the settings tab (see Shop settings) the addresses entered there win over this config.
The notification to the shop links to the order in the CMS, the withdrawal notification to the
withdrawal (`AbsoluteCMSEditLink()`).

### Shop settings

An opt-in tab "Einstellungen" in Bestellungen lets staff edit what would otherwise be config, in
one `CheckoutSettings` record (`CheckoutSettings::current()`):

```yaml
Atwx\Checkout\Admin\CheckoutAdmin:
  show_settings: true
```

- **Shop email** (several, separated by commas) and sender for the order mails;
- **packaging weight** in grams, added once to every shipment with weight;
- **shipping pause** (from, resumes on, message with `{date}`): shown as
  `$CheckoutShippingNotice` (include `Atwx/Checkout/Includes/ShippingNotice`) and on the order
  confirmation, from the start date until the day before shipping resumes.

Projects add fields with an extension on `CheckoutSettings` (`updateSettingsFields(FieldList
$fields)`, plus `$db`); `updateCurrentSettings(&$settings)` can pick another record, e.g. per subsite.

## Shipping and discounts

The cart total is the items plus **adjustment lines** (`OrderAdjustment`: shipping, discounts),
computed on every cart change by the configured calculators and frozen when the order is placed.
They show in the cart, the checkout, the thanks page, the mails and the CMS.

```yaml
Atwx\Checkout\Service\CartService:
  adjustment_calculators:             # run in this order; null switches one off
    discount: Atwx\Checkout\Adjustment\DiscountCalculator
    shipping: Atwx\Checkout\Adjustment\WeightShippingCalculator
```

Add your own by implementing `Atwx\Checkout\Adjustment\AdjustmentCalculator` (it gets the cart
and the lines computed so far, and returns unsaved `OrderAdjustment`s).

**Shipping by weight.** The rates are a table edited in the CMS (Bestellungen › Versandkosten):
"up to N grams: price". The cart pays the cheapest step that covers its weight, heavier carts
the highest step; carts without weight (downloads) and shops without rates get no shipping line.
The weight comes from the purchasable:

```yaml
App\Shop\Product:
  checkout_weight_field: WeightGrams   # default: Weight
Atwx\Checkout\Adjustment\WeightShippingCalculator:
  free_shipping_from: 0                # goods value after discounts; 0 = never free
```

or `updatePurchasableWeight(int &$weight)` on the purchasable. The packaging weight from the
shop settings is added once.

**Shipping regions by delivery country** (opt-in). The weight steps then belong to regions
(Bestellungen › Versandkosten lists the regions, each with its countries and steps); one region
can be marked "all other countries". Without such a region the other countries are not
delivered to.

```yaml
Atwx\Checkout\Model\ShippingZone:
  enabled: true
Atwx\Checkout\Model\Address:
  default_country: DE
  allowed_countries: [DE, AT, CH, FR]   # or every country: ShippingZone::allCountryCodes() in _config.php
```

- The cart starts in `Address.default_country`; it shows the goods and notes "zzgl. Versandkosten,
  im Checkout nach Lieferland berechnet" (`Order::ShowsShippingEstimate()`), with a notice when
  the country is not delivered to.
- At the checkout the country of the delivery address (the shipping address if separate) sets the
  cart's country right away (`client/dist/delivery-country.js`, `POST checkout/cart/country`), so
  the totals next to the form follow it.
- Placing the order sets the country again and refuses it when the country is not delivered to,
  or when the total changed with it (`CheckoutService::applyDeliveryCountry()`), so nobody is
  charged a total they have not seen.
- `Order.DeliveryCountry` shows in the CMS; the shipping line reads "Versandkosten (Österreich)".

**Shipping costs page.** With silverstripe/cms the page type `ShippingCostsPage` lists the
steps (per region) from the CMS, so the page is always current; it is not created on dev/build.
The cart links to it (`$CheckoutShippingCostsLink`, `updateShippingCostsLink(&$link)` on
`CheckoutLinks`).

**Discounts** (Bestellungen › Rabatte) are percentages of the goods, optionally limited by
"valid from/until":

- with a **code**, entered by the customer in the cart or at the checkout (case-insensitive);
  with groups selected, only members of those groups may use it;
- without a code, a **customer group discount** applied automatically to signed-in members of the
  selected groups (e.g. "Buchhandel 25 %").

Of several applicable discounts only the highest applies; if an entered code is not better, the
customer is told so. The code field only shows while active codes exist (`$CheckoutDiscountCodes`).
Endpoints: `POST checkout/cart/discount` (`Code`), `POST checkout/cart/removediscount`.

Other kinds of codes go through an extension of `CartService`, which gets the posted form, e.g.
a checkbox the project added to `Includes/DiscountCodeForm`:

```php
class CourseCodeExtension extends SilverStripe\Core\Extension
{
    protected function updateApplyDiscountCode(bool &$handled, ?string &$notice, Order $cart, string $code, array $data): void
    {
        if (empty($data['CourseDiscount'])) {
            return;                       // checked as a discount code
        }
        $cart->DiscountCode = 'Kurs: ' . trim($code);
        $cart->write();
        $this->getOwner()->recalculate($cart);
        $handled = true;                  // throw InvalidArgumentException to refuse it
    }
}
```

with a calculator in `adjustment_calculators` that turns the stored code into a discount line.

## Stock

Optional, per purchasable class:

```yaml
App\Shop\Product:
  extensions:
    - Atwx\Checkout\Extension\PurchasableExtension
    - Atwx\Checkout\Extension\StockExtension
```

With "Bestand führen" (`TrackStock`) ticked, `Stock` counts the copies on hand:

- the cart allows at most that many ("Davon sind nur noch 3 Stück vorrätig."), and follows the
  stock down if it drops meanwhile;
- at 0 the title is sold out: `$AddToCartForm` shows "Vergriffen", it cannot be bought
  (`isSoldOut()`, `getStockLeft()` for your own templates);
- placing an order deducts the stock inside the placement transaction with a conditional update,
  so concurrent orders cannot oversell — the customer gets a message instead;
- cancelling the order, or staff setting a processing status from `restock_processing_statuses`
  (default `cancelled`), puts the stock back; leaving that status deducts it again.

Staff correct the number in the CMS. Versioned purchasables get the change on both stages.

```yaml
Atwx\Checkout\Service\StockService:
  restock_processing_statuses: [cancelled]
```

Other limits per purchasable: `updateMaxQuantity(int &$max)`. The placement can be vetoed by any
order extension through `onBeforeOrderPlaced()` (throw `InvalidArgumentException` with a message
for the customer).

## Customer accounts

Shop customers are ordinary `Member`s in the group `shop-customers` ("Shop-Kunden"), kept apart
from CMS editors: they get no CMS access, and `CheckoutAdmin` lists them under "Kunden".
`CustomerExtension` (applied to `Member`) adds a billing and a shipping address and
`ShopOrders()`.

The account lives at `/checkout/account` (`AccountController`) or on an `AccountPage`
(default page `/kundenkonto`, the controller redirects there); both use
`AccountPageControllerTrait`:

| Action | Purpose |
|--------|---------|
| `index` | login form for guests (`?BackURL=` must be a local URL), overview for customers |
| `register` | registration (name, e-mail, password with confirmation; the configured password validator applies) |
| `orders`, `order/$ID` | the customer's placed orders and one order's details |
| `addresses` | billing and shipping address, used to prefill the checkout |
| `profile` | name and e-mail; changing the e-mail requires the current password |
| `logout` | POST with `SecurityID` |

Password reset uses Silverstripe's own `Security/lostpassword`. Guest checkout stays possible;
the checkout shows a login hint and prefills the addresses of a logged-in customer. After a
customer's first order the order's addresses are copied to the account if it has none yet
(`CustomerOrderExtension`). The cart of a guest is merged into the member's cart on login.

Templates: `Includes/AccountContent` (switches on `$Mode`), `AccountNav`, `AccountOrderList`,
`AccountLink` (the "Anmelden" / "Mein Konto" link, also available as `$AccountLink` on
controllers and `$CheckoutAccountLink` as a template global). Registration, login and logout
are also available programmatically via `CustomerService` (`register()`, `logIn()`, `logOut()`).

## Withdrawal function ("Widerrufsbutton")

Since 19 June 2026 online shops must offer consumers an electronic withdrawal function
(§ 356a BGB, Art. 11a of the Consumer Rights Directive). The module provides it:

- **Entry:** `$WithdrawalButton` ("Vertrag widerrufen") on every controller, for the footer:
  it must be easy to find during the whole withdrawal period. The account's order view and
  the order confirmation mail link to it with the order prefilled (`Order::WithdrawalFormLink()`).
- **Declaration:** the `WithdrawalFormPage` page type (created on dev/build unless
  `create_default_page` is false), otherwise `/checkout/withdraw`. Asks only for name, email
  for the acknowledgment and order number, optionally the items for a partial withdrawal,
  never a reason; sent with "Widerruf bestätigen".
- **Acknowledgment:** shown on the page and mailed at once (`Email/WithdrawalReceipt`) with
  the content and the date and time of receipt; the shop gets `Email/WithdrawalNotification`.
- **CMS:** Bestellungen › Widerrufe, and on the order. The declaration stays as sent; staff
  mark it as processed. It is matched to an order when the number and email (or the signed-in
  member) fit, but never refused: whether it is valid is for the staff to decide.

**Cancelling single items** (opt-in, needs `symbiote/silverstripe-gridfieldextensions`): below
the withdrawal the staff enter how many copies of each item are cancelled
(`OrderItem.CancelledQuantity`, also a column of the order's items). Total and invoice stay as
they are. The cancelled copies go back into stock once the withdrawal is ticked "Bearbeitet";
`StockService` books only the difference and leaves them out when the whole order is cancelled
or booked out again. Until the withdrawal is saved with its items the quantities are prefilled
with the ordered ones; when every item is cancelled although the customer named single items,
the form warns and asks before saving.

```yaml
Atwx\Checkout\Model\Withdrawal:
  item_cancellation: true
```

`WithdrawalService::declare($data, $member)` does the same programmatically and fires
`onAfterWithdrawal($withdrawal)`. Not to be confused with the withdrawal *policy* page
(`CheckoutPage.WithdrawalPage`, linked in the checkout).

## Processing status

Next to the lifecycle `Status` (driven by payments, read-only in the CMS) an order has a
`ProcessingStatus` for the shop staff. It is set to `default_processing_status` when the order
completes and fires `onProcessingStatusChange($old, $new)` when staff change it. The list is
configurable — give the full list, it replaces the default (`new`, `processing`, `shipped`,
`cancelled`):

```yaml
Atwx\Checkout\Model\Order:
  default_processing_status: 'new'
  processing_statuses:
    new: 'Neu'
    processing: 'In Bearbeitung'
    shipped: 'Versandt'
```

## Routes

| Route | Controller | Purpose |
|-------|------------|---------|
| `GET checkout/return/$Token` | `CheckoutController` | Customer returns from gateway; reconciles, then redirects (see below). |
| `GET checkout` | `CheckoutController` | Checkout form (redirects to the `CheckoutPage` if there is one). |
| `GET checkout/thanks/$Token` | `CheckoutController` | Thanks page, also shows "being confirmed". |
| `GET checkout/cancelled/$Token` | `CheckoutController` | Payment not completed, with retry. |
| `POST checkout/retry/$Token` | `CheckoutController` | Start a new payment (`PaymentMethod`, `SecurityID`). |
| `checkout/account/$Action/$ID` | `AccountController` | Customer account (see above). |
| `checkout/withdraw/$Action` | `WithdrawalController` | Withdrawal function (see above). |
| `POST checkout/webhook/$Gateway` | `WebhookController` | Server-to-server status callback; the authoritative signal. |

Customer-facing routes use the order's random `AccessToken` (40 hex chars, generated on first
write), never the sequential ID, so orders cannot be enumerated.

### Return handling (configurable)

After the customer returns, the module reconciles the latest payment and then redirects:

- completed, or payment still `pending` (being processed) → `Order.SuccessUrl` if set,
  otherwise the module's `thanks` template (which shows a "being confirmed" state)
- payment `open` (created but not paid, e.g. customer left the provider page), `failed` or
  `cancelled` → `Order.CancelUrl` if set, otherwise the module's `cancelled` template

An open payment can be resumed via `Payment.CheckoutUrl` (stored by the Mollie gateway).

The checkout sets `SuccessUrl` / `CancelUrl` to its own thanks/cancelled pages (on the
`CheckoutPage` if there is one). For direct orders set them yourself to send customers to your
own pages.

## Hooks

The high-level order hooks are the main integration point. Add a `DataExtension` to `Order`:

```php
class MyOrderExtension extends SilverStripe\Core\Extension
{
    public function onOrderCompleted(): void   { /* deliver goods, send mail, … */ }
    public function onOrderCancelled(): void    {}
    public function onOrderRefunded(): void     {}
}
```

`onOrderCompleted` fires **exactly once**, on the transition into `completed` — safe against
webhook retries and against the webhook and the customer's return reconciling concurrently
(the transition is claimed with a conditional `UPDATE`). Lower-level payment hooks also exist: `onPaymentStatusChange`,
`onPaymentSucceeded`, `onPaymentFailed`, `onPaymentRefunded`.

## Gateways & configuration

Gateways are registered by code in YAML. Each entry needs a `class`; the remaining keys are
passed to the gateway constructor as config. The backtick `` `ENV` `` syntax reads environment
variables.

```yaml
Atwx\Checkout\Payment\GatewayRegistry:
  default: 'mollie'
  gateways:
    mollie:
      class: Atwx\Checkout\Payment\Mollie\MollieGateway
      api_key: '`MOLLIE_API_KEY`'
    invoice:
      class: Atwx\Checkout\Payment\Invoice\InvoiceGateway
      label: 'Kauf auf Rechnung'
    mock:
      class: Atwx\Checkout\Payment\Mock\MockGateway
      result: 'paid'        # 'paid' | 'failed' — for local dev / tests
```

Set `MOLLIE_API_KEY` (test_… or live_…) in `.env`. The **Mollie gateway is the default but is
not hard-wired**: it is just one `PaymentGateway` implementation. Swap the `default`, register
additional gateways, or build your own implementation of the interface. The `InvoiceGateway`
completes the order immediately and leaves the payment `pending` until the invoice is paid. The
`MockGateway` ships for development and testing and skips any external call. The registry key
must equal the gateway's code (`mollie`, `invoice`, `mock`).

Order number format:

```yaml
Atwx\Checkout\Service\OrderService:
  order_number_format: 'ORD-{year}-{seq:05}'
  currency: 'EUR'
```

## Payment statuses

`pending` (processing), `open` (awaiting the customer), `authorized`, `paid`, `failed`,
`cancelled`, `refunded`. Mollie's `open` maps to `open`, `canceled`/`expired` to `cancelled`.

The webhook answers `200` when handled (also for unknown payment IDs), `404` for an unknown
gateway code and `500` when reconciling failed (e.g. provider API unreachable), so the provider
retries.

## Formatting

`OrderService::formatAmount($amount, $currency = null)` formats in the configured currency for
the current locale (e.g. `25,00 €` for `de_DE`); `PriceFormatted()` and `Order::TotalFormatted()`
use it, also in the CMS lists.

Price fields in CMS forms (`CurrencyField`) show Silverstripe's own currency symbol, `$` by
default; set it in the project:

```yaml
SilverStripe\ORM\FieldType\DBCurrency:
  currency_symbol: '€'
```

## CMS

`Atwx\Checkout\Admin\CheckoutAdmin` adds a "Bestellungen" section with orders, payments,
shipping rates, discounts, withdrawals and the shop customers (with their further groups, e.g. a
discount group; accounts created there join the customer group). With `show_settings` it adds
the settings tab, with shipping regions the shipping costs per region.

Shops paid on account only, with nothing to look at in the payments, hide them: the order then
goes by its processing status alone, without status, completion date and payments.

```yaml
Atwx\Checkout\Model\Order:
  hide_payments: true
```

The CMS is in English and German (`lang/`), following the CMS user's language; the front end
texts are German, translatable the same way. Price fields in CMS forms use Silverstripe's
currency symbol, `$` by default (see Formatting). The CMS fields of the models are built before
their extensions run (`beforeUpdateCMSFields`), so projects can still change them.

## Running the tests

The suite (`tests/`) is a regression net for the current behaviour — order creation and
snapshotting, the idempotent reconcile/order-completion flow, gateway registry + backtick env
resolution, the purchasable extension, and the checkout return/webhook routing. Run it from the
project root with PHPUnit ^11.3 installed:

```bash
vendor/bin/phpunit -c vendor/atwx/silverstripe-checkout/phpunit.xml.dist
```

Notes:
- Tests need a database user allowed to create `ss_tmpdb_*` databases. On DDEV the default `db`
  user lacks this; grant it once:
  `ddev mysql -uroot -proot -e "GRANT ALL PRIVILEGES ON \`ss\_tmpdb%\`.* TO 'db'@'%'; FLUSH PRIVILEGES;"`
- If you have just run `dev/build` (with `flush`), rebuild the manifest with the test classes:
  run the suite with `SS_PHPUNIT_FLUSH=1`. Otherwise test-only classes are missing (e.g. a test
  purchasable cannot be stored on an order line, so carts have no weight and no shipping).
- The suite runs with the project's config. Tests of an opt-in feature switch it on themselves,
  and tests that rely on the module default switch it off, so a project's opt-ins do not break
  them.

## Implemented vs. planned

**Implemented:** Order / OrderItem / Payment models, `PurchasableExtension`, gateway
interface + registry, Mollie + Mock gateways, `OrderService` (direct orders, placing carts) +
`PaymentService` (begin + idempotent reconcile), checkout return + webhook controllers, per-order
return URLs, order/payment hooks, cart (order in status `cart`, session + member carts, merge on
login), cart endpoints, `CartPage`, cart drawer / cart link / add-to-cart templates with script and
styles, checkout (`CheckoutController` / `CheckoutPage`, addresses, terms, retry), invoice
gateway, order mails, shipping by weight, shipping regions by delivery country and a shipping
costs page, shop settings with a shipping pause, discount codes and customer group discounts
(plus a hook for other codes), stock, cancelling single items on a withdrawal, former prices, customer accounts (`AccountController` / `AccountPage`), configurable
processing status, cart pruning task, `CheckoutAdmin`,
PHPUnit suite.

**Not yet implemented:** refund flows from the CMS. A demo project lives in
[atwx/silverstripe-checkout-demo](https://github.com/atwx/silverstripe-checkout-demo).
