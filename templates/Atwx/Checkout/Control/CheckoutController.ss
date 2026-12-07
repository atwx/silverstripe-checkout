<!doctype html>
<%-- Standalone checkout (/checkout, /checkout/thanks/…, /checkout/cancelled/…) for projects without a CheckoutPage.
     $Mode is index, thanks or cancelled. Override this template in your theme to use your own layout. --%>
<html lang="$Lang">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>$Title</title>
    <% require css('atwx/silverstripe-checkout: client/dist/cart.css') %>
    <% require javascript('atwx/silverstripe-checkout: client/dist/cart.js') %>
</head>
<body>
    <main>
        <% if $Mode == 'thanks' %>
            <% include Atwx\Checkout\Includes\CheckoutThanksContent %>
        <% else_if $Mode == 'cancelled' %>
            <% include Atwx\Checkout\Includes\CheckoutCancelledContent %>
        <% else %>
            <% include Atwx\Checkout\Includes\CheckoutPageContent %>
        <% end_if %>
    </main>
</body>
</html>
