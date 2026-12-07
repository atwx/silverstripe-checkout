<%-- Subtotal, adjustments (shipping, discounts) and total of an order or cart. Expects $Order. --%>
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
