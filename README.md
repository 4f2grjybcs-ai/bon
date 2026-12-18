# Bon Cadeau Generator — plugin WordPress

Génère des **bons cadeaux** à partir de **votre propre visuel**, avec des zones de texte
placées à la souris et remplies **automatiquement** (code unique, numéro, dates)
ou **par vous** (valeur, bénéficiaire, offert par, prestation, message, champs personnalisés).

Chaque bon peut être **téléchargé en PDF** (ou PNG), **imprimé** directement, et
**envoyé par e-mail** avec le PDF en pièce jointe.

## Installation

1. Téléchargez `bon-cadeau.zip` (à la racine de ce dépôt).
2. WordPress → **Extensions → Ajouter → Téléverser une extension** → choisissez le zip → **Activer**.
3. Un menu **Bons cadeaux** apparaît dans l'administration.

Prérequis : PHP 7.4+ avec l'extension **GD + FreeType** (présente chez quasiment tous les hébergeurs).

## Utilisation

### 1. Modèle du bon (à faire une fois)
*Bons cadeaux → Modèle du bon*

- **Choisir le visuel** : votre image (JPG/PNG/WebP), idéalement en haute résolution
  (ex. 2000 px de large pour une impression nette).
- **Ajouter une zone de texte**, puis la **déplacer à la souris** (poignée bleue à droite = largeur,
  flèches du clavier = ajustement fin, Maj+flèche = plus rapide).
- Dans chaque zone, tapez le texte et **insérez des champs** : `{valeur} CHF`, `Offert à {beneficiaire}`,
  `Code : {code}`, `Valable jusqu'au {date_expiration}`…
- Réglez police, taille, couleur, alignement, majuscules.
- **Aperçu final** : montre le rendu exact généré par le serveur.
- Réglages : préfixe du code, durée de validité par défaut, champs personnalisés, texte de l'e-mail.
- Vous pouvez ajouter **votre propre police** (.ttf/.otf) en bas de la page.

### 2. Créer un bon
*Bons cadeaux → Créer un bon*

Remplissez les champs utilisés par votre modèle. Les champs automatiques
(code, numéro, dates) peuvent être laissés vides ou forcés. Indiquez éventuellement
un e-mail pour l'envoyer directement.

### Plusieurs bons en une fois
Champ **Nombre de bons** (ordinateur et téléphone) : par exemple **2** pour deux bons biplace.
Chaque bon a **son propre code** (validé séparément), mais ils sont réunis en un **lot** :
un seul PDF (une page par bon), une seule impression, un seul e-mail (qui liste tous les codes).

### Imprimer sur vos bons déjà imprimés
Bouton **« Imprimer sur mon bon pré-imprimé »** : un PDF avec **uniquement les textes**, à la taille
réelle de votre bon, à imprimer sur un bon vierge mis dans l'imprimante.

Réglage une fois pour toutes dans *Modèle du bon → Impression sur vos bons pré-imprimés* :
1. Mesurez votre bon (largeur × hauteur en mm).
2. Choisissez le papier : le bon lui-même (format personnalisé) ou une feuille A4 (bon en haut à gauche).
3. **Page de test** : imprimez-la sur une feuille normale, posez-la sur un bon à contre-jour,
   et corrigez si besoin avec les décalages (en mm, négatif = vers la gauche / le haut).

À l'impression, choisissez toujours **« Taille réelle » / « 100 % »** (pas « Ajuster à la page »).

### 3. Gérer les bons
*Bons cadeaux → Tous les bons*

Pour chaque bon : **Voir**, **PDF**, **PNG**, **Imprimer**, **E-mail**, **Marquer utilisé**,
**Supprimer**. Recherche par code, filtre valides / utilisés, statut « Expiré » automatique.

### 4. Depuis votre téléphone 📱
Ouvrez **`https://votre-site.fr/bons-cadeaux/`** sur votre téléphone (le lien exact est affiché en haut de
*Bons cadeaux → Tous les bons*). Connectez-vous une fois avec votre compte WordPress, puis :

- **Créer** : remplissez valeur, bénéficiaire… → **Générer le bon**.
- Sur le bon créé : **Partager** (WhatsApp, SMS, Mail… avec le PDF), **Télécharger le PDF**, **Imprimer**,
  **Envoyer par e-mail**, **Marquer comme utilisé**.
- **Mes bons** : retrouver un bon par son code (pratique pour le valider en boutique).

Astuce : dans le navigateur du téléphone, menu **Partager → « Sur l'écran d'accueil »** (iPhone) ou
**⋮ → « Ajouter à l'écran d'accueil »** (Android) pour l'avoir comme une application.

Si l'adresse courte ne marche pas sur votre hébergement, utilisez `https://votre-site.fr/?bc_app=1`.

## Champs disponibles

| Champ | Type | Placeholder |
|---|---|---|
| Code unique | auto | `{code}` |
| Numéro du bon | auto | `{numero}` |
| Date d'émission | auto | `{date_emission}` |
| Date d'expiration | auto (émission + validité) | `{date_expiration}` |
| Valeur (montant **ou texte**, ex. « Massage 1h ») | à remplir | `{valeur}` |
| Bénéficiaire | à remplir | `{beneficiaire}` |
| Offert par | à remplir | `{offert_par}` |
| Prestation / produit | à remplir | `{prestation}` |
| Message personnalisé | à remplir | `{message}` |
| Champs personnalisés | à remplir | `{votre_champ}` |

## Valeur : montant ou texte

Le champ « Valeur » accepte un montant (`50`) ou un texte (`Massage duo 1h`).
Avec une zone `{valeur} CHF` :
- `50` → **CHF 50** (ou **50 CHF**)
- `Massage duo 1h` → **Massage duo 1h** (la devise est retirée automatiquement)

La devise (CHF par défaut) et sa position (avant / après) se règlent dans
*Modèle du bon → Réglages*. Une zone écrite avec un autre symbole (`{valeur} €`, `Fr. {valeur}`…)
affiche automatiquement la devise choisie.

La zone de la valeur réduit sa taille de texte pour tenir sur une ligne
(option « Réduire le texte pour tenir sur une ligne », réglable sur chaque zone).

## Notes techniques

- Les images des bons sont stockées dans `wp-content/uploads/bon-cadeau/vouchers/`
  (noms aléatoires, accès direct bloqué sous Apache) et servies uniquement aux administrateurs.
- L'e-mail utilise `wp_mail()` : si vos e-mails WordPress partent mal, installez un plugin SMTP
  (ex. WP Mail SMTP).
- Droits requis : `manage_options` (modifiable via le filtre `bon_cadeau_capability`).
- Polices incluses : DejaVu Sans / Serif (licence libre, voir `fonts/LICENSE-DejaVu.txt`).
