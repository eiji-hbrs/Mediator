/*
 * Point d'entrée JavaScript du back-office EasyAdmin (déclaré par DashboardController::configureAssets()).
 * Seulement Stimulus et ses contrôleurs (ex. `confirm`) : surtout pas le CSS Tailwind de app.js,
 * dont le « preflight » casserait la mise en page d'EasyAdmin, qui garde son thème.
 */
import './stimulus_bootstrap.js';
