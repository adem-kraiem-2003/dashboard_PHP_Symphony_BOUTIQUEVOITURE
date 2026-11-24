/*
 * Entry point of the publish-a-listing page.
 * - brand and model: choosing a brand hides the models of the other brands, choosing a model fills in its brand;
 * - photos: a preview of the chosen files in this browser (the server checks and stores them when the form is sent).
 * Without JavaScript every model stays listed, grouped by brand.
 */
import './styles/publish.css';

const brand = document.querySelector('[data-brand-select]');
const model = document.querySelector('[data-model-select]');

if (brand && model) {
    const options = [...model.querySelectorAll('option[data-brand]')];
    const groups = [...model.querySelectorAll('optgroup')];

    function showModelsOf(slug) {
        options.forEach((option) => {
            const visible = slug === '' || option.dataset.brand === slug;
            option.hidden = !visible;
            option.disabled = !visible;
        });
        groups.forEach((group) => {
            const visible = [...group.querySelectorAll('option')].some((option) => !option.hidden);
            group.hidden = !visible;
            group.disabled = !visible;
        });
        // A model of another brand cannot stay selected.
        if (model.selectedOptions[0]?.disabled) {
            model.value = '';
        }
    }

    brand.addEventListener('change', () => showModelsOf(brand.value));
    model.addEventListener('change', () => {
        const slug = model.selectedOptions[0]?.dataset.brand;
        if (slug) {
            brand.value = slug;
            showModelsOf(slug);
        }
    });

    // After an error the form comes back with its model chosen: show its brand too.
    brand.value = model.selectedOptions[0]?.dataset.brand ?? brand.value;
    showModelsOf(brand.value);
}

const zone = document.querySelector('[data-dropzone]');
const input = document.querySelector('[data-photo-input]');
const grid = document.querySelector('[data-photo-grid]');
const count = document.querySelector('[data-photo-count]');

if (zone && input && grid && count) {
    let previews = [];

    function showPhotos() {
        // Free the memory of the previous previews.
        previews.forEach((url) => URL.revokeObjectURL(url));
        previews = [];
        grid.replaceChildren();

        const photos = [...input.files].filter((file) => file.type.startsWith('image/'));
        count.hidden = photos.length === 0;
        count.textContent = photos.length === 1 ? count.dataset.one : `${photos.length} ${count.dataset.many}`;

        photos.forEach((file, index) => {
            const url = URL.createObjectURL(file);
            previews.push(url);

            const item = document.createElement('li');
            item.className = 'photo';

            const image = document.createElement('img');
            image.src = url;
            image.alt = '';
            image.width = 320;
            image.height = 240;
            item.append(image);

            // The first photo is the main one (unless the listing being edited already has photos).
            if (index === 0 && !('hasPhotos' in grid.dataset)) {
                const badge = document.createElement('span');
                badge.className = 'badge photo__main';
                badge.textContent = grid.dataset.mainLabel;
                item.append(badge);
            }

            grid.append(item);
        });
    }

    input.addEventListener('change', showPhotos);
    ['dragenter', 'dragover'].forEach((name) => zone.addEventListener(name, () => zone.classList.add('is-dragover')));
    ['dragleave', 'drop'].forEach((name) => zone.addEventListener(name, () => zone.classList.remove('is-dragover')));
}
