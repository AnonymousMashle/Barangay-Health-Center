/* ============================================================
   File: assets/js/app.js
   Small helpers for every page:
   1. Success messages fade away by themselves.
   2. "Are you sure?" dialog for elements with data-confirm.
   3. Submit buttons show a loading spinner (stops double-clicking).
   ============================================================ */

document.addEventListener('DOMContentLoaded', function () {

    // 1. Auto-close success/info messages after 5 seconds
    document.querySelectorAll('.alert-auto-dismiss').forEach(function (alertBox) {
        setTimeout(function () {
            bootstrap.Alert.getOrCreateInstance(alertBox).close();
        }, 5000);
    });

    // 2. Confirmation dialog.
    //    Example: <button class="btn btn-danger" data-confirm="Deactivate this resident?">Deactivate</button>
    var modalElement = document.getElementById('confirmModal');
    var pendingElement = null;

    if (modalElement) {
        var confirmModal = new bootstrap.Modal(modalElement);

        document.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-confirm]');
            if (!trigger) {
                return;
            }
            event.preventDefault();                       // stop the action for now
            pendingElement = trigger;
            document.getElementById('confirmModalBody').textContent = trigger.getAttribute('data-confirm');
            confirmModal.show();
        });

        document.getElementById('confirmModalYes').addEventListener('click', function () {
            if (!pendingElement) {
                return;
            }
            var element = pendingElement;
            pendingElement = null;
            confirmModal.hide();

            if (element.tagName === 'A') {
                window.location.href = element.href;      // a link: go there
            } else if (element.form) {
                element.form.requestSubmit(element);      // a button: submit its form
            }
        });
    }

    // 3. Loading spinner on submit buttons.
    //    Add data-no-loading to a button if you do not want this.
    document.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var button = event.submitter;
            if (!button || button.hasAttribute('data-no-loading')) {
                return;
            }
            // Wait one tick so the button's own name/value is still sent with the form
            setTimeout(function () {
                button.dataset.originalHtml = button.innerHTML;
                button.disabled = true;
                button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Please wait...';
            }, 0);
        });
    });

    // 4. Print button: <button type="button" data-print>Print</button>
    document.querySelectorAll('[data-print]').forEach(function (button) {
        button.addEventListener('click', function () {
            window.print();
        });
    });

    // If the user presses the browser Back button, put the buttons back to normal
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) {
            return;
        }
        document.querySelectorAll('button[data-original-html]').forEach(function (button) {
            button.innerHTML = button.dataset.originalHtml;
            button.disabled = false;
        });
    });
});
