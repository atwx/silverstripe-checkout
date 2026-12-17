/**
 * Withdrawal in the CMS (Withdrawal.item_cancellation): before saving, ask
 * for confirmation when every item of the order is to be cancelled completely
 * although the customer named single items ("Affected items").
 */
(function ($) {
    $.entwine('ss', function ($) {
        function needsConfirmation(form) {
            var grid = form.find('.withdrawal-cancellation[data-named-items]');
            if (!grid.length) {
                return false;
            }
            var inputs = grid.find('input[name$="[CancelledQuantity]"]');
            if (!inputs.length) {
                return false;
            }
            var all = true;
            inputs.each(function () {
                var max = parseInt(this.getAttribute('max'), 10);
                if (parseInt(this.value, 10) !== max) {
                    all = false;
                }
            });
            return all ? grid.data('confirm') : false;
        }

        $('.cms-edit-form .btn-toolbar button.action[name="action_doSave"]').entwine({
            onclick: function (e) {
                var message = needsConfirmation(this.closest('form'));
                if (message && !window.confirm(message)) {
                    e.preventDefault();
                    return false;
                }
                return this._super(e);
            }
        });

        // Enter in a quantity field would submit without the question: save via the button instead.
        $('.withdrawal-cancellation input[name$="[CancelledQuantity]"]').entwine({
            onkeydown: function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    this.closest('form').find('.btn-toolbar button.action[name="action_doSave"]').trigger('click');
                    return false;
                }
                return this._super(e);
            }
        });
    });
}(jQuery));
