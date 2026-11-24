/*
 * Entry point of the listing pages (catalogue and one listing).
 */
import './styles/listings.css';
import './styles/catalogue.css';
import './search.js';

/*
 * Gallery of a listing: a click on a thumbnail shows that photo as the main one.
 * Without JavaScript the thumbnails are plain links to the full-size photos.
 */
const gallery = document.querySelector('[data-gallery]');
if (gallery) {
    const main = gallery.querySelector('[data-gallery-main]');
    const thumbs = [...gallery.querySelectorAll('[data-gallery-thumb]')];

    thumbs.forEach((thumb) => {
        thumb.addEventListener('click', (event) => {
            event.preventDefault();
            main.src = thumb.href;
            thumbs.forEach((other) => other.removeAttribute('aria-current'));
            thumb.setAttribute('aria-current', 'true');
        });
    });
}
