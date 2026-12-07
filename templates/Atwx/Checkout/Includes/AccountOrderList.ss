<%-- List of a customer's orders. Expects $Orders. --%>
<% if $Orders.Count %>
    <table class="checkout-orders">
        <thead>
            <tr>
                <th><%t Atwx\Checkout.OrderNumber 'Bestellnummer' %></th>
                <th><%t Atwx\Checkout.OrderDate 'Datum' %></th>
                <th><%t Atwx\Checkout.Status 'Status' %></th>
                <th class="checkout-orders__amount"><%t Atwx\Checkout.Total 'Gesamtsumme' %></th>
            </tr>
        </thead>
        <tbody>
            <% loop $Orders %>
                <tr>
                    <td><a href="{$Up.Link('order')}/$ID">$OrderNumber</a></td>
                    <td>$PlacedAt.Format('dd.MM.yyyy')</td>
                    <td>$ProcessingStatusLabel</td>
                    <td class="checkout-orders__amount">$TotalFormatted</td>
                </tr>
            <% end_loop %>
        </tbody>
    </table>
<% else %>
    <p class="checkout-empty"><%t Atwx\Checkout.NoOrders 'Sie haben noch keine Bestellungen.' %></p>
<% end_if %>
