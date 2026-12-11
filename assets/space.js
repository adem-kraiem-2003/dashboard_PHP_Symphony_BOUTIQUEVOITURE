/*
 * Entry point for the back office: side navigation, panels, lists and tables.
 */
import './styles/space.css';
import './styles/stitch-admin.css';

/*
 * A form with data-confirm asks its question before it is sent.
 * Without JavaScript the form is simply sent.
 */
document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-confirm]');
    if (form && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
    }
});
