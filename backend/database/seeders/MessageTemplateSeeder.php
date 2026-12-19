<?php

namespace Database\Seeders;

use App\Models\MessageTemplate;
use Illuminate\Database\Seeder;

/**
 * Modèles de messages globaux, rédigés sans aucune allégation sur les
 * produits : les arguments viennent uniquement de la fiche produit
 * officielle. Chaque premier message rappelle qu'on peut refuser d'être recontacté.
 */
class MessageTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            ['Premier contact – naturel', 'first_contact', 'natural',
                "Bonjour {prenom}, je suis {vendeur}, distributeur indépendant FOREVER à {ville}. Je partage des produits de bien-être et de soin que j'utilise moi-même. Seriez-vous d'accord pour que je vous en présente quelques-uns ? Si vous préférez ne pas être recontacté(e), dites-le-moi simplement."],
            ['Présentation d\'un produit – professionnel', 'product_presentation', 'professional',
                "Bonjour {prenom}, comme convenu, voici une présentation de {produit}. Je peux vous envoyer la fiche officielle avec sa composition et son mode d'utilisation. Prix : {prix}. Avez-vous des questions ?"],
            ['Proposition commerciale – élégant', 'commercial_offer', 'elegant',
                "Bonjour {prenom}, suite à notre échange, je vous propose {produit} au prix de {prix}. Je peux vous le livrer à {ville}. Souhaitez-vous que je vous le réserve ?"],
            ['Relance après premier contact – amical', 'follow_up_after_contact', 'friendly',
                "Bonjour {prenom}, j'espère que vous allez bien ! Je reviens vers vous après notre premier échange. Avez-vous eu le temps d'y réfléchir ? Je reste disponible pour répondre à vos questions."],
            ['Relance sans réponse – courtois', 'follow_up_no_reply', 'professional',
                "Bonjour {prenom}, je me permets de vous relancer une dernière fois au sujet de {produit}. Si ce n'est pas le bon moment, aucun souci : dites-le-moi et je ne vous dérangerai plus."],
            ['Remerciement après achat', 'thank_you', 'friendly',
                "Merci beaucoup {prenom} pour votre confiance ! N'hésitez pas à me contacter pour toute question sur l'utilisation de {produit}. Bonne journée !"],
            ['Fidélisation – suivi', 'loyalty', 'natural',
                "Bonjour {prenom}, comment se passe l'utilisation de {produit} ? Je voulais prendre de vos nouvelles et savoir si vous avez besoin de quelque chose."],
            ['Demande de recommandation', 'referral_request', 'friendly',
                "Bonjour {prenom}, je suis ravi(e) que vous soyez satisfait(e). Connaissez-vous une personne de votre entourage qui pourrait être intéressée par les produits FOREVER ? Je la contacterai seulement avec son accord."],
            ['Invitation à une présentation', 'presentation_invite', 'elegant',
                "Bonjour {prenom}, j'organise une présentation des produits FOREVER à {ville}. Ce sera l'occasion de les découvrir et de poser vos questions. Seriez-vous disponible ? Je vous enverrai la date et le lieu."],
        ];

        foreach ($templates as [$name, $type, $tone, $body]) {
            MessageTemplate::firstOrCreate(
                ['user_id' => null, 'name' => $name],
                ['type' => $type, 'tone' => $tone, 'channel' => 'whatsapp', 'body' => $body]
            );
        }
    }
}
