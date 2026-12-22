# Agent client : Telegram, WhatsApp et e-mail

L'agent répond aux clients qui écrivent, présente les produits et les tarifs,
prend les commandes et les rendez-vous, et regroupe tous les messages dans
**Agent client → Boîte de réception**.

Tout se règle dans l'administration (`https://<projet>.vercel.app/admin`).

## Avant de commencer

1. **Fournisseurs IA** : une clé API doit être enregistrée et testée
   ([DEPLOIEMENT.md](DEPLOIEMENT.md), étape 3).
2. **Agent client → Mon agent** : nom de l'entreprise, horaires, moyens de
   paiement, zones de livraison et leurs frais, services, rendez-vous.
   L'agent ne dit que ce qui est écrit là ou dans le catalogue.

## Telegram (quelques minutes, gratuit)

1. Dans Telegram, ouvrez **@BotFather** et envoyez `/newbot`.
2. Choisissez un nom, puis un identifiant qui finit par `bot`.
3. Copiez le jeton reçu. Il donne le contrôle du robot : ne l'envoyez à personne.
4. Dans **Canaux → Ajouter un canal**, choisissez Telegram, collez le jeton, puis **Créer**.
5. Écrivez à votre robot pour essayer, puis partagez son lien `https://t.me/<robot>`.

## WhatsApp (API officielle de Meta)

Il faut un compte Meta et un numéro de téléphone pour l'entreprise. Vérifiez dans
Meta les conditions d'utilisation de votre numéro actuel avant de le brancher.

1. Sur [developers.facebook.com](https://developers.facebook.com), créez une
   application avec le cas d'usage WhatsApp.
2. Dans **API Setup**, notez l'**ID du numéro de téléphone** et l'**ID du compte
   WhatsApp Business**.
3. Dans les paramètres de l'entreprise → **Utilisateurs système**, créez un
   utilisateur, donnez-lui l'application et le compte WhatsApp, puis générez un
   jeton permanent (`whatsapp_business_messaging`, `whatsapp_business_management`).
4. Dans **Paramètres de l'application → Général**, copiez la **clé secrète**.
5. Dans CODYNG, **Canaux → Ajouter un canal → WhatsApp** : collez ces quatre valeurs.
6. CODYNG affiche une **URL de rappel** et un **code de vérification** : collez-les
   dans Meta → WhatsApp → **Configuration → Webhook**, puis abonnez le champ `messages`.

À savoir :

- On ne peut répondre librement que dans les **24 heures** après le dernier message du client.
- Depuis le 1er octobre 2026, Meta facture ces réponses au-delà de **1 000 par mois
  et par numéro**. Le tarif dépend du pays du client.
- Meta n'autorise l'IA que pour le service de l'entreprise : l'agent décline donc
  les demandes sans rapport.

## E-mail

Les e-mails sont regroupés et vous y répondez vous-même ; **Proposer une réponse**
fait écrire un brouillon par l'IA. Newsletters et envois automatiques sont ignorés.

Avec Gmail : activez la validation en deux étapes, créez un **mot de passe
d'application** (compte Google → Sécurité), puis **Canaux → Ajouter un canal → E-mail**.
Pour ne relever que vos clients, indiquez un libellé Gmail dans « Dossier ou libellé ».

Les e-mails sont relevés chaque minute quand la boîte de réception est ouverte, sinon
par la tâche planifiée (`DEPLOIEMENT.md`, étape 4).

## Garde-fous

- L'agent n'écrit jamais le premier : il répond seulement aux clients.
- Une commande n'est enregistrée qu'après un nouveau message du client suivant le
  récapitulatif. Prix et totaux sont calculés par le serveur, pas par l'IA.
- Une commande devient une vente quand vous cliquez sur **Livrée et payée**
  (frais de livraison non compris dans le chiffre d'affaires).
- Une formulation médicale ou une promesse de résultat détectée n'est jamais envoyée.
- L'agent vous passe la main en cas de réclamation, de question sans réponse ou de
  panne de l'IA. Quand vous répondez vous-même, il se met en pause dans cette
  conversation jusqu'à **Rendre la main à l'agent**.
- Limites : 40 réponses automatiques par client et par jour, 600 appels IA par jour
  (`CODYNG_CUSTOMER_DAILY_REPLIES`, `CODYNG_CUSTOMER_AI_DAILY_REQUESTS`).
- Les jetons et mots de passe sont chiffrés en base et jamais réaffichés.
