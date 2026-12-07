<!doctype html>
<%-- Standalone cart page (/checkout/cart) for projects without a CartPage.
     Override this template in your theme to use your own layout. --%>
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
        <% include Atwx\Checkout\Includes\CartPageContent %>
    </main>
</body>
</html>
