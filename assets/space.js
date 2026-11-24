/*
 * Entry point of the member's pages and of the back office (side navigation, panels, lists, tables).
 * listings.css provides the grid and cards of the favourites page.
 */
import './styles/listings.css';
import './styles/space.css';

/*
 * A form with data-confirm asks its question before it is sent (delete a draft, mark a listing sold).
 * Without JavaScript the form is simply sent.
 */
document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-confirm]');
    if (form && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
    }
});
