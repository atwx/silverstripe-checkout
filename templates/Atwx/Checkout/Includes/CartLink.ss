<%-- Cart icon with item count for the site navigation. A plain link to the cart page;
     with the cart script and $CartDrawer on the page it opens the drawer instead. --%>
<a href="$CheckoutCartPageLink" class="checkout-cart-link" data-checkout-cart-open>
    <% include Atwx\Checkout\Includes\CartIcon %>
    <span class="checkout-cart-link__label"><%t Atwx\Checkout.Cart 'Warenkorb' %></span>
    <span class="checkout-cart-link__count" data-checkout-cart-count hidden>0</span>
</a>
