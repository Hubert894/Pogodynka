import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'suggest'];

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
                const url = new URL(this.inputTarget.form.action);
                url.searchParams.set('location', item.id);
                window.location.assign(url);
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
