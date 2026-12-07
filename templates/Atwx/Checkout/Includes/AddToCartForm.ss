<% if $CanPurchase %>
    <form class="checkout-add" method="post" action="$Action" data-checkout-add>
        <input type="hidden" name="PurchasableClass" value="$PurchasableClass">
        <input type="hidden" name="PurchasableID" value="$PurchasableID">
        <input type="hidden" name="SecurityID" value="$SecurityID">
        <% if $WithQuantity %>
            <label class="checkout-add__quantity">
                <span class="checkout-add__label"><%t Atwx\Checkout.Quantity 'Menge' %></span>
                <input type="number" name="Quantity" value="1" min="1" max="$MaxQuantity" inputmode="numeric" class="checkout-quantity">
            </label>
        <% end_if %>
        <button type="submit" class="checkout-button checkout-add__button">
            <% include Atwx\Checkout\Includes\CartIcon %>
            <span><%t Atwx\Checkout.AddToCart 'In den Warenkorb' %></span>
        </button>
    </form>
<% else_if $SoldOut %>
    <p class="checkout-add checkout-add--unavailable checkout-add--soldout"><%t Atwx\Checkout.SoldOut 'Vergriffen' %></p>
<% else %>
    <p class="checkout-add checkout-add--unavailable"><%t Atwx\Checkout.NotAvailable 'Nicht verfügbar' %></p>
<% end_if %>
