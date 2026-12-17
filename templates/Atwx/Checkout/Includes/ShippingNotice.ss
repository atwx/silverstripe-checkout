<%-- Notice of a shipping pause (CheckoutSettings), e.g. above the shop, the cart and the checkout. --%>
<% if $CheckoutShippingNotice %>
    <div class="checkout-shipping-notice" role="status">
        <p class="checkout-shipping-notice__text">$CheckoutShippingNotice</p>
    </div>
<% end_if %>
