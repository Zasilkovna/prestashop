/**
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */

(function () {
    'use strict';

    function validateItemSelection(form) {
        var table = form.querySelector('.packetery-return-items');
        var quantities = form.querySelectorAll('.packetery-return-item-quantity');
        if (!table || quantities.length === 0) {
            return;
        }

        var selected = Array.prototype.some.call(quantities, function (input) {
            return parseInt(input.value, 10) > 0;
        });
        quantities[0].setCustomValidity(selected ? '' : table.getAttribute('data-empty-selection-message'));
    }

    function stepQuantity(button) {
        var input = button.parentNode.querySelector('.packetery-return-item-quantity');
        var value = (parseInt(input.value, 10) || 0) + parseInt(button.getAttribute('data-packetery-step'), 10);
        input.value = Math.min(Math.max(value, parseInt(input.min, 10)), parseInt(input.max, 10));
        input.dispatchEvent(new Event('input', {bubbles: true}));
    }

    // the one-time result message comes from the redirect URL; drop it so a reload does not show it again
    function removeResultFromUrl() {
        var url = new URL(window.location.href);
        if (url.searchParams.has('packetery_return')) {
            url.searchParams.delete('packetery_return');
            window.history.replaceState(null, '', url.toString());
        }
    }

    removeResultFromUrl();

    document.querySelectorAll('form.packetery-return-form').forEach(function (form) {
        form.addEventListener('input', function () {
            validateItemSelection(form);
        });
        form.addEventListener('click', function (event) {
            var button = event.target.closest('[data-packetery-step]');
            if (button) {
                stepQuantity(button);
            }
        });
        form.addEventListener('submit', function (event) {
            validateItemSelection(form);
            form.classList.add('packetery-was-validated');
            if (!form.checkValidity()) {
                event.preventDefault();
                form.reportValidity();
            }
        });
    });
})();
