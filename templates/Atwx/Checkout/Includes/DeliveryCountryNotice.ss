<%-- Notice in the cart (drawer and cart page) when the shop does not ship to the country of the cart
     (shipping regions, ShippingZone). The country is chosen with the delivery address at the checkout.
     Expects $Cart. --%>
<% if $Cart.NeedsShipping && not $Cart.IsDeliverable %>
    <p class="checkout-delivery-country__notice" role="status"><%t Atwx\Checkout.NotDeliverable 'Lieferungen in das gewählte Land ({country}) sind über den Shop leider nicht möglich. Bitte wenden Sie sich an uns.' country=$Cart.DeliveryCountryName %></p>
<% end_if %>
