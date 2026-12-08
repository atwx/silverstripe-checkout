<%-- Withdrawal function body, shared by the WithdrawalFormPage layout and the standalone /checkout/withdraw.
     $Mode: form, received. --%>
<div class="checkout-page checkout-page--withdrawal checkout-withdrawal checkout-withdrawal--{$Mode}">
    <h1 class="checkout-page__title">$Title</h1>
    <% if $Mode == 'form' %>
        <% if $Content %><div class="checkout-page__intro">$Content</div>
        <% else %>
            <p class="checkout-page__intro"><%t Atwx\Checkout.WithdrawalIntro 'Hier können Sie Ihren Kaufvertrag widerrufen. Bitte geben Sie Ihren Namen, Ihre E-Mail-Adresse und die Bestellnummer an. Wir bestätigen Ihnen den Eingang sofort per E-Mail.' %></p>
        <% end_if %>
        $WithdrawalForm
    <% else_if $Mode == 'received' %>
        <p><%t Atwx\Checkout.WithdrawalReceived 'Ihr Widerruf ist am {date} um {time} Uhr bei uns eingegangen. Eine Bestätigung haben wir an {email} geschickt.' date=$Withdrawal.ReceivedAt.Format('dd.MM.yyyy') time=$Withdrawal.ReceivedAt.Format('HH:mm') email=$Withdrawal.Email %></p>
        <% include Atwx\Checkout\Includes\WithdrawalDetails Withdrawal=$Withdrawal %>
    <% end_if %>
</div>
