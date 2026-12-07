<div class="form-group field">
    <div class="form__field-holder" style="display:flex;gap:3rem">
        <div><strong><%t Atwx\Checkout.BillingAddress 'Rechnungsadresse' %></strong><br>
            <% if $BillingAddress.exists %>$BillingAddress.Formatted<% else %>–<% end_if %></div>
        <div><strong><%t Atwx\Checkout.ShippingAddress 'Lieferadresse' %></strong><br>
            <% if $ShippingAddress.exists %>$ShippingAddress.Formatted<% else %><%t Atwx\Checkout.SameAsBilling 'wie Rechnungsadresse' %><% end_if %></div>
        <div><strong><%t Atwx\Checkout.Contact 'Kontakt' %></strong><br>
            $CustomerEmail<% if $CustomerPhone %><br>$CustomerPhone<% end_if %>
            <% if $CustomerNote %><br><br><em>$CustomerNote</em><% end_if %></div>
    </div>
</div>
