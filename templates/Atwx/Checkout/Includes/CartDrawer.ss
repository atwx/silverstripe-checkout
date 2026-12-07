<% require css('atwx/silverstripe-checkout: client/dist/cart.css') %>
<% require javascript('atwx/silverstripe-checkout: client/dist/cart.js') %>
<%-- Cart drawer, opened by any [data-checkout-cart-open] element (e.g. $CartLink) and, with
     $CartDrawer('floating'), by a floating button that appears once the cart has items.
     Content is loaded by script, so this markup is the same for every visitor. --%>
<div class="checkout-cart" data-checkout-cart data-endpoint="$CheckoutCartEndpoint" data-cookie="$CheckoutCartCookie">
    <% if $Floating %>
        <button type="button" class="checkout-cart__toggle" data-checkout-cart-open data-checkout-cart-floating aria-haspopup="dialog" hidden>
            <span class="checkout-cart__count" data-checkout-cart-count>0</span>
            <% include Atwx\Checkout\Includes\CartIcon %>
            <span class="checkout-visually-hidden"><%t Atwx\Checkout.OpenCart 'Warenkorb öffnen' %></span>
        </button>
    <% end_if %>
    <dialog class="checkout-cart__panel" aria-labelledby="checkout-cart-title" data-checkout-cart-panel>
        <div class="checkout-cart__header">
            <% include Atwx\Checkout\Includes\CartIcon %>
            <h2 class="checkout-cart__title" id="checkout-cart-title"><%t Atwx\Checkout.Cart 'Warenkorb' %></h2>
            <button type="button" class="checkout-cart__close" data-checkout-cart-close>
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M5 5l14 14M19 5L5 19"/></svg>
                <span class="checkout-visually-hidden"><%t Atwx\Checkout.CloseCart 'Warenkorb schließen' %></span>
            </button>
        </div>
        <p class="checkout-message" role="status" data-checkout-cart-message hidden></p>
        <div class="checkout-cart__content" data-checkout-cart-content></div>
    </dialog>
</div>
