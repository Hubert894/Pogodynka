import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = [
        'input', 'suggest', 'cityName', 'forecastGrid', 'hours', 'daily', 'toggle',
        'status', 'hero', 'dateLabel', 'temp', 'cond', 'feels', 'minmax',
        'hoursEmpty', 'daysList', 'daysListEmpty', 'dailyEmpty', 'conditions',
        'humidity', 'pressure', 'precip', 'conditionsEmpty', 'footerNote',
    ];

    static values = {
        defaultCity: { type: String, default: 'Szczecin' },
    };

    connect() {
        this.timer = null;
        this.onDocumentClick = this.onDocumentClick.bind(this);
        document.addEventListener('click', this.onDocumentClick);
        this.loadForecast({ q: this.defaultCityValue });
    }

    disconnect() {
        document.removeEventListener('click', this.onDocumentClick);
        clearTimeout(this.timer);
    }

    preventSubmit(event) {
        event.preventDefault();
    }

    onInput() {
        clearTimeout(this.timer);
        const q = this.inputTarget.value.trim();

        if (q.length < 1) {
            this.hideSuggest();
            return;
        }

        this.timer = setTimeout(() => this.searchLocations(q), 200);
    }

    onDocumentClick(event) {
        const form = this.element.querySelector('[data-search]');
        if (form && !form.contains(event.target)) {
            this.hideSuggest();
        }
    }

    onToggle(event) {
        const btn = event.target.closest('[data-mode]');
        if (!btn || !this.hasToggleTarget) {
            return;
        }

        const mode = btn.dataset.mode;

        this.toggleTarget.querySelectorAll('.toggle__btn').forEach((el) => {
            el.classList.toggle('toggle__btn--active', el === btn);
        });

        this.forecastGridTarget.dataset.mode = mode;
        this.forecastGridTarget.querySelectorAll('[data-view]').forEach((panel) => {
            panel.hidden = panel.dataset.view !== mode;
        });
    }

    onHourClick(event) {
        const slot = event.target.closest('.hour');
        if (!slot || !this.hasHoursTarget) {
            return;
        }

        this.hoursTarget.querySelectorAll('.hour').forEach((el) => {
            el.classList.toggle('hour--active', el === slot);
        });

        this.applyConditions({
            time: slot.dataset.time,
            humidity: slot.dataset.humidity,
            pressure: slot.dataset.pressure,
            precipProb: slot.dataset.precip,
        });
    }

    onDailyClick(event) {
        const card = event.target.closest('.daily-card');
        if (!card || !this.hasDailyTarget) {
            return;
        }

        this.dailyTarget.querySelectorAll('.daily-card').forEach((el) => {
            el.classList.toggle('daily-card--active', el === card);
        });

        this.applyConditions({
            time: '12:00',
            humidity: card.dataset.humidity,
            pressure: card.dataset.pressure,
            precipProb: card.dataset.precip,
        });
    }

    async searchLocations(q) {
        try {
            const response = await fetch('/api/locations?q=' + encodeURIComponent(q));
            if (!response.ok) {
                this.hideSuggest();
                return;
            }

            this.renderSuggest(await response.json());
        } catch (error) {
            this.hideSuggest();
        }
    }

    renderSuggest(items) {
        this.suggestTarget.innerHTML = '';

        if (!items.length) {
            const li = document.createElement('li');
            li.className = 'search__suggest-empty';
            li.textContent = 'Nie znaleziono miejscowości';
            this.suggestTarget.appendChild(li);
            this.suggestTarget.hidden = false;
            return;
        }

        items.forEach((item) => {
            const li = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'search__suggest-item';
            button.textContent = item.name + (item.country ? ', ' + item.country : '');
            button.addEventListener('click', () => {
                this.cityNameTarget.textContent = item.name;
                this.inputTarget.value = item.name;
                this.hideSuggest();
                this.loadForecast({ location: item.id, q: item.name });
            });
            li.appendChild(button);
            this.suggestTarget.appendChild(li);
        });

        this.suggestTarget.hidden = false;
    }

    hideSuggest() {
        if (!this.hasSuggestTarget) {
            return;
        }

        this.suggestTarget.innerHTML = '';
        this.suggestTarget.hidden = true;
    }

    async loadForecast({ location = null, q = null } = {}) {
        this.setStatus('Ładowanie prognozy…', 'loading');

        const params = new URLSearchParams();
        if (location) {
            params.set('location', String(location));
        } else if (q) {
            params.set('q', q);
        } else {
            this.setStatus('Wybierz miejscowość.', 'error');
            return;
        }

        try {
            const response = await fetch('/api/forecast?' + params.toString());
            if (response.status === 404) {
                this.clearForecast();
                this.setStatus('Brak takiej miejscowości.', 'error');
                return;
            }
            if (!response.ok) {
                this.setStatus('Nie udało się pobrać prognozy.', 'error');
                return;
            }

            const data = await response.json();
            this.renderForecast(data);
            this.setStatus('', null);
        } catch (error) {
            this.setStatus('Błąd połączenia. Spróbuj ponownie.', 'error');
        }
    }

    renderForecast(data) {
        this.cityNameTarget.textContent = data.location?.name ?? '—';
        this.dateLabelTarget.textContent = data.dateLabel ?? '—';

        if (data.current) {
            this.tempTarget.textContent = this.formatTemp(data.current.temperature);
            this.condTarget.textContent = data.current.description || '—';
            this.feelsTarget.textContent = 'Odczuwalna ' + this.formatTemp(data.current.feelsLike);
        } else {
            this.tempTarget.textContent = '–';
            this.condTarget.textContent = 'Brak danych';
            this.feelsTarget.textContent = '–';
        }

        this.minmaxTarget.innerHTML =
            '<span>↓ ' + this.formatTemp(data.min) + '</span>' +
            '<span>↑ ' + this.formatTemp(data.max) + '</span>';

        const hourly = data.hourly || [];
        const firstDay = hourly[0] ? hourly[0].observedAt.slice(0, 10) : null;
        const nearHours = firstDay
            ? hourly.filter((item) => item.observedAt.startsWith(firstDay)).slice(0, 5)
            : hourly.slice(0, 5);

        this.renderHours(nearHours);
        this.renderDaysList(data.daily || []);
        this.renderDaily(data.daily || []);
        this.applyConditions(data.conditions);
        this.footerNoteTarget.textContent = 'Dane z bazy · Czas lokalny';
    }

    renderHours(items) {
        this.hoursTarget.innerHTML = '';
        this.hoursEmptyTarget.hidden = items.length > 0;

        let activeIndex = items.findIndex((item) => item.time === '12:00');
        if (activeIndex < 0) {
            activeIndex = 0;
        }

        items.forEach((item, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'hour' + (index === activeIndex ? ' hour--active' : '');
            button.dataset.time = item.time || '';
            button.dataset.humidity = item.humidity ?? '';
            button.dataset.pressure = item.pressure ?? '';
            button.dataset.precip = item.precipProb ?? '';
            button.innerHTML =
                '<span class="hour__time">' + this.escape(item.time) + '</span>' +
                '<img class="hour__icon" src="' + this.escape(item.icon) + '" alt="">' +
                '<span class="hour__temp">' + this.formatTemp(item.temperature) + '</span>' +
                '<span class="hour__precip"><strong>' + this.escape(String(item.precipProb ?? '–')) + '%</strong> opadów</span>';
            this.hoursTarget.appendChild(button);
        });
    }

    renderDaysList(items) {
        this.daysListTarget.innerHTML = '';
        this.daysListEmptyTarget.hidden = items.length > 0;

        items.forEach((item) => {
            const li = document.createElement('li');
            li.className = 'day';
            li.innerHTML =
                '<span>' + this.escape(item.dayName) + '</span>' +
                '<img class="day__icon" src="' + this.escape(item.icon) + '" alt="">' +
                '<span>' + this.formatTemp(item.min) + ' / ' + this.formatTemp(item.max) + '</span>';
            this.daysListTarget.appendChild(li);
        });
    }

    renderDaily(items) {
        this.dailyTarget.innerHTML = '';
        this.dailyEmptyTarget.hidden = items.length > 0;

        items.forEach((item, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'daily-card' + (index === 0 ? ' daily-card--active' : '');
            button.dataset.humidity = item.humidity ?? '';
            button.dataset.pressure = item.pressure ?? '';
            button.dataset.precip = item.precipProb ?? '';
            button.innerHTML =
                '<span class="daily-card__day">' + this.escape(item.dayName) + '</span>' +
                '<img class="daily-card__icon" src="' + this.escape(item.icon) + '" alt="">' +
                '<span class="daily-card__max">' + this.formatTemp(item.max) + '</span>' +
                '<span class="daily-card__min">min. ' + this.formatTemp(item.min) + '</span>';
            this.dailyTarget.appendChild(button);
        });
    }

    applyConditions(conditions) {
        const humidity = this.readMetric(conditions?.humidity);
        const pressure = this.readMetric(conditions?.pressure);
        const precipProb = this.readMetric(conditions?.precipProb);
        const empty = humidity === null && pressure === null && precipProb === null;

        this.conditionsEmptyTarget.hidden = !empty;
        this.conditionsTarget.hidden = empty;

        if (empty) {
            return;
        }

        this.humidityTarget.textContent = humidity !== null ? humidity + '%' : '–';
        this.pressureTarget.textContent = pressure !== null ? pressure + ' hPa' : '–';
        this.precipTarget.textContent = precipProb !== null ? precipProb + '%' : '–';
    }

    readMetric(value) {
        if (value === null || value === undefined || value === '') {
            return null;
        }

        const number = Number(value);
        return Number.isFinite(number) ? number : null;
    }

    clearForecast() {
        this.tempTarget.textContent = '–';
        this.condTarget.textContent = 'Brak danych';
        this.feelsTarget.textContent = '–';
        this.minmaxTarget.innerHTML = '<span>↓ –</span><span>↑ –</span>';
        this.hoursTarget.innerHTML = '';
        this.daysListTarget.innerHTML = '';
        this.dailyTarget.innerHTML = '';
        this.hoursEmptyTarget.hidden = false;
        this.daysListEmptyTarget.hidden = false;
        this.dailyEmptyTarget.hidden = false;
        this.applyConditions(null);
    }

    setStatus(message, type) {
        if (!this.hasStatusTarget) {
            return;
        }

        if (!message) {
            this.statusTarget.hidden = true;
            this.statusTarget.textContent = '';
            this.statusTarget.className = 'forecast-status';
            this.heroTarget.classList.remove('is-loading');
            return;
        }

        this.statusTarget.hidden = false;
        this.statusTarget.textContent = message;
        this.statusTarget.className = 'forecast-status forecast-status--' + type;
        this.heroTarget.classList.toggle('is-loading', type === 'loading');
    }

    formatTemp(value) {
        if (value === null || value === undefined || value === '') {
            return '–';
        }

        return Math.round(Number(value)) + '°';
    }

    escape(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;');
    }
}
