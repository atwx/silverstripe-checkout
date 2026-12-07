<%-- Navigation inside the customer account. --%>
<nav class="checkout-account__nav" aria-label="<%t Atwx\Checkout.AccountNav 'Kundenkonto' %>">
    <a href="$Link"<% if $Mode == 'overview' %> aria-current="page"<% end_if %>><%t Atwx\Checkout.Overview 'Übersicht' %></a>
    <a href="{$Link('orders')}"<% if $Mode == 'orders' || $Mode == 'order' %> aria-current="page"<% end_if %>><%t Atwx\Checkout.Orders 'Bestellungen' %></a>
    <a href="{$Link('addresses')}"<% if $Mode == 'addresses' %> aria-current="page"<% end_if %>><%t Atwx\Checkout.Addresses 'Adressen' %></a>
    <a href="{$Link('profile')}"<% if $Mode == 'profile' %> aria-current="page"<% end_if %>><%t Atwx\Checkout.Profile 'Meine Daten' %></a>
    <form method="post" action="$AccountLogoutLink" class="checkout-account__logout">
        <input type="hidden" name="SecurityID" value="$SecurityID">
        <button type="submit" class="checkout-link-button"><%t Atwx\Checkout.Logout 'Abmelden' %></button>
    </form>
</nav>
