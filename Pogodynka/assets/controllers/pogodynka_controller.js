import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'suggest', 'cityName', 'forecastGrid', 'hours', 'daily', 'toggle'];

    connect() {
        this.timer = null;
        this.onDocumentClick = this.onDocumentClick.bind(this);
        document.addEventListener('click', this.onDocumentClick);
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
    }

    onDailyClick(event) {
        const card = event.target.closest('.daily-card');
        if (!card || !this.hasDailyTarget) {
            return;
        }

        this.dailyTarget.querySelectorAll('.daily-card').forEach((el) => {
            el.classList.toggle('daily-card--active', el === card);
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
            this.hideSuggest();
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
}
