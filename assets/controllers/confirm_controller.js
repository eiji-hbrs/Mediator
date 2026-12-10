import { Controller } from '@hotwired/stimulus';

/*
 * Demande de confirmation avant l'envoi d'un formulaire (remplace le confirm() inline).
 * Balisage : <form data-controller="confirm" data-confirm-message-value="Message" data-action="submit->confirm#ask">.
 */
export default class extends Controller {
    static values = { message: String };

    ask(event) {
        if (!window.confirm(this.messageValue)) {
            event.preventDefault();
        }
    }
}
