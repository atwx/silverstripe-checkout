/**
 * atwx/silverstripe-checkout — cart drawer.
 *
 * Progressive enhancement for the cart forms rendered by the module:
 * - form[data-checkout-add]     "add to cart": posted in the background, then the drawer opens
 * - form[data-checkout-update]  quantity / remove forms in the drawer and on the cart page
 * - [data-checkout-cart-open]   opens the drawer (floating button, $CartLink)
 * Without this script the same forms post normally and redirect back.
 *
 * The drawer markup (Atwx/Checkout/Includes/CartDrawer) is identical for every visitor;
 * its content is fetched from <endpoint>/json, but only if the cart cookie says there is
 * a cart, so visitors without one cause no request and pages stay cacheable.
 *
 * Events on document: "checkout:cart-updated" (detail: cart data).
 * Plain script on purpose (no build step): edit this file directly.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-checkout-cart]');
    var endpoint = root ? root.getAttribute('data-endpoint') : null;
    var cookieName = root ? root.getAttribute('data-cookie') : 'checkout_cart';
    var panel = root ? root.querySelector('[data-checkout-cart-panel]') : null;
    var onCartPage = !!document.querySelector('[data-checkout-cartpage]');
    var lastFocus = null;

    document.documentElement.classList.add('checkout-js');

    function hasCartCookie() {
        return document.cookie.split(';').some(function (part) {
            return part.trim().indexOf(cookieName + '=') === 0;
        });
    }

    function request(url, body) {
        return fetch(url, {
            method: body ? 'POST' : 'GET',
            body: body || undefined,
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        }).then(function (response) {
            return response.json().catch(function () {
                throw new Error('Unexpected response (' + response.status + ')');
            });
        });
    }

    function render(data) {
        document.querySelectorAll('[data-checkout-cart-count]').forEach(function (el) {
            el.textContent = data.count;
            el.hidden = data.count === 0;
        });
        document.querySelectorAll('[data-checkout-cart-floating]').forEach(function (el) {
            el.hidden = data.count === 0;
        });
        document.querySelectorAll('[data-checkout-cart-content]').forEach(function (el) {
            el.innerHTML = data.html;
        });
        showMessage(data.message);
        document.dispatchEvent(new CustomEvent('checkout:cart-updated', {detail: data}));
    }

    function showMessage(message) {
        document.querySelectorAll('[data-checkout-cart-message]').forEach(function (el) {
            el.textContent = message || '';
            el.hidden = !message;
        });
    }

    function open() {
        if (!panel || panel.open || onCartPage) {
            return;
        }
        lastFocus = document.activeElement;
        panel.showModal();
        document.documentElement.classList.add('checkout-cart-open');
    }

    function close() {
        if (panel && panel.open) {
            panel.close();
        }
    }

    function submit(form, openAfter) {
        var button = form.querySelector('[type=submit]');
        form.classList.add('is-loading');
        if (button) {
            button.disabled = true;
        }
        return request(form.action, new FormData(form))
            .then(function (data) {
                render(data);
                if (openAfter && data.added) {
                    open();
                }
            })
            .catch(function () {
                // Fall back to a normal submit, e.g. when the session expired.
                form.removeAttribute('data-checkout-add');
                form.removeAttribute('data-checkout-update');
                form.submit();
            })
            .finally(function () {
                form.classList.remove('is-loading');
                if (button) {
                    button.disabled = false;
                }
            });
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement) || !endpoint && !onCartPage) {
            return;
        }
        if (form.hasAttribute('data-checkout-add')) {
            event.preventDefault();
            submit(form, true);
        } else if (form.hasAttribute('data-checkout-update')) {
            event.preventDefault();
            submit(form, false);
        }
    });

    // Quantity fields in cart lines apply on change (debounced while typing / stepping).
    var timer = null;
    document.addEventListener('input', function (event) {
        var input = event.target;
        if (!input.matches || !input.matches('form[data-checkout-update] input[name=Quantity]')) {
            return;
        }
        clearTimeout(timer);
        timer = setTimeout(function () {
            if (input.value !== '' && input.checkValidity()) {
                input.form.requestSubmit();
            }
        }, 500);
    });

    if (panel) {
        // Any [data-checkout-cart-open] (floating button, $CartLink) opens the drawer.
        document.addEventListener('click', function (event) {
            var opener = event.target.closest && event.target.closest('[data-checkout-cart-open]');
            if (opener && !onCartPage) {
                event.preventDefault();
                open();
            }
        });
        panel.addEventListener('click', function (event) {
            // Clicks on the backdrop hit the dialog element itself.
            if (event.target === panel || event.target.closest('[data-checkout-cart-close]')) {
                close();
            }
        });
        panel.addEventListener('close', function () {
            document.documentElement.classList.remove('checkout-cart-open');
            if (lastFocus && lastFocus.focus) {
                lastFocus.focus();
            }
        });
    }

    function refresh() {
        if (endpoint && hasCartCookie()) {
            request(endpoint + '/json').then(render).catch(function () {});
        }
    }

    refresh();
    // Pages restored from the back/forward cache show a stale cart otherwise.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            refresh();
        }
    });

    window.CheckoutCart = {open: open, close: close, refresh: refresh};
})();
