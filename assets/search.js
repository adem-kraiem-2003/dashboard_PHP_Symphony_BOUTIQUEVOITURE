/*
 * Brand and model selects of the search forms (homepage hero and catalogue):
 * choosing a brand hides the models of the other brands, and choosing a model fills in its brand.
 * Without JavaScript every model stays listed, grouped by brand.
 */
import './styles/search.css';

document.querySelectorAll('form').forEach((form) => {
    const brand = form.querySelector('[data-search-brand]');
    const model = form.querySelector('[data-search-model]');
    if (!brand || !model) {
        return;
    }

    const groups = [...model.querySelectorAll('optgroup[data-brand]')];

    function showModelsOf(slug) {
        groups.forEach((group) => {
            const visible = slug === '' || group.dataset.brand === slug;
            group.hidden = !visible;
            group.disabled = !visible;
        });
        // A model of another brand cannot stay selected.
        if (model.selectedOptions[0]?.parentElement?.disabled) {
            model.value = '';
        }
    }

    brand.addEventListener('change', () => showModelsOf(brand.value));
    model.addEventListener('change', () => {
        const group = model.selectedOptions[0]?.parentElement;
        if (group?.dataset.brand) {
            brand.value = group.dataset.brand;
            showModelsOf(brand.value);
        }
    });

    showModelsOf(brand.value);
});
