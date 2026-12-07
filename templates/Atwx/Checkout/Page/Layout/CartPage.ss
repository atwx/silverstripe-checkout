<div class="checkout-page checkout-page--cart" data-checkout-cartpage>
    <h1 class="checkout-page__title">$Title</h1>
    <% if $Content %><div class="checkout-page__intro">$Content</div><% end_if %>
    <% if $CartMessage %><p class="checkout-message checkout-message--error">$CartMessage</p><% end_if %>
    <div class="checkout-page__cart" data-checkout-cart-content>
        <% include Atwx\Checkout\Includes\CartContents Cart=$Cart, CartPage=$data %>
    </div>
</div>
