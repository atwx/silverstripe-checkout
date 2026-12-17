<%-- Subtotal, adjustments (shipping, discounts) and total of an order or cart. Expects $Order.
     With ShippingEstimate (the cart, with shipping regions: Order.ShowsShippingEstimate) the shipping
     costs are left out and noted below, linked to the shipping costs page ($CheckoutShippingCostsLink);
     the checkout settles them by the delivery address. --%>
<% if $ShippingEstimate %>
    <dl class="checkout-totals">
        <% if $Order.AdjustmentsWithoutShipping.Count %>
            <div class="checkout-totals__row">
                <dt><%t Atwx\Checkout.GoodsValue 'Warenwert' %></dt>
                <dd>$Order.SubtotalFormatted</dd>
            </div>
            <% loop $Order.AdjustmentsWithoutShipping %>
                <div class="checkout-totals__row checkout-totals__row--{$Type}">
                    <dt>$Title</dt>
                    <dd>$AmountFormatted</dd>
                </div>
            <% end_loop %>
        <% end_if %>
        <div class="checkout-totals__row checkout-totals__row--total">
            <dt><%t Atwx\Checkout.Subtotal 'Zwischensumme' %> <small><%t Atwx\Checkout.VatIncluded 'inkl. MwSt.' %></small></dt>
            <dd>$Order.TotalWithoutShippingFormatted</dd>
        </div>
    </dl>
    <% if $Order.NeedsShipping %>
        <p class="checkout-totals__note"><%t Atwx\Checkout.ShippingEstimatePrefix 'zzgl.' %> <% if $CheckoutShippingCostsLink %><a href="$CheckoutShippingCostsLink"><%t Atwx\Checkout.ShippingCosts 'Versandkosten' %></a><% else %><%t Atwx\Checkout.ShippingCosts 'Versandkosten' %><% end_if %><%t Atwx\Checkout.ShippingEstimateSuffix ', im Checkout nach Lieferland berechnet' %></p>
    <% end_if %>
<% else %>
    <dl class="checkout-totals">
        <% if $Order.Adjustments.Count %>
            <div class="checkout-totals__row">
                <dt><%t Atwx\Checkout.Subtotal 'Zwischensumme' %></dt>
                <dd>$Order.SubtotalFormatted</dd>
            </div>
            <% loop $Order.Adjustments %>
                <div class="checkout-totals__row checkout-totals__row--{$Type}">
                    <dt>$Title</dt>
                    <dd>$AmountFormatted</dd>
                </div>
            <% end_loop %>
        <% end_if %>
        <div class="checkout-totals__row checkout-totals__row--total">
            <dt><%t Atwx\Checkout.Total 'Gesamtsumme' %> <small><%t Atwx\Checkout.VatIncluded 'inkl. MwSt.' %></small></dt>
            <dd>$Order.TotalFormatted</dd>
        </div>
    </dl>
<% end_if %>
