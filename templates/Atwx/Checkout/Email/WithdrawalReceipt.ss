<%-- Acknowledgment of receipt of a withdrawal, to the customer. Data: $Withdrawal, $SiteConfig.
     It confirms the receipt only, not that the withdrawal is valid. --%>
<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1d1d1b;max-width:640px;">
    <p><%t Atwx\Checkout.MailGreeting 'Guten Tag {name},' name=$Withdrawal.Name %></p>
    <p><%t Atwx\Checkout.MailWithdrawalIntro 'wir bestätigen den Eingang Ihres Widerrufs am {date} um {time} Uhr. Sie haben Folgendes erklärt:' date=$Withdrawal.ReceivedAt.Format('dd.MM.yyyy') time=$Withdrawal.ReceivedAt.Format('HH:mm') %></p>
    <table cellpadding="4" cellspacing="0" style="border-collapse:collapse;font-size:15px;">
        <tr><td style="color:#666;">Name</td><td>$Withdrawal.Name</td></tr>
        <tr><td style="color:#666;">E-Mail</td><td>$Withdrawal.Email</td></tr>
        <tr><td style="color:#666;"><%t Atwx\Checkout.WithdrawalOrder 'Bestellnummer' %></td><td>$Withdrawal.OrderNumber</td></tr>
        <tr><td style="color:#666;"><%t Atwx\Checkout.WithdrawalScope 'Widerrufen' %></td><td><% if $Withdrawal.Items %>$Withdrawal.Items<% else %><%t Atwx\Checkout.WithdrawalWhole 'die ganze Bestellung' %><% end_if %></td></tr>
        <tr><td style="color:#666;"><%t Atwx\Checkout.WithdrawalReceivedAt 'Eingegangen' %></td><td>$Withdrawal.ReceivedAt.Format('dd.MM.yyyy, HH:mm') Uhr</td></tr>
    </table>
    <p><%t Atwx\Checkout.MailWithdrawalNext 'Diese E-Mail bestätigt den Eingang Ihrer Erklärung. Wie es weitergeht, insbesondere zur Rücksendung, teilen wir Ihnen gesondert mit.' %></p>
    <p><%t Atwx\Checkout.MailClosing 'Mit freundlichen Grüßen' %><br><% if $SiteConfig %>$SiteConfig.Title<% end_if %></p>
</div>
