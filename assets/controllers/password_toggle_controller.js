import { Controller } from '@hotwired/stimulus';

/*
 * Bouton « afficher / masquer le mot de passe ».
 * Balisage : <div data-controller="password-toggle"> input[data-password-toggle-target="input"]
 * + bouton[data-password-toggle-target="button" data-action="password-toggle#toggle" aria-pressed="false">
 * contenant [data-password-toggle-target="icon"].
 */
export default class extends Controller {
    static targets = ['input', 'button', 'icon'];
    // Libellés traduits fournis par le serveur (aucun texte français en dur ici).
    static values = { showLabel: String, hideLabel: String };

    toggle() {
        const visible = this.inputTarget.type === 'password';
        this.inputTarget.type = visible ? 'text' : 'password';
        this.buttonTarget.setAttribute('aria-pressed', visible ? 'true' : 'false');
        this.buttonTarget.setAttribute('aria-label', visible ? this.hideLabelValue : this.showLabelValue);
        if (this.hasIconTarget) {
            this.iconTarget.textContent = visible ? 'visibility_off' : 'visibility';
        }
    }
}
