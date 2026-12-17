<%-- One table per shipping region with its weight steps (ShippingCostsPage::ShippingZones()). --%>
<div class="checkout-shipping-costs">
    <% if $ShippingZones.Count %>
        <% if $FreeShippingFrom %>
            <p><strong><%t Atwx\Checkout.FreeShippingFrom 'Ab einem Bestellwert von {amount} liefern wir versandkostenfrei.' amount=$FreeShippingFrom %></strong></p>
        <% end_if %>
        <% loop $ShippingZones %>
            <div class="checkout-shipping-costs__zone">
                <% if $Title %><h2 class="checkout-shipping-costs__title">$Title</h2><% end_if %>
                <% if $ShowCountries %><p class="checkout-shipping-costs__countries">$Countries</p><% end_if %>
                <table class="checkout-shipping-costs__rates">
                    <thead>
                        <tr><th scope="col"><%t Atwx\Checkout.ParcelWeight 'Gewicht der Sendung' %></th><th scope="col"><%t Atwx\Checkout.ShippingCosts 'Versandkosten' %></th></tr>
                    </thead>
                    <tbody>
                        <% loop $Rates %>
                            <tr><td>$MaxWeightLabel</td><td>$PriceFormatted</td></tr>
                        <% end_loop %>
                    </tbody>
                </table>
            </div>
        <% end_loop %>
        <% if $HasUndeliveredCountries %>
            <p><%t Atwx\Checkout.OtherCountriesNotDelivered 'In andere Länder können wir über den Shop leider nicht liefern. Bitte wenden Sie sich an uns.' %></p>
        <% end_if %>
    <% else %>
        <p><%t Atwx\Checkout.ShippingCostsAtCheckout 'Die Versandkosten werden im Checkout anhand Ihrer Lieferadresse berechnet und vor der Bestellung angezeigt.' %></p>
    <% end_if %>
</div>
