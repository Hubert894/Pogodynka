import { startStimulusApp } from '@symfony/stimulus-bundle';

startStimulusApp();

document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches('[data-import-file]')) {
        return;
    }

    const filename = document.querySelector('[data-import-filename]');
    if (filename) {
        filename.textContent = input.files?.[0]?.name || 'Przeciągnij plik Excel lub CSV';
    }
});

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-import-choose]');
    if (button) {
        document.querySelector('[data-import-file]')?.click();
    }
});

document.addEventListener('dragover', (event) => {
    const drop = event.target.closest('[data-import-drop]');
    if (drop) {
        event.preventDefault();
        drop.classList.add('import-drop--active');
    }
});

document.addEventListener('dragleave', (event) => {
    const drop = event.target.closest('[data-import-drop]');
    if (drop && !drop.contains(event.relatedTarget)) {
        drop.classList.remove('import-drop--active');
    }
});

document.addEventListener('drop', (event) => {
    const drop = event.target.closest('[data-import-drop]');
    if (!drop) {
        return;
    }

    event.preventDefault();
    drop.classList.remove('import-drop--active');
    const input = drop.querySelector('[data-import-file]');
    if (input && event.dataTransfer?.files.length) {
        input.files = event.dataTransfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }
});

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-sync-form]')) {
        return;
    }

    event.preventDefault();
    const station = form.elements.namedItem('station');
    const range = form.elements.namedItem('range');
    const status = form.parentElement.querySelector('[data-sync-status]');
    const result = form.parentElement.querySelector('[data-sync-result]');
    const button = form.querySelector('[data-sync-submit]');
    const endpoint = form.dataset.endpoint;
    if (!(station instanceof HTMLSelectElement) || !(range instanceof HTMLSelectElement) || !station.value || !endpoint) {
        return;
    }

    result.hidden = true;
    status.hidden = false;
    status.classList.remove('import-sync__status--error');
    status.textContent = 'Pobieranie zapisanych prognoz…';
    button.disabled = true;

    const params = new URLSearchParams({ station: station.value });
    if (range.value !== 'all') {
        const from = new Date();
        const to = new Date(from);
        to.setDate(to.getDate() + Number(range.value) - 1);
        params.set('from', formatLocalDate(from));
        params.set('to', formatLocalDate(to));
    }

    try {
        const response = await fetch(`${endpoint}?${params.toString()}`, {
            headers: { Accept: 'application/json' },
        });
        const payload = await response.json();
        if (!response.ok) {
            throw new Error(payload.error || 'Nie udało się pobrać prognoz z API.');
        }
        if (!payload.location || !Array.isArray(payload.hourly)) {
            throw new Error('API zwróciło odpowiedź w nieoczekiwanym formacie.');
        }

        renderSyncResult(result, payload);
        status.textContent = payload.hourly.length
            ? `Pobrano ${payload.hourly.length} zapisanych prognoz.`
            : 'API zwróciło poprawną odpowiedź, ale w wybranym zakresie nie ma zapisanych prognoz.';
        result.hidden = false;
    } catch (error) {
        status.classList.add('import-sync__status--error');
        status.textContent = error instanceof Error ? error.message : 'Nie udało się pobrać prognoz z API.';
    } finally {
        button.disabled = false;
    }
});

function formatLocalDate(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function renderSyncResult(container, payload) {
    const heading = container.querySelector('[data-sync-heading]');
    const meta = container.querySelector('[data-sync-meta]');
    const rows = container.querySelector('[data-sync-rows]');
    const stationLabel = payload.station
        ? `${payload.station.name} (${payload.station.code})`
        : payload.location.name;

    heading.textContent = `Prognozy: ${stationLabel}`;
    meta.textContent = `${payload.location.name} · ${payload.hourly.length} zapisanych slotów`;
    rows.replaceChildren();

    if (payload.hourly.length === 0) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = 5;
        cell.textContent = 'Brak prognoz w wybranym zakresie.';
        row.appendChild(cell);
        rows.appendChild(row);
        return;
    }

    payload.hourly.forEach((forecast) => {
        const row = document.createElement('tr');
        const date = new Date(forecast.observedAt);
        const values = [
            Number.isNaN(date.getTime()) ? forecast.observedAt : date.toLocaleString('pl-PL', { dateStyle: 'short', timeStyle: 'short' }),
            Number.isFinite(Number(forecast.temperature)) ? `${Number(forecast.temperature).toLocaleString('pl-PL')} °C` : '—',
            forecast.description || forecast.weatherCode || '—',
            forecast.humidity === null ? '—' : `${forecast.humidity}%`,
            forecast.precipProb === null ? '—' : `${forecast.precipProb}%`,
        ];

        values.forEach((value) => {
            const cell = document.createElement('td');
            cell.textContent = String(value);
            row.appendChild(cell);
        });
        rows.appendChild(row);
    });
}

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
