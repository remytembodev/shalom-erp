# Charte d'interface — Ekenge Pilote

Les mêmes règles s'appliquent au web (`backend/public/css/app.css`) et au mobile (`mobile/src/ui.tsx`).
Les couleurs portent les mêmes valeurs des deux côtés : variables CSS `--nom` sur le web, objet `C` sur le mobile.

## Couleurs

| Rôle | Valeur | Web | Mobile |
|---|---|---|---|
| Bleu nuit (marque, texte) | `#0B1F3A` | `--bleu` | `C.bleu` |
| Or (accent) | `#F28705` | `--or` | `C.or` |
| Fond des pages | `#F4F6F9` | `--fond` | `C.fond` |
| Cartes | `#FFFFFF` | `--carte` | `C.carte` |
| Bordure des champs | `#C3CAD4` | `--champ` | `C.champ` |
| Texte secondaire | `#475467` | `--texte-2` | `C.texte2` |
| Succès / danger / alerte | `#157347` / `#B42318` / `#8A4600` | `--ok` / `--danger` / `--alerte` | `C.ok` / `C.danger` / `C.alerte` |
| Fonds associés | `#E3F4EA` / `#FDECEA` / `#FFF4E5` | `--ok-fond`… | `C.okFond`… |
| Piste des sélecteurs | `#E9EDF2` | `--piste` | `C.piste` |
| Pastille du menu actif | `#FFE6C4` | `--or-pastille` | `C.orPastille` |

Aucune autre couleur en dur dans les écrans (sauf les dégradés de graphiques).

## Boutons

| Variante | Usage | Web | Mobile |
|---|---|---|---|
| **Principal** (orange, texte bleu nuit, liseré `#C96F00`) | L'action principale de l'écran ou du panneau — **un seul visible à la fois** | `.btn`, `.btn.or` | `<Bouton>`, bouton flottant |
| **Secondaire** (blanc, contour) | Annuler, Modifier, Appliquer un filtre, actions sur chaque ligne d'une liste (Approuver, Fait) | `.btn.clair` | `variante="clair"` |
| **Tertiaire** (texte seul) | Action discrète ou répétée en grand nombre | `.btn.tertiaire` | `variante="tertiaire"` |
| **Danger** (blanc, contour rouge) | Supprimer, Rejeter, Se déconnecter | `.btn.danger` | `variante="danger"` |

États, identiques partout :
- **survol / appui** : orange plus foncé (`#E07A00`, puis `#C96F00` à l'appui) ;
- **focus clavier** : contour bleu nuit de 3 px, jamais orange sur un bouton orange ;
- **désactivé** : gris (`#E4E7EC`, texte `#6B7685`), jamais un orange pâle ;
- **chargement** : indicateur dans le bouton, qui bloque le double envoi.

Contrastes vérifiés (WCAG 2.2) : texte bleu nuit sur orange 6,5:1 ; liseré face au blanc 3,6:1 ; le blanc sur orange (2,6:1) est interdit.

## Sélection

| Composant | Usage | Aspect | Web | Mobile |
|---|---|---|---|---|
| **Onglets** | Changer de vue dans une liste (Tous / En retard…) | Texte souligné d'or | `.vues`, `.onglets` | `<Onglets>` |
| **Sélecteur segmenté** | Bascule courte : période, Toutes / Les miennes | Piste grise, pastille blanche | `.segments` | `<Segment>` |
| **Choix** | Option d'un formulaire (priorité, devise…) | Pastille bleu nuit, texte blanc quand choisie | `.choix-segment` | `<Choix>` |
| **Menu actif** | Rubrique en cours | Teinte or | menu latéral | barre d'onglets du bas |

## Formes

- Boutons, champs, sélecteurs, messages : rayon **12**.
- Cartes, indicateurs (KPI) : rayon **16**.
- Badges et pastilles : entièrement arrondis.
- Champ actif : bordure bleu nuit (et halo or sur le web).
- Hauteur minimale des boutons : 44 px sur le web (souris), 52 sur le mobile (doigt).

## Messages et badges

Mêmes couleurs partout : vert = fait / réussi, rouge = retard / erreur, orange = à surveiller, bleu = en cours, gris = neutre.
