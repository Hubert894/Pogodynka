import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['row', 'empty', 'dialog', 'stationName', 'search', 'deleteForm', 'token'];

    askToDelete(event) {
        const button = event.currentTarget;
        this.deleteFormTarget.action = button.dataset.url;
        this.tokenTarget.value = button.dataset.token;
        this.stationNameTarget.textContent = button.closest('tr').cells[0].textContent;
        this.dialogTarget.showModal();
    }

    cancel() {
        this.dialogTarget.close();
    }

    filter() {
        const query = this.searchTarget.value.trim().toLocaleLowerCase('pl');
        for (const row of this.rowTargets) {
            const values = Array.from(row.cells).slice(0, 3);
            row.hidden = !values.some(cell => cell.textContent.toLocaleLowerCase('pl').includes(query));
        }
        this.emptyTarget.hidden = this.rowTargets.some(row => !row.hidden);
        this.emptyTarget.firstElementChild.textContent = this.rowTargets.length > 0 && this.emptyTarget.hidden
            ? 'Brak pasujących stacji.'
            : 'Brak stacji.';
    }
}
