// Tous les textes de l'interface (français). Pour ajouter le malgache : dupliquer ce fichier en mg.js.
export const t = {
  brand: 'TanaBus',
  skip: 'Aller au contenu',
  nav: { lines: 'Lignes', nearby: 'Près de moi', route: 'Itinéraire', favorites: 'Favoris', account: 'Compte', main: 'Navigation principale', login: 'Se connecter' },
  home: {
    title: 'Où allez-vous ?', from: 'Départ', to: 'Arrivée', toPlaceholder: 'Où allez-vous ?', fromPlaceholder: 'Arrêt ou quartier',
    myPosition: 'Ma position', pickOnMap: 'Choisir sur la carte', swap: 'Inverser départ et arrivée', search: 'Chercher un itinéraire',
    popular: 'Stations les plus desservies', recents: 'Trajets récents', suggestions: 'Suggestions', noSuggestion: 'Aucune station trouvée',
    pickHint: (field) => `Touchez la carte pour choisir ${field === 'from' ? 'le départ' : "l'arrivée"}`,
    pickedPoint: 'Point choisi sur la carte', results: (n) => `${n} itinéraire${n > 1 ? 's' : ''}`, fastest: 'LE PLUS RAPIDE',
    estimate: "Durées estimées : il n'existe pas d'horaires réels.", back: 'Retour aux résultats', details: 'Détail du trajet',
    favorite: 'Ajouter aux favoris', favoriteDone: 'Ajouté aux favoris', favoriteLogin: 'Connectez-vous pour enregistrer un favori', favoriteStations: 'Les favoris fonctionnent entre deux stations.', copyFail: 'Copie impossible',
    share: 'Copier le lien', copied: 'Lien copié', needBoth: 'Choisissez un départ et une arrivée.',
    none: 'Aucun itinéraire trouvé', noneText: (n) => `Aucune solution avec ${n} bus maximum. Les données du réseau sont incomplètes.`, tryMore: 'Essayer avec 4 bus',
    searching: 'Recherche des itinéraires…', showMap: 'Voir sur la carte',
  },
  leg: {
    walk: (min, m, to) => `Marcher ${min} min (${m}) vers ${to}`, board: 'Monter', at: 'à', wait: (min) => `attente estimée ${min} min`,
    direction: 'Direction', stops: (n) => `${n} arrêt${n > 1 ? 's' : ''}`, showStops: (n) => `${n} arrêt${n > 1 ? 's' : ''} · afficher la liste`, alight: (name) => `Descendre à ${name}`,
    arrive: 'Arrivée', transfers: (n) => n === 0 ? 'Sans correspondance' : `${n} correspondance${n > 1 ? 's' : ''}`, walk_: (m) => `marche ${m}`,
  },
  lines: {
    title: 'Lignes', search: 'Rechercher une ligne', searchLabel: 'Rechercher une ligne, un terminus ou un exploitant', others: 'Autres', empty: 'Aucune ligne ne correspond', emptyText: 'Essayez un autre numéro ou un autre nom.',
    stops: (n) => `${n} arrêt${n > 1 ? 's' : ''}`, count: (n) => `${n} ligne${n > 1 ? 's' : ''}`, forward: 'Aller', backward: 'Retour', unknown: 'Sens unique',
  },
  line: {
    operator: 'Exploitant', length: 'Longueur', stops: 'Arrêts', directions: 'Sens de la ligne', startFrom: 'Partir de cet arrêt', goTo: 'Aller à cet arrêt',
    notFound: 'Ligne introuvable', backToLines: 'Toutes les lignes', stopsTitle: (n) => `${n} arrêts`,
  },
  nearby: {
    title: 'Près de moi', intro: 'Trouvez les arrêts autour de vous.', locate: 'Utiliser ma position', locating: 'Localisation en cours…', radius: 'Rayon', depart: "Partir d'ici", arrive: 'Aller ici',
    none: 'Aucun arrêt à proximité', noneText: 'Essayez un rayon plus grand.', distance: (m) => `${m} à pied`,
    denied: "L'accès à la position est refusé. Autorisez-le dans votre navigateur, ou choisissez un point sur la carte.", unavailable: 'Position indisponible pour le moment.', timeout: 'La localisation a pris trop de temps.', unsupported: "Votre navigateur ne sait pas vous localiser.",
    tapMap: 'Ou touchez la carte pour choisir un endroit',
  },
  fav: {
    title: 'Favoris', recents: 'Trajets récents', emptyFav: 'Aucun favori', emptyFavText: "Cherchez un itinéraire puis touchez l'étoile pour le retrouver ici.", emptyRecents: 'Aucun trajet récent',
    loginTitle: 'Connectez-vous pour retrouver vos trajets', loginText: 'Vos favoris et vos trajets récents sont enregistrés dans votre compte.', open: 'Rechercher', remove: 'Supprimer', clear: 'Tout effacer', removed: 'Supprimé', cleared: 'Historique effacé', confirmClear: "Effacer tout l'historique ?",
  },
  account: {
    title: 'Compte', login: 'Connexion', register: 'Inscription', email: 'Adresse email', password: 'Mot de passe', name: 'Nom', newPassword: 'Nouveau mot de passe', currentPassword: 'Mot de passe actuel',
    minPassword: '8 caractères minimum', loginBtn: 'Se connecter', registerBtn: 'Créer mon compte', logout: 'Se déconnecter', profile: 'Mes informations', saveProfile: 'Enregistrer', emailNeedsPassword: "Pour changer d'adresse email, saisissez votre mot de passe actuel.",
    changePassword: 'Changer le mot de passe', savePassword: 'Changer le mot de passe', danger: 'Supprimer mon compte', dangerText: 'Cette action est définitive : vos favoris et votre historique seront effacés.', confirmDelete: 'Supprimer définitivement', cancel: 'Annuler',
    welcome: (name) => `Bonjour ${name}`, loggedOut: 'Vous êtes déconnecté', saved: 'Modifications enregistrées', passwordChanged: 'Mot de passe modifié', deleted: 'Compte supprimé', created: 'Compte créé, bienvenue !',
  },
  errors: {
    network: 'Impossible de joindre le serveur. Vérifiez que XAMPP (Apache et MySQL) est lancé.', generic: 'Une erreur est survenue. Réessayez.', retry: 'Réessayer', notFound: 'Introuvable', loading: 'Chargement…',
    bad_credentials: 'Email ou mot de passe incorrect.', too_many_attempts: 'Trop de tentatives. Réessayez dans quelques minutes.', email_taken: 'Un compte existe déjà avec cet email.', bad_password: 'Mot de passe actuel incorrect.',
    unauthenticated: 'Connexion requise.', same_station: "Le départ et l'arrivée sont identiques.", no_station_nearby: 'Aucun arrêt à moins de 800 m de ce point.', favorites_limit: 'Limite de favoris atteinte.',
  },
  settings: {
    title: 'Paramètres', link: "Paramètres d'affichage", intro: "Choisissez l'apparence de TanaBus. Le choix est enregistré sur cet appareil.", legend: 'Thème', auto: 'Automatique', autoText: 'Suit le réglage clair ou sombre de votre appareil.',
    dark: 'Sombre', light: 'Clair', applied: (n) => `Thème « ${n} » appliqué`, nav: 'Paramètres',
  },
  fmt: { min: 'min', unauth: 'Non connecté' },
};
