<%-- The content of a withdrawal declaration, for the page and the mails. Data: $Withdrawal. --%>
<dl class="checkout-facts">
    <dt><%t Atwx\Checkout.WithdrawalName 'Name' %></dt>
    <dd>$Withdrawal.Name</dd>
    <dt><%t Atwx\Checkout.WithdrawalEmail 'E-Mail' %></dt>
    <dd>$Withdrawal.Email</dd>
    <dt><%t Atwx\Checkout.WithdrawalOrder 'Bestellnummer' %></dt>
    <dd>$Withdrawal.OrderNumber</dd>
    <dt><%t Atwx\Checkout.WithdrawalScope 'Widerrufen' %></dt>
    <dd><% if $Withdrawal.Items %>$Withdrawal.Items<% else %><%t Atwx\Checkout.WithdrawalWhole 'die ganze Bestellung' %><% end_if %></dd>
    <dt><%t Atwx\Checkout.WithdrawalReceivedAt 'Eingegangen' %></dt>
    <dd>$Withdrawal.ReceivedAt.Format('dd.MM.yyyy, HH:mm') Uhr</dd>
</dl>
