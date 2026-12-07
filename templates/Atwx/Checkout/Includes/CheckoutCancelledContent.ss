<%-- Payment not completed. Expects $Order, $PaymentMethods (Code, Label) and $RetryLink. --%>
<div class="checkout-page checkout-page--cancelled">
    <h1 class="checkout-page__title"><%t Atwx\Checkout.CancelledTitle 'Zahlung nicht abgeschlossen' %></h1>
    <p><%t Atwx\Checkout.CancelledText 'Ihre Bestellung {number} ist gespeichert, aber die Zahlung wurde nicht abgeschlossen. Sie können sie jetzt erneut starten.' number=$Order.OrderNumber %></p>

    <% include Atwx\Checkout\Includes\OrderSummary Order=$Order %>

    <form method="post" action="$RetryLink" class="checkout-retry">
        <input type="hidden" name="SecurityID" value="$SecurityID">
        <% if $PaymentMethods.Count > 1 %>
            <fieldset>
                <legend><%t Atwx\Checkout.PaymentMethod 'Zahlungsart' %></legend>
                <% loop $PaymentMethods %>
                    <label class="checkout-retry__method">
                        <input type="radio" name="PaymentMethod" value="$Code"<% if $IsFirst %> checked<% end_if %>> $Label
                    </label>
                <% end_loop %>
            </fieldset>
        <% else %>
            <% loop $PaymentMethods %><input type="hidden" name="PaymentMethod" value="$Code"><% end_loop %>
        <% end_if %>
        <button type="submit" class="checkout-button"><%t Atwx\Checkout.Retry 'Erneut bezahlen' %></button>
    </form>
</div>
