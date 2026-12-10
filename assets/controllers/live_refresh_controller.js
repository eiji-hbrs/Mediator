import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/*
 * Rafraîchit le composant Live porté par le même élément quand la page est réaffichée depuis
 * l'historique (bouton « Précédent » / « Suivant ») : le navigateur ressert alors la page telle
 * qu'elle était (cache « back/forward » en mémoire ou cache HTTP), sans requête au serveur, et un
 * compteur de panier ou un panier modifié entre-temps sur une autre page s'afficherait périmé.
 * À placer avant « live » : {{ attributes.defaults(stimulus_controller('live-refresh')) }}.
 */
const dejaRafraichis = new WeakSet();

export default class extends Controller {
    connect() {
        this.onPageShow = (event) => {
            if (event.persisted) {
                this.refresh();
            }
        };
        window.addEventListener('pageshow', this.onPageShow);

        // Page rechargée depuis le cache HTTP lors d'une navigation dans l'historique.
        const navigation = performance.getEntriesByType?.('navigation')[0];
        if ('back_forward' === navigation?.type && !dejaRafraichis.has(this.element)) {
            dejaRafraichis.add(this.element);
            this.refresh();
        }
    }

    disconnect() {
        window.removeEventListener('pageshow', this.onPageShow);
    }

    async refresh() {
        try {
            const component = await getComponent(this.element);
            await component.render();
        } catch {
            // Composant absent ou requête échouée : l'affichage courant est conservé.
        }
    }
}
