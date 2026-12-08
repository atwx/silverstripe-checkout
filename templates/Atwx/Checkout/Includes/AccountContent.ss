<%-- Customer account body, shared by the AccountPage layout and the standalone /checkout/account.
     $Mode: login, register, overview, orders, order, addresses, profile. --%>
<div class="checkout-page checkout-page--account checkout-account checkout-account--{$Mode}">
    <h1 class="checkout-page__title">$Title</h1>
    <% if $CurrentCustomer %><% include Atwx\Checkout\Includes\AccountNav %><% end_if %>

    <% if $Mode == 'login' %>
        <% if $Content %><div class="checkout-page__intro">$Content</div><% end_if %>
        <div class="checkout-account__columns">
            <section>
                <h2><%t Atwx\Checkout.HaveAccount 'Ich habe ein Kundenkonto' %></h2>
                $LoginForm
                <p><a href="$LostPasswordLink" class="checkout-link-button"><%t Atwx\Checkout.LostPassword 'Passwort vergessen?' %></a></p>
            </section>
            <section>
                <h2><%t Atwx\Checkout.NewCustomer 'Neu hier?' %></h2>
                <p><%t Atwx\Checkout.NewCustomerText 'Mit einem Kundenkonto sind Ihre Adressen bei der nächsten Bestellung schon ausgefüllt, und Sie sehen Ihre Bestellungen.' %></p>
                <p><a href="$RegisterLink" class="checkout-button checkout-button--secondary"><%t Atwx\Checkout.Register 'Konto anlegen' %></a></p>
                <p class="checkout-account__hint"><%t Atwx\Checkout.GuestHint 'Sie können auch ohne Kundenkonto bestellen.' %></p>
            </section>
        </div>

    <% else_if $Mode == 'register' %>
        $RegisterForm
        <p><a href="$Link" class="checkout-link-button"><%t Atwx\Checkout.HaveAccountLogin 'Ich habe schon ein Konto – anmelden' %></a></p>

    <% else_if $Mode == 'overview' %>
        <p><%t Atwx\Checkout.Welcome 'Willkommen, {name}.' name=$CurrentCustomer.FirstName %></p>
        <h2><%t Atwx\Checkout.LatestOrders 'Letzte Bestellungen' %></h2>
        <% include Atwx\Checkout\Includes\AccountOrderList Orders=$Orders %>
        <% if $Orders.Count %><p><a href="{$Link('orders')}" class="checkout-link-button"><%t Atwx\Checkout.AllOrders 'Alle Bestellungen' %></a></p><% end_if %>
        <% if $CurrentCustomer.BillingAddress.exists %>
            <h2><%t Atwx\Checkout.BillingAddress 'Rechnungsadresse' %></h2>
            <p>$CurrentCustomer.BillingAddress.Formatted</p>
        <% end_if %>

    <% else_if $Mode == 'orders' %>
        <% include Atwx\Checkout\Includes\AccountOrderList Orders=$Orders %>

    <% else_if $Mode == 'order' %>
        <dl class="checkout-facts">
            <dt><%t Atwx\Checkout.OrderDate 'Datum' %></dt>
            <dd>$Order.PlacedAt.Format('dd.MM.yyyy')</dd>
            <dt><%t Atwx\Checkout.Status 'Status' %></dt>
            <dd>$Order.ProcessingStatusLabel</dd>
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
        <% if $Order.WithdrawalFormLink %>
            <p><% include Atwx\Checkout\Includes\WithdrawalButton Link=$Order.WithdrawalFormLink %></p>
        <% end_if %>
        <p><a href="{$Link('orders')}" class="checkout-link-button"><%t Atwx\Checkout.BackToOrders 'Zurück zu den Bestellungen' %></a></p>

    <% else_if $Mode == 'addresses' %>
        <p><%t Atwx\Checkout.AddressesText 'Diese Adressen werden bei Ihren Bestellungen vorausgefüllt.' %></p>
        $AddressForm

    <% else_if $Mode == 'profile' %>
        $ProfileForm
        <p><a href="$ChangePasswordLink" class="checkout-link-button"><%t Atwx\Checkout.ChangePassword 'Passwort ändern' %></a></p>
    <% end_if %>
</div>
