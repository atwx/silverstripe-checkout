<%-- New order notification to the shop, with the link to the order in the CMS. Data: $Order, $SiteConfig. --%>
<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1d1d1b;max-width:640px;">
    <p><%t Atwx\Checkout.MailNotificationIntro 'Neue Bestellung im Shop:' %></p>
    <p>
        $Order.CustomerName<br>
        <a href="mailto:$Order.CustomerEmail">$Order.CustomerEmail</a>
        <% if $Order.CustomerPhone %><br>$Order.CustomerPhone<% end_if %>
    </p>
    <% include Atwx\Checkout\Includes\EmailOrderDetails Order=$Order %>
    <% if $Order.CustomerNote %>
        <p><strong><%t Atwx\Checkout.CustomerNote 'Anmerkung' %></strong><br>$Order.CustomerNote</p>
    <% end_if %>
    <% if $Order.AbsoluteCMSEditLink %>
        <p><a href="$Order.AbsoluteCMSEditLink" style="color:#1d1d1b;font-weight:bold;"><%t Atwx\Checkout.MailNotificationCmsLink 'Bestellung {number} im CMS öffnen' number=$Order.OrderNumber %></a></p>
    <% end_if %>
</div>
