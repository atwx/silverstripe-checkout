<%-- New withdrawal, to the shop, with the link to it in the CMS. Data: $Withdrawal, $SiteConfig. --%>
<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1d1d1b;max-width:640px;">
    <p><%t Atwx\Checkout.MailWithdrawalNotificationIntro 'Über die Widerrufsfunktion ist ein Widerruf eingegangen:' %></p>
    <table cellpadding="4" cellspacing="0" style="border-collapse:collapse;font-size:15px;">
        <tr><td style="color:#666;">Name</td><td>$Withdrawal.Name</td></tr>
        <tr><td style="color:#666;">E-Mail</td><td>$Withdrawal.Email</td></tr>
        <tr><td style="color:#666;"><%t Atwx\Checkout.WithdrawalOrder 'Bestellnummer' %></td><td>$Withdrawal.OrderNumber<% if not $Withdrawal.Order.exists %> (<%t Atwx\Checkout.WithdrawalNoMatch 'keine passende Bestellung gefunden' %>)<% end_if %></td></tr>
        <tr><td style="color:#666;"><%t Atwx\Checkout.WithdrawalScope 'Widerrufen' %></td><td><% if $Withdrawal.Items %>$Withdrawal.Items<% else %><%t Atwx\Checkout.WithdrawalWhole 'die ganze Bestellung' %><% end_if %></td></tr>
        <tr><td style="color:#666;"><%t Atwx\Checkout.WithdrawalReceivedAt 'Eingegangen' %></td><td>$Withdrawal.ReceivedAt.Format('dd.MM.yyyy, HH:mm') Uhr</td></tr>
    </table>
    <% if $Withdrawal.AbsoluteCMSEditLink %>
        <p><a href="$Withdrawal.AbsoluteCMSEditLink" style="color:#1d1d1b;font-weight:bold;"><%t Atwx\Checkout.MailWithdrawalNotificationCmsLink 'Widerruf im CMS öffnen' %></a></p>
    <% else %>
        <p><%t Atwx\Checkout.MailWithdrawalNotificationCms 'Die Erklärung steht im CMS unter Bestellungen › Widerrufe.' %></p>
    <% end_if %>
</div>
