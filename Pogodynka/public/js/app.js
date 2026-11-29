(() => {
    const root = document.querySelector('[data-pogodynka]');
    if (!root) {
        return;
    }

    const input = root.querySelector('[data-search-input]');
    const suggest = root.querySelector('[data-search-suggest]');
    const cityName = root.querySelector('[data-city-name]');
    const form = root.querySelector('[data-search]');
    const toggle = root.querySelector('[data-forecast-toggle]');
    const forecastGrid = root.querySelector('[data-forecast-grid]');
    const hours = root.querySelector('[data-hours]');
    const daily = root.querySelector('[data-daily]');

    let timer = null;

    form?.addEventListener('submit', (event) => {
        event.preventDefault();
    });

    input?.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();

        if (q.length < 1) {
            hideSuggest();
            return;
        }

        timer = setTimeout(() => searchLocations(q), 200);
    });

    document.addEventListener('click', (event) => {
        if (!form?.contains(event.target)) {
            hideSuggest();
        }
    });

    toggle?.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-mode]');
        if (!btn) {
            return;
        }

        const mode = btn.dataset.mode;

        toggle.querySelectorAll('.toggle__btn').forEach((el) => {
            el.classList.toggle('toggle__btn--active', el === btn);
        });

        forecastGrid.dataset.mode = mode;
        forecastGrid.querySelectorAll('[data-view]').forEach((panel) => {
            panel.hidden = panel.dataset.view !== mode;
        });
    });

    hours?.addEventListener('click', (event) => {
        const slot = event.target.closest('.hour');
        if (!slot) {
            return;
        }

        hours.querySelectorAll('.hour').forEach((el) => {
            el.classList.toggle('hour--active', el === slot);
        });
    });

    daily?.addEventListener('click', (event) => {
        const card = event.target.closest('.daily-card');
        if (!card) {
            return;
        }

        daily.querySelectorAll('.daily-card').forEach((el) => {
            el.classList.toggle('daily-card--active', el === card);
        });
    });

    async function searchLocations(q) {
        try {
            const response = await fetch('/api/locations?q=' + encodeURIComponent(q));
            if (!response.ok) {
                hideSuggest();
                return;
            }

            const items = await response.json();
            renderSuggest(items);
        } catch (error) {
            hideSuggest();
        }
    }

    function renderSuggest(items) {
        suggest.innerHTML = '';

        if (!items.length) {
            hideSuggest();
            return;
        }

        items.forEach((item) => {
            const li = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'search__suggest-item';
            button.textContent = item.name + (item.country ? ', ' + item.country : '');
            button.addEventListener('click', () => {
                cityName.textContent = item.name;
                input.value = item.name;
                hideSuggest();
            });
            li.appendChild(button);
            suggest.appendChild(li);
        });

        suggest.hidden = false;
    }

    function hideSuggest() {
        suggest.innerHTML = '';
        suggest.hidden = true;
    }
})();
