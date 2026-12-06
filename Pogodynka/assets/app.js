import { startStimulusApp } from '@symfony/stimulus-bundle';

startStimulusApp();

document.addEventListener('input', (event) => {
    const search = event.target;
    if (!(search instanceof HTMLInputElement) || !search.hasAttribute('data-forecast-search')) {
        return;
    }

    const query = search.value.trim().toLocaleLowerCase();
    const rows = document.querySelectorAll('[data-forecast-row]');
    let visibleRows = 0;

    rows.forEach((row) => {
        row.hidden = !row.textContent.toLocaleLowerCase().includes(query);
        if (!row.hidden) {
            visibleRows++;
        }
    });

    const emptyRow = document.querySelector('[data-forecast-empty]');
    if (emptyRow) {
        emptyRow.hidden = visibleRows > 0;
        emptyRow.firstElementChild.textContent = rows.length > 0 && visibleRows === 0
            ? 'Brak pasujących prognoz.'
            : 'Brak prognoz.';
    }
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form instanceof HTMLFormElement && form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
    }
});
