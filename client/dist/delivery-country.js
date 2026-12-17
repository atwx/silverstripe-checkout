/*
 * Checkout with shipping regions (ShippingZone.enabled): the country of the delivery
 * address decides the shipping costs. The checkout form posts it right away
 * (CartController::country()) and shows the new totals; CartTotal is the total the
 * order is checked against. Added by CheckoutPageControllerTrait::prepareDeliveryCountry().
 */
(function () {
    'use strict';

    function init(form) {
        var url = form.getAttribute('data-checkout-delivery-country');
        var message = form.getAttribute('data-checkout-not-deliverable');
        var separate = form.querySelector('[name="SeparateShipping"]');
        var countryField = function () {
            return form.querySelector(separate && separate.checked ? '[name="ShippingCountry"]' : '[name="BillingCountry"]');
        };
        var totals = function () {
            var grid = form.closest('.checkout-grid');
            return grid ? grid.querySelector('.checkout-grid__aside .checkout-totals') : null;
        };
        var notice = null;
        var field = countryField();
        var last = field ? field.value : null;

        var update = function () {
            var field = countryField();
            if (!field || !field.value || field.value === last) {
                return;
            }
            last = field.value;
            var body = new FormData();
            var token = form.querySelector('[name="SecurityID"]');
            body.append('Country', field.value);
            body.append('SecurityID', token ? token.value : '');
            fetch(url, {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function (response) {
                    return response.ok ? response.json() : Promise.reject(response);
                })
                .then(function (data) {
                    var current = totals();
                    if (current && data.totalsHtml) {
                        current.outerHTML = data.totalsHtml;
                    }
                    if (form.elements.CartTotal) {
                        form.elements.CartTotal.value = Number(data.total).toFixed(2);
                    }
                    if (notice) {
                        notice.remove();
                        notice = null;
                    }
                    if (!data.deliverable) {
                        notice = document.createElement('p');
                        notice.className = 'checkout-delivery-country__notice';
                        notice.setAttribute('role', 'status');
                        notice.textContent = message;
                        field.insertAdjacentElement('afterend', notice);
                    }
                    document.dispatchEvent(new CustomEvent('checkout:delivery-country', { detail: data }));
                })
                .catch(function () {
                    // The order is checked again when it is placed.
                    last = null;
                });
        };

        form.addEventListener('change', function (e) {
            if (['BillingCountry', 'ShippingCountry', 'SeparateShipping'].indexOf(e.target.name) !== -1) {
                update();
            }
        });
    }

    function start() {
        document.querySelectorAll('form[data-checkout-delivery-country]').forEach(init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
