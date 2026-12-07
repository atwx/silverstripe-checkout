<%-- The cart page body, shared by the CMS CartPage layout and the standalone page at /checkout/cart.
     Expects a controller with CartPageControllerTrait ($Cart, $CartMessage). --%>
<div class="checkout-page checkout-page--cart" data-checkout-cartpage>
    <h1 class="checkout-page__title">$Title</h1>
    <% if $Content %><div class="checkout-page__intro">$Content</div><% end_if %>
    <p class="checkout-message" role="status" data-checkout-cart-message<% if not $CartMessage %> hidden<% end_if %>>$CartMessage</p>
    <div class="checkout-page__cart" data-checkout-cart-content>
        <% include Atwx\Checkout\Includes\CartContents Cart=$Cart %>
    </div>
</div>
