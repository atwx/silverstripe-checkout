<%-- Thanks page after the order. Expects $Order (placed) and optionally $ThanksContent (CheckoutPage). --%>
<div class="checkout-page checkout-page--thanks">
    <% if $Order.isCompleted %>
        <h1 class="checkout-page__title"><%t Atwx\Checkout.ThanksTitle 'Vielen Dank für Ihre Bestellung' %></h1>
        <% if $ThanksContent %>
            <div class="checkout-page__intro">$ThanksContent</div>
        <% else %>
            <p><%t Atwx\Checkout.ThanksText 'Wir haben Ihre Bestellung erhalten. Eine Bestätigung haben wir an {email} geschickt.' email=$Order.CustomerEmail %></p>
        <% end_if %>
    <% else %>
        <h1 class="checkout-page__title"><%t Atwx\Checkout.PendingTitle 'Zahlung wird bestätigt' %></h1>
        <p><%t Atwx\Checkout.PendingText 'Ihre Zahlung ist noch nicht bestätigt. Sobald sie eingegangen ist, erhalten Sie eine Bestätigung per E-Mail.' %></p>
    <% end_if %>

    <dl class="checkout-facts">
        <dt><%t Atwx\Checkout.OrderNumber 'Bestellnummer' %></dt>
        <dd>$Order.OrderNumber</dd>
        <% if $Order.PaymentMethodLabel %>
            <dt><%t Atwx\Checkout.PaymentMethod 'Zahlungsart' %></dt>
            <dd>$Order.PaymentMethodLabel</dd>
        <% end_if %>
    </dl>

    <% include Atwx\Checkout\Includes\OrderSummary Order=$Order %>

    <div class="checkout-addresses">
        <div>
            <h2><%t Atwx\Checkout.BillingAddress 'Rechnungsadresse' %></h2>
            <p>$Order.BillingAddress.Formatted</p>
        </div>
        <div>
            <h2><%t Atwx\Checkout.ShippingAddress 'Lieferadresse' %></h2>
            <p><% if $Order.HasSeparateShippingAddress %>$Order.ShippingAddress.Formatted<% else %><%t Atwx\Checkout.SameAsBilling 'wie Rechnungsadresse' %><% end_if %></p>
        </div>
    </div>
</div>
