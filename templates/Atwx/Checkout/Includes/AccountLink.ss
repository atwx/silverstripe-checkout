<%-- Login / account link for the navigation. Depends on the session (logged in or not). --%>
<% if $CheckoutAccountLink %>
    <a href="$CheckoutAccountLink" class="checkout-account-link">
        <svg class="checkout-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
        <span><% if $CurrentMember %><%t Atwx\Checkout.MyAccount 'Mein Konto' %><% else %><%t Atwx\Checkout.Login 'Anmelden' %><% end_if %></span>
    </a>
<% end_if %>
