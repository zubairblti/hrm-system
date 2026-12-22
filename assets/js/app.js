document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.passwordToggle);

        if (!input) return;

        const showPassword = input.type === 'password';
        input.type = showPassword ? 'text' : 'password';
        button.classList.toggle('is-visible', showPassword);
        button.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
        button.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
        input.focus({ preventScroll: true });
    });
});

(() => {
    const loader = document.getElementById('pageLoader');
    if (!loader) return;
    let hideTimer = null;

    const showLoader = () => {
        window.clearTimeout(hideTimer);
        loader.classList.add('is-visible');
        loader.setAttribute('aria-hidden', 'false');
        hideTimer = window.setTimeout(hideLoader, 15000);
    };

    const hideLoader = () => {
        window.clearTimeout(hideTimer);
        loader.classList.remove('is-visible');
        loader.setAttribute('aria-hidden', 'true');
    };

    hideLoader();
    window.addEventListener('pageshow', hideLoader);
    window.addEventListener('pagehide', hideLoader);
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || !(form instanceof HTMLFormElement)) return;
        if (form.dataset.noLoader === '1' || form.target === '_blank') return;
        showLoader();
    });
    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link || event.defaultPrevented || link.target === '_blank' || link.hasAttribute('download')) return;
        const href = link.getAttribute('href') || '';
        if (href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:') || link.dataset.bsToggle) return;
        if (/[?&](download|export)(?:=|&|$)/i.test(href)
            || /\.(xlsx|xls|csv|pdf)(?:[?#]|$)/i.test(href)
            || link.dataset.noLoader === '1') {
            return;
        }
        showLoader();
    });
})();

if (window.Swal) {
    window.alert = (message) => {
        window.Swal.fire({
            icon: 'info',
            title: 'Notice',
            text: String(message),
            confirmButtonText: 'OK',
            confirmButtonColor: '#3157d5'
        });
    };

    document.querySelectorAll('.alert').forEach((alertBox, index) => {
        const message = alertBox.textContent.replace(/\s+/g, ' ').trim();
        if (!message) return;

        let icon = 'info';
        let title = 'Information';

        if (alertBox.classList.contains('alert-success')) {
            icon = 'success';
            title = 'Success';
        } else if (alertBox.classList.contains('alert-danger')) {
            icon = 'error';
            title = 'Please check';
        }

        alertBox.remove();

        window.setTimeout(() => {
            window.Swal.fire({
                icon,
                title,
                text: message,
                confirmButtonText: 'OK',
                confirmButtonColor: '#3157d5'
            });
        }, index * 150);
    });

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === '1') return;

            event.preventDefault();
            window.Swal.fire({
                icon: 'warning',
                title: 'Are you sure?',
                text: form.dataset.confirm,
                showCancelButton: true,
                confirmButtonText: 'Yes, continue',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#b42318',
                cancelButtonColor: '#667085',
                reverseButtons: true
            }).then((result) => {
                if (!result.isConfirmed) return;
                form.dataset.confirmed = '1';
                form.requestSubmit();
            });
        });
    });
}
