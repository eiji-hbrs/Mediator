/*
 * Point d'entrée JavaScript, chargé par importmap('app') dans base.html.twig.
 * Le CSS Tailwind est compilé par `php bin/console tailwind:build` : AssetMapper
 * sert alors le CSS compilé à la place de assets/styles/app.css.
 */
import './stimulus_bootstrap.js';
import './styles/fonts.css';
import './styles/app.css';
