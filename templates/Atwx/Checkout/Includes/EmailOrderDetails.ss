<%-- Order details for the mails: items, total, payment method, addresses. Inline styles for mail clients. Expects $Order. --%>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:16px 0;">
    <tr>
        <td style="padding:4px 0;color:#666;">
            <%t Atwx\Checkout.OrderNumber 'Bestellnummer' %>: <strong style="color:#1d1d1b;">$Order.OrderNumber</strong><br>
            <%t Atwx\Checkout.OrderDate 'Datum' %>: $Order.PlacedAt.Format('dd.MM.yyyy HH:mm')
            <% if $Order.PaymentMethodLabel %><br><%t Atwx\Checkout.PaymentMethod 'Zahlungsart' %>: $Order.PaymentMethodLabel<% end_if %>
        </td>
    </tr>
</table>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
    <% loop $Order.Items %>
        <tr>
            <td style="padding:8px 8px 8px 0;border-bottom:1px solid #ddd;vertical-align:top;white-space:nowrap;">{$Quantity} ×</td>
            <td style="padding:8px 8px;border-bottom:1px solid #ddd;vertical-align:top;">$Title<br><span style="color:#666;font-size:13px;">$PriceFormatted</span></td>
            <td style="padding:8px 0 8px 8px;border-bottom:1px solid #ddd;vertical-align:top;text-align:right;white-space:nowrap;">$SubtotalFormatted</td>
        </tr>
    <% end_loop %>
    <% if $Order.Adjustments.Count %>
        <tr>
            <td></td>
            <td style="padding:8px 8px 2px;"><%t Atwx\Checkout.Subtotal 'Zwischensumme' %></td>
            <td style="padding:8px 0 2px 8px;text-align:right;white-space:nowrap;">$Order.SubtotalFormatted</td>
        </tr>
        <% loop $Order.Adjustments %>
            <tr>
                <td></td>
                <td style="padding:2px 8px;">$Title</td>
                <td style="padding:2px 0 2px 8px;text-align:right;white-space:nowrap;">$AmountFormatted</td>
            </tr>
        <% end_loop %>
    <% end_if %>
    <tr>
        <td></td>
        <td style="padding:12px 8px;font-weight:bold;"><%t Atwx\Checkout.Total 'Gesamtsumme' %> <span style="font-weight:normal;color:#666;font-size:13px;"><%t Atwx\Checkout.VatIncluded 'inkl. MwSt.' %></span></td>
        <td style="padding:12px 0 12px 8px;font-weight:bold;text-align:right;white-space:nowrap;">$Order.TotalFormatted</td>
    </tr>
</table>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:16px 0;">
    <tr>
        <td width="50%" style="padding:0 8px 0 0;vertical-align:top;">
            <strong><%t Atwx\Checkout.BillingAddress 'Rechnungsadresse' %></strong><br>
            $Order.BillingAddress.Formatted
        </td>
        <td width="50%" style="padding:0 0 0 8px;vertical-align:top;">
            <strong><%t Atwx\Checkout.ShippingAddress 'Lieferadresse' %></strong><br>
            <% if $Order.HasSeparateShippingAddress %>$Order.ShippingAddress.Formatted<% else %><%t Atwx\Checkout.SameAsBilling 'wie Rechnungsadresse' %><% end_if %>
        </td>
    </tr>
</table>
