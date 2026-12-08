<%-- Order confirmation to the customer. Data: $Order, $SiteConfig (null without silverstripe/siteconfig). --%>
<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1d1d1b;max-width:640px;">
    <p><%t Atwx\Checkout.MailGreeting 'Guten Tag {name},' name=$Order.BillingAddress.Name %></p>
    <p><%t Atwx\Checkout.MailConfirmationIntro 'vielen Dank für Ihre Bestellung. Wir haben sie erhalten und bearbeiten sie so schnell wie möglich.' %></p>
    <% include Atwx\Checkout\Includes\EmailOrderDetails Order=$Order %>
    <% if $Order.CustomerNote %>
        <p><strong><%t Atwx\Checkout.Note 'Ihre Anmerkung' %></strong><br>$Order.CustomerNote</p>
    <% end_if %>
    <% if $Order.AbsoluteWithdrawalFormLink %>
        <p><%t Atwx\Checkout.MailWithdrawalLink 'Sie möchten Ihren Vertrag widerrufen? Das geht hier:' %> <a href="$Order.AbsoluteWithdrawalFormLink">$Order.AbsoluteWithdrawalFormLink</a></p>
    <% end_if %>
    <p><%t Atwx\Checkout.MailClosing 'Mit freundlichen Grüßen' %><br><% if $SiteConfig %>$SiteConfig.Title<% end_if %></p>
</div>
