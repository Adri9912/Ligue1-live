# Ligue 1 Live V3 — Système visuel « Éditorial Français »

## Direction visuelle

Interface éditoriale sportive biculturelle **Jour / Nuit** (inspirée presse sport française × Nike × Apple Sports) appliquée via [src/editorial.css](src/editorial.css).

## Palette

- **Mode Jour** : fond papier `#f4f3ef`, surfaces `#ffffff`, surfaces douces `#eceae3`, encre `#0d1520`, texte secondaire `#525f71`, bordures `#dcdad0`, accent bleu royal `#0047ff`.
- **Mode Nuit** : fond ardoise nuit `#080d16`, surfaces `#0f1624`, surfaces élevées `#162033`, encre `#f4f7fb`, texte secondaire `#9cb0c9`, bordures `#223049`, accent `#2563eb` (boutons) et `#60a5fa` (liens/texte).
- **Mode automatique** : Jour de 8 h à 18 h, Nuit le reste du temps (`themeAt()`), avec bascule instantanée de la balise `<meta name="theme-color">` (`#f4f3ef` / `#080d16`).

## Typographie auto-hébergée (`public/fonts/`, SIL OFL 1.1)

Toutes les polices sont servies localement en WOFF2 (`default-src 'self'`) avec sous-ensembles `latin` et `latin-ext` :
- **UI & texte** : `Plus Jakarta Sans` (400–800)
- **Titres sportifs** : `Barlow Condensed` (700, 800)
- **Accent éditorial** : `Instrument Serif` (400 normal & italique)
- **Horaires, dates & raccourcis** : `JetBrains Mono` (500–700)
- **Plancher de lisibilité** : aucune étiquette ou mention lisible sous `12 px` ; `font-variant-numeric: tabular-nums` sur tous les scores, horaires et classements.

## Assets stade (`public/images/`)

- `stadium-daylight.webp` (tribune ensoleillée, affichée en mode Jour)
- `stadium-night.webp` (stade nocturne éclairé, affiché en mode Nuit)

## Ergonomie & Mobile (`mobile-native` + `emil-design-eng`)

- Suppression de l'intro bloquante de 4 s et de la modale de connexion à l'ouverture ; accès compte permanent et non bloquant dans le bandeau et le bloc *Mon équipe*.
- Accueil hiérarchisé : Hero + Cartouche du direct/prochain rendez-vous à gauche, Classement Top 8 à droite dès le premier écran, programme de la journée juste en dessous, puis *Mon équipe* et *Brèves Maxifoot* en pied de page.
- Support tactile natif : `viewport-fit=cover`, zones sûres `env(safe-area-inset-*)`, `-webkit-tap-highlight-color: transparent`, `touch-action: manipulation`, `:hover` restreints à `(hover: hover) and (pointer: fine)`, champs `>= 16px` sur pointeur tactile, retour tactile `:active { transform: scale(0.97) }` en `140 ms` `ease-out`, respect de `prefers-reduced-motion`.
