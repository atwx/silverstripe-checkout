<%-- The checkout page body, shared by the CMS CheckoutPage layout and the standalone page at /checkout.
     Expects a controller with CheckoutPageControllerTrait ($CheckoutForm, $Cart). --%>
<div class="checkout-page checkout-page--checkout">
    <h1 class="checkout-page__title">$Title</h1>
    <% if $Content %><div class="checkout-page__intro">$Content</div><% end_if %>
    <% if $CartMessage %><p class="checkout-message checkout-message--error">$CartMessage</p><% end_if %>
    <% if $CheckoutForm %>
        <div class="checkout-grid">
            <div class="checkout-grid__main">
                <% if $CheckoutLoginLink %>
                    <p class="checkout-login-hint"><%t Atwx\Checkout.CheckoutLoginHint 'Sie haben ein Kundenkonto?' %> <a href="$CheckoutLoginLink"><%t Atwx\Checkout.Login 'Anmelden' %></a></p>
                <% end_if %>
                $CheckoutForm
            </div>
            <aside class="checkout-grid__aside">
                <h2 class="checkout-grid__heading"><%t Atwx\Checkout.YourOrder 'Ihre Bestellung' %></h2>
                <% include Atwx\Checkout\Includes\OrderSummary Order=$Cart %>
                <% include Atwx\Checkout\Includes\DiscountCodeForm Cart=$Cart, Plain=1 %>
                <p><a href="$CheckoutCartPageLink" class="checkout-link-button"><%t Atwx\Checkout.EditCart 'Warenkorb bearbeiten' %></a></p>
            </aside>
        </div>
    <% else %>
        <p class="checkout-empty"><%t Atwx\Checkout.CartEmpty 'Ihr Warenkorb ist leer.' %></p>
    <% end_if %>
</div>
