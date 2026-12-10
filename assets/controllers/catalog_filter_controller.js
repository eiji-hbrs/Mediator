import { Controller } from '@hotwired/stimulus';

/*
 * Filtre du catalogue par groupe, côté navigateur (aucune requête).
 * Sans JavaScript, toutes les sections s'affichent et les ancres #<groupe> font défiler : les commandes
 * (cible « controls ») sont masquées dans le HTML et ne sont révélées qu'à la connexion du contrôleur.
 * L'état se lit et s'écrit dans l'ancre de l'URL (#lyre…) ; pas d'ancre = toutes les familles.
 * Balisage : sections[data-catalog-filter-target="section" data-group data-count], boutons[data-filter] (aria-pressed),
 * liste déroulante (cible « select »), message d'état (cible « status », aria-live).
 */
export default class extends Controller {
    static targets = ['controls', 'section', 'button', 'select', 'status'];

    connect() {
        this.controlsTargets.forEach((element) => {
            element.hidden = false;
        });
        this.fromHash();
    }

    // Clic sur un bouton.
    select(event) {
        this.#apply(event.currentTarget.dataset.filter, true);
    }

    // Changement de la liste déroulante.
    choose(event) {
        this.#apply(event.currentTarget.value, true);
    }

    // Chargement de la page ou changement d'ancre (liens des menus de l'en-tête).
    fromHash() {
        const groupe = decodeURIComponent(window.location.hash.slice(1));
        const connu = this.sectionTargets.some((section) => section.dataset.group === groupe);
        this.#apply(connu ? groupe : 'all', false);
    }

    #apply(filtre, ecrireAncre) {
        let total = 0;
        this.sectionTargets.forEach((section) => {
            const visible = filtre === 'all' || section.dataset.group === filtre;
            section.hidden = !visible;
            if (visible) {
                total += Number(section.dataset.count);
            }
        });

        this.buttonTargets.forEach((bouton) => {
            bouton.setAttribute('aria-pressed', bouton.dataset.filter === filtre ? 'true' : 'false');
        });
        this.selectTargets.forEach((liste) => {
            liste.value = filtre;
        });
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = `${total} instrument${total > 1 ? 's' : ''}`;
        }

        if (ecrireAncre) {
            const url = filtre === 'all'
                ? `${window.location.pathname}${window.location.search}`
                : `#${filtre}`;
            window.history.replaceState(null, '', url);
        }
    }
}
