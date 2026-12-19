# CODYNG – AI SALES AGENT · Application Android (Flutter)

> « Votre intelligence commerciale, toujours à vos côtés. »

Application mobile des distributeurs FOREVER LIVING PRODUCTS. Elle consomme l'API
Laravel du dossier `backend/` : **aucune clé d'IA n'est présente dans l'application**,
tous les appels à Claude / OpenAI passent par le serveur.

## Fonctionnalités

| Écran | Ce qu'il fait |
| --- | --- |
| Connexion / inscription | Jeton Sanctum stocké chiffré (Android Keystore), adresse du serveur modifiable (« Serveur ») |
| Accueil | Briefing du jour, actions prioritaires, indicateurs, graphiques (jour / semaine / mois) |
| Prospects | Recherche, filtres (étape, intérêt, à relancer), tri, fiche complète, ajout avec détection de doublons |
| Fiche prospect | Appeler, WhatsApp, relance, vente, changement d'étape, qualification IA (suggestion appliquée seulement si vous le décidez), historique, notes, « ne plus contacter », archivage, effacement |
| Pipeline | Kanban des 9 étapes : appui long sur une carte puis glisser vers une autre colonne |
| Agent IA | Conversation avec l'agent ; chaque création / modification proposée s'affiche en carte « Confirmer / Corriger / Annuler » |
| Messages | Rédaction par l'IA ou depuis un modèle, alertes de conformité (allégations médicales), copie, ouverture de WhatsApp prérempli (vous appuyez vous-même sur Envoyer) |
| Relances | En retard / aujourd'hui / à venir, terminer (avec compte rendu et relance suivante), reporter, annuler, suggestions factuelles ; **rappel sur le téléphone** à chaque échéance |
| Catalogue | Fiches officielles uniquement, recherche, catégories, conseil produit par l'IA (parmi les produits du catalogue seulement) |
| Campagnes | Création, produits, ciblage de prospects (les non-contactables sont exclus), statuts, résultats réels |
| Ventes et clients | Enregistrement d'une vente (le prospect devient client), annulation, liste des clients |
| Rapports | Indicateurs de la période et évolution, meilleurs produits, performance de l'équipe (responsables) |
| Paramètres | Profil, mot de passe, choix du moteur IA, consommation IA, export de vos données, suppression du compte, déconnexion |

**Hors connexion** : les dernières listes consultées restent lisibles (bandeau « Hors connexion · données du … »).
Les nouveaux prospects, notes, échanges et relances terminées saisis sans réseau sont mis en file
et envoyés automatiquement au retour de la connexion.

## Prérequis (sur votre ordinateur)

1. **Flutter 3.50 ou plus récent** (canal stable) : https://docs.flutter.dev/get-started/install
2. **Android Studio** (fournit le SDK Android et Java 17). Dans *SDK Manager*, installez
   « Android SDK Platform » récent et « Android SDK Command-line Tools ».
3. Vérifiez : `flutter doctor` (les lignes Flutter et Android toolchain doivent être vertes ;
   exécutez `flutter doctor --android-licenses` si demandé).

## Lancer et tester

```bash
cd mobile
flutter pub get
flutter test            # 25 tests (API, hors-ligne, modèles, écrans)
```

Essai sur votre téléphone (débogage USB activé) avec le serveur sur votre ordinateur :

```bash
# Dans backend/ : écouter sur le réseau local
php artisan serve --host=0.0.0.0 --port=8000
# Dans mobile/ : remplacez 192.168.1.20 par l'adresse IP de votre ordinateur
flutter run --dart-define=API_BASE_URL=http://192.168.1.20:8000/api/v1
```

Depuis l'émulateur Android, l'adresse par défaut `http://10.0.2.2:8000/api/v1` pointe déjà
vers votre ordinateur. Le `http://` n'est autorisé qu'en version de débogage ;
la version publiée exige `https://`.

Comptes de démonstration : voir `backend/README.md` (ex. `user@codyng.test`).

## Construire l'APK

```bash
cd mobile
flutter build apk --release --dart-define=API_BASE_URL=https://api.votre-domaine.ci/api/v1
```

Fichier produit : `mobile/build/app/outputs/flutter-apk/app-release.apk`
(à copier sur le téléphone, ou `flutter install`). Pour réduire la taille :
`flutter build apk --release --split-per-abi …` (un APK par type de processeur).

### Signer l'APK pour la diffusion

Sans clé, l'APK est signé avec la clé de débogage : bien pour vos essais, pas pour le Play Store.

```bash
keytool -genkey -v -keystore ~/codyng-release.jks -keyalg RSA -keysize 2048 -validity 10000 -alias codyng
```

Créez `mobile/android/key.properties` (ce fichier et la clé ne sont **jamais** envoyés sur Git) :

```properties
storePassword=VOTRE_MOT_DE_PASSE
keyPassword=VOTRE_MOT_DE_PASSE
keyAlias=codyng
storeFile=/chemin/vers/codyng-release.jks
```

Puis relancez `flutter build apk --release …` (ou `flutter build appbundle` pour le Play Store).
Conservez précieusement la clé : sans elle, impossible de publier une mise à jour.

## Organisation du code

```
lib/
├── main.dart                 démarrage (stockage chiffré, cache, file hors ligne)
├── app.dart                  thème, langue française, navigation
├── core/
│   ├── api/                  client HTTP (dio), erreurs en français
│   ├── storage/              jeton chiffré, cache des réponses (Hive)
│   ├── offline/              file d'attente des enregistrements hors ligne
│   ├── notifications/        rappels de relance programmés sur le téléphone
│   ├── router/               routes (go_router)
│   ├── theme/ utils/ widgets/
│   ├── providers.dart        injection des services (Riverpod)
│   └── session.dart          connexion / déconnexion
├── data/
│   ├── models/               objets de l'API
│   └── repositories/         un dépôt par domaine (prospects, relances, IA…)
└── features/                 un dossier par module (écrans uniquement)
test/                         tests unitaires et d'écrans, réponses réelles de l'API en fixtures
```

La logique métier reste sur le serveur ; l'application n'affiche que des données réelles
venant de l'API (aucune donnée fictive intégrée).

## Notifications push

Les rappels de relance fonctionnent **sans service externe** (notifications locales programmées).
Le serveur enregistre aussi des notifications consultables dans l'écran *Notifications*.
Les notifications push (Firebase Cloud Messaging) s'activent sans modifier le code, en passant
les valeurs de votre application Firebase à la compilation :

```bash
flutter build apk --release \
  --dart-define=API_BASE_URL=https://<projet>.vercel.app/api/v1 \
  --dart-define=FIREBASE_API_KEY=... --dart-define=FIREBASE_APP_ID=... \
  --dart-define=FIREBASE_SENDER_ID=... --dart-define=FIREBASE_PROJECT_ID=...
```

Après la connexion, l'application enregistre l'appareil (`POST /devices`) ; à la déconnexion,
elle le retire. Toucher une notification ouvre la fiche du prospect. Sans ces valeurs, seuls
les rappels locaux sont utilisés. Côté serveur, voir `backend/docs/DEPLOIEMENT.md` (étape 5).
