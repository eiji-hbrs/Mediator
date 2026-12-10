import { Controller } from '@hotwired/stimulus';

/*
 * Dialogues légaux sur l'élément natif <dialog> (focus piégé, Échap géré par le navigateur).
 * Balisage : bouton[data-action="dialog#open" data-dialog-id-param="mentions"] ; <dialog id="dialog-mentions" data-dialog-target="dialog">
 * avec des boutons de fermeture [data-action="dialog#close"]. Le focus retourne au bouton d'ouverture.
 */
export default class extends Controller {
    static targets = ['dialog'];

    #opener = null;

    open(event) {
        const dialog = this.dialogTargets.find((d) => d.id === `dialog-${event.params.id}`);
        if (!dialog) {
            return;
        }
        this.#opener = event.currentTarget;
        dialog.showModal();
    }

    close(event) {
        event.currentTarget.closest('dialog')?.close();
    }

    // Clic sur le fond (hors du contenu) : ferme.
    backdrop(event) {
        if (event.target instanceof HTMLDialogElement) {
            event.target.close();
        }
    }

    // Événement « close » du <dialog> (bouton, Échap ou fond) : rend le focus.
    closed() {
        this.#opener?.focus();
        this.#opener = null;
    }
}
