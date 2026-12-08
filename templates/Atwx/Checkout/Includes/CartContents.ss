<%-- Cart lines and totals. Rendered into the drawer by the cart script and on the cart page. --%>
<% if $Cart && $Cart.Items.Count %>
    <ul class="checkout-lines">
        <% loop $Cart.Items %>
            <li class="checkout-line">
                <div class="checkout-line__image">
                    <% if $CartImage %>$CartImage.FitMax(120, 160)<% else %><span class="checkout-line__placeholder" aria-hidden="true"></span><% end_if %>
                </div>
                <div class="checkout-line__body">
                    <p class="checkout-line__title">
                        <% if $PurchasableLink %><a href="$PurchasableLink">$Title</a><% else %>$Title<% end_if %>
                    </p>
                    <div class="checkout-line__row">
                        <form method="post" action="{$CheckoutCartEndpoint}/update" class="checkout-line__quantity" data-checkout-update>
                            <input type="hidden" name="ItemID" value="$ID">
                            <input type="hidden" name="SecurityID" value="$SecurityID">
                            <label>
                                <span class="checkout-line__label"><%t Atwx\Checkout.Quantity 'Menge' %></span>
                                <input type="number" name="Quantity" value="$Quantity" min="0" max="$MaxQuantity" inputmode="numeric" class="checkout-quantity">
                            </label>
                            <button type="submit" class="checkout-link-button" data-checkout-noscript><%t Atwx\Checkout.Update 'Aktualisieren' %></button>
                        </form>
                        <span class="checkout-line__price">$SubtotalFormatted</span>
                    </div>
                    <form method="post" action="{$CheckoutCartEndpoint}/remove" class="checkout-line__remove" data-checkout-update>
                        <input type="hidden" name="ItemID" value="$ID">
                        <input type="hidden" name="SecurityID" value="$SecurityID">
                        <button type="submit" class="checkout-link-button"><%t Atwx\Checkout.Remove 'Entfernen' %></button>
                    </form>
                </div>
            </li>
        <% end_loop %>
    </ul>
    <% include Atwx\Checkout\Includes\OrderTotals Order=$Cart %>
    <% include Atwx\Checkout\Includes\DiscountCodeForm Cart=$Cart %>
    <div class="checkout-actions">
        <% if $CheckoutLink %>
            <a href="$CheckoutLink" class="checkout-button"><%t Atwx\Checkout.ToCheckout 'Zur Kasse gehen' %></a>
        <% else %>
            <a href="$CheckoutCartPageLink" class="checkout-button" data-checkout-hide-on-cartpage><%t Atwx\Checkout.ToCart 'Zum Warenkorb' %></a>
        <% end_if %>
    </div>
<% else %>
    <p class="checkout-empty"><%t Atwx\Checkout.CartEmpty 'Ihr Warenkorb ist leer.' %></p>
<% end_if %>
