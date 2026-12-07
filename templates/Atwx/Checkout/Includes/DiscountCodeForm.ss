<%-- Discount code field for the cart. Expects $Cart; only shown when discount codes exist.
     data-checkout-update: the cart script posts it in the background and re-renders the cart.
     Plain=1 posts normally and reloads the page (checkout page: totals and form must refresh). --%>
<% if $CheckoutDiscountCodes %>
    <% if $Cart.DiscountCode %>
        <form method="post" action="{$CheckoutCartEndpoint}/removediscount" class="checkout-discount checkout-discount--applied" <% if not $Plain %>data-checkout-update<% end_if %>>
            <input type="hidden" name="SecurityID" value="$SecurityID">
            <span><%t Atwx\Checkout.DiscountCodeApplied 'Rabattcode' %> <strong>$Cart.DiscountCode</strong></span>
            <button type="submit" class="checkout-link-button"><%t Atwx\Checkout.Remove 'Entfernen' %></button>
        </form>
    <% else %>
        <form method="post" action="{$CheckoutCartEndpoint}/discount" class="checkout-discount" <% if not $Plain %>data-checkout-update<% end_if %>>
            <input type="hidden" name="SecurityID" value="$SecurityID">
            <label for="checkout-discount-code-$Cart.ID" class="checkout-discount__label"><%t Atwx\Checkout.DiscountCode 'Rabattcode' %></label>
            <div class="checkout-discount__row">
                <input type="text" name="Code" id="checkout-discount-code-$Cart.ID" autocomplete="off" required>
                <button type="submit" class="checkout-button checkout-button--secondary"><%t Atwx\Checkout.Redeem 'Einlösen' %></button>
            </div>
        </form>
    <% end_if %>
<% end_if %>
