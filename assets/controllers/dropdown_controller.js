import { Controller } from '@hotwired/stimulus';

/*
 * Menu déroulant accessible (menus Instruments / Maisons, menu mobile).
 * Balisage : <div data-controller="dropdown"> bouton[data-dropdown-target="trigger"] + menu[data-dropdown-target="menu" hidden].
 * Échap et clic extérieur ferment le menu ; aria-expanded suit l'état.
 */
export default class extends Controller {
    static targets = ['trigger', 'menu'];

    toggle(event) {
        event.preventDefault();
        if (this.menuTarget.hidden) {
            this.#open();
        } else {
            this.#close();
        }
    }

    // Échap : ferme et rend le focus au bouton (seulement si le menu était ouvert).
    escape() {
        if (!this.menuTarget.hidden) {
            this.#close();
            this.triggerTarget.focus();
        }
    }

    // Clic hors du composant : ferme sans déplacer le focus.
    clickOutside(event) {
        if (!this.menuTarget.hidden && !this.element.contains(event.target)) {
            this.#close();
        }
    }

    // Le focus quitte le composant (navigation au clavier) : ferme.
    focusOutside(event) {
        if (!this.menuTarget.hidden && !this.element.contains(event.target)) {
            this.#close();
        }
    }

    #open() {
        this.menuTarget.hidden = false;
        this.triggerTarget.setAttribute('aria-expanded', 'true');
    }

    #close() {
        this.menuTarget.hidden = true;
        this.triggerTarget.setAttribute('aria-expanded', 'false');
    }
}
