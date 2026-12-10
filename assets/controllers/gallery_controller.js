import { Controller } from '@hotwired/stimulus';

/*
 * Galerie de la fiche produit : l'image principale change quand on active une vignette.
 * Balisage : <img data-gallery-target="main"> ; boutons[data-gallery-target="thumb" data-action="gallery#show"
 * data-gallery-src-param="<URL>" data-gallery-alt-param="<texte>" aria-pressed] dans un groupe qui relaie
 * keydown->gallery#keydown. Clavier : flèches gauche/droite (et haut/bas), Début, Fin déplacent la sélection ;
 * Entrée et Espace activent un bouton (comportement natif).
 */
export default class extends Controller {
    static targets = ['main', 'thumb'];

    show(event) {
        const { src, alt } = event.params;
        if (this.hasMainTarget && src) {
            this.mainTarget.src = src;
            this.mainTarget.alt = alt ?? '';
        }
        this.thumbTargets.forEach((vignette) => {
            vignette.setAttribute('aria-pressed', vignette === event.currentTarget ? 'true' : 'false');
        });
    }

    keydown(event) {
        const total = this.thumbTargets.length;
        const courant = this.thumbTargets.indexOf(document.activeElement);
        if (total === 0 || courant === -1) {
            return;
        }

        let cible;
        switch (event.key) {
            case 'ArrowRight':
            case 'ArrowDown':
                cible = (courant + 1) % total;
                break;
            case 'ArrowLeft':
            case 'ArrowUp':
                cible = (courant - 1 + total) % total;
                break;
            case 'Home':
                cible = 0;
                break;
            case 'End':
                cible = total - 1;
                break;
            default:
                return;
        }

        event.preventDefault();
        this.thumbTargets[cible].focus();
        this.thumbTargets[cible].click();
    }
}
