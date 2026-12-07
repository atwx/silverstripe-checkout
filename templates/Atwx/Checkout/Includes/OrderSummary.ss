<%-- Items and totals of an order or cart, read-only. Used in the checkout sidebar and on the thanks page.
     Expects $Order (a cart or a placed order). --%>
<div class="checkout-order-summary">
    <ul class="checkout-order-summary__lines">
        <% loop $Order.Items %>
            <li class="checkout-order-summary__line">
                <span class="checkout-order-summary__qty">{$Quantity}&thinsp;×</span>
                <span class="checkout-order-summary__title">$Title</span>
                <span class="checkout-order-summary__price">$SubtotalFormatted</span>
            </li>
        <% end_loop %>
    </ul>
    <% include Atwx\Checkout\Includes\OrderTotals Order=$Order %>
</div>
