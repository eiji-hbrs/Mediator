import { Controller } from '@hotwired/stimulus';

/*
 * Filtre du catalogue par groupe, côté navigateur (aucune requête).
 * Sans JavaScript, toutes les sections s'affichent et les ancres #<groupe> font défiler : les commandes
 * (cible « controls ») sont masquées dans le HTML et ne sont révélées qu'à la connexion du contrôleur.
 * L'état se lit et s'écrit dans l'ancre de l'URL (#lyre…) ; pas d'ancre = toutes les familles.
 * Balisage : sections[data-catalog-filter-target="section" data-group data-count], boutons[data-filter] (aria-pressed),
 * liste déroulante (cible « select »), message d'état (cible « status », aria-live) ; valeurs zero/one/other = libellés traduits du compteur.
 */
export default class extends Controller {
    static targets = ['controls', 'section', 'button', 'select', 'status'];
    // Libellés du compteur rendus par le serveur (traduits, pluriels ICU) pour 0, 1 et 2 ; le « 2 » du libellé « autre » est remplacé par le total.
    static values = { zero: String, one: String, other: String };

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

    #label(total) {
        if (total === 0 && this.hasZeroValue) {
            return this.zeroValue;
        }
        if (total === 1 && this.hasOneValue) {
            return this.oneValue;
        }
        return this.hasOtherValue ? this.otherValue.replace(/\b2\b/, String(total)) : String(total);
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
            this.statusTarget.textContent = this.#label(total);
        }

        if (ecrireAncre) {
            const url = filtre === 'all'
                ? `${window.location.pathname}${window.location.search}`
                : `#${filtre}`;
            window.history.replaceState(null, '', url);
        }
    }
}
