<?php
/** Pages légales : mentions légales, conditions générales d'utilisation, politique de confidentialité. */
$route = trim($path ?? '/mentions-legales', '/');
$S = fn(string $k) => trim((string) setting($k, ''));
$mail = $S('support_email'); $tel = $S('support_phone');
$contact = $mail !== '' ? '<a href="mailto:' . e($mail) . '">' . e($mail) . '</a>' : 'via le <a href="/contact">formulaire de contact</a>';
$maj = '11 décembre 2026';
$tabs = ['mentions-legales' => 'Mentions légales', 'conditions-generales' => 'Conditions générales', 'confidentialite' => 'Confidentialité'];
$titles = ['mentions-legales' => 'Mentions légales', 'conditions-generales' => "Conditions générales d'utilisation et de vente", 'confidentialite' => 'Politique de confidentialité'];
$title = $titles[$route] ?? 'Mentions légales';
$desc = match ($route) {
    'conditions-generales' => "Conditions générales d'utilisation et de vente de ChapTarif : réservation, paiement sous séquestre, annulation, réclamations.",
    'confidentialite' => "Comment ChapTarif collecte, protège et conserve vos données personnelles (loi ivoirienne n° 2013-450), et comment exercer vos droits.",
    default => "Mentions légales de ChapTarif : éditeur, hébergeur et contact.",
};
view('layout/header', compact('title', 'desc'));
?>
<section class="section-tight">
  <div class="container narrow prose">
    <nav class="legal-tabs" aria-label="Documents légaux"><?php foreach ($tabs as $k => $v): ?><a href="/<?= $k ?>" class="<?= $k === $route ? 'on' : '' ?>"><?= e($v) ?></a><?php endforeach; ?></nav>
    <h1 class="h2"><?= e($title) ?></h1>
    <p class="muted">Dernière mise à jour : <?= e($maj) ?></p>

<?php if ($route === 'conditions-generales'): ?>
    <h3>1. Objet</h3>
    <p>ChapTarif est une plateforme de comparaison, de réservation et de paiement qui met en relation des usagers et des prestataires indépendants en Côte d'Ivoire : transport, immobilier, service à la personne et beauté à domicile. Les présentes conditions s'appliquent à toute utilisation du site chaptarif.com et à toute réservation faite par son intermédiaire.</p>
    <h3>2. Compte et accès</h3>
    <p>Pour réserver, vous créez un compte avec votre nom, votre numéro de téléphone et un mot de passe. Vous devez avoir au moins 18 ans et fournir des informations exactes. Vous êtes responsable de la confidentialité de votre mot de passe et de votre code de validation. Prévenez-nous sans attendre si vous pensez que votre compte est utilisé par une autre personne.</p>
    <h3>3. Rôle de ChapTarif</h3>
    <p>ChapTarif met en relation. Les services (trajet, ménage, location, coiffure, etc.) sont rendus par des prestataires indépendants, dont l'identité et les pièces justificatives sont vérifiées par notre équipe avant leur ouverture sur la plateforme. ChapTarif n'est pas partie au contrat de prestation entre l'usager et le prestataire, mais encadre le paiement et traite les réclamations comme décrit ci-dessous.</p>
    <h3>4. Prix</h3>
    <p>Les prix sont affichés à l'avance, en francs CFA, toutes taxes comprises. Le total à payer, comprenant les éventuels frais de service ou de dossier, est affiché avant la validation de votre réservation.</p>
    <h3>5. Paiement sous séquestre</h3>
    <p>Les paiements s'effectuent par Mobile Money (Wave, Orange Money, MTN MoMo, Moov). Les sommes reçues par ChapTarif sont conservées sous séquestre. Elles sont reversées au prestataire, déduction faite de la commission de ChapTarif, après votre confirmation de la bonne exécution du service, ou lorsque le prestataire saisit le code de validation que vous lui avez remis. Ne remettez ce code qu'une fois le service terminé.</p>
    <h3>6. Commissions et frais</h3>
    <p>ChapTarif prélève une commission sur chaque prestation : <?= (int) setting('commission_menage') ?> % pour les services à domicile et la beauté à domicile, <?= (int) setting('commission_immobilier') ?> % pour l'immobilier. Des frais de service de <?= fcfa(setting('cars_service_fee')) ?> par billet s'appliquent aux cars. Ces montants sont inclus dans les prix affichés.</p>
    <h3>7. Garantie Dommage</h3>
    <p>La Garantie Dommage est une option payante pour certains services. Ses conditions sont détaillées sur la page <a href="/garantie-dommage">Garantie Dommage</a>.</p>
    <h3>8. Annulation et remboursement</h3>
    <p>Une réservation non payée peut être annulée à tout moment. Pour une réservation payée, si le service n'a pas été rendu ou n'est pas conforme, vous ouvrez une réclamation depuis « Mes réservations » ; après examen, vous êtes remboursé selon la décision de notre équipe, intégralement lorsque le service n'a pas été rendu.</p>
    <h3>9. Réclamations et litiges</h3>
    <p>En cas d'absence, de retard important ou de travail non conforme, vous ouvrez une réclamation depuis votre compte. Le paiement est alors gelé, notre équipe entend les deux parties puis arbitre. Vous pouvez aussi nous écrire <?= $contact ?>.</p>
    <h3>10. Engagements des prestataires</h3>
    <p>Le prestataire fournit des informations et des pièces exactes, rend le service décrit au prix affiché et respecte les lois applicables à son activité. Toute fausse déclaration, fraude ou comportement abusif peut entraîner la suspension ou la suppression du compte.</p>
    <h3>11. Usages interdits</h3>
    <p>Il est interdit d'utiliser la plateforme pour une activité illégale, d'usurper l'identité d'une autre personne, de contourner le paiement sous séquestre, ou de perturber le fonctionnement du site.</p>
    <h3>12. Responsabilité</h3>
    <p>ChapTarif s'efforce de maintenir le site accessible et sécurisé, sans pouvoir garantir une disponibilité continue. ChapTarif ne répond pas des dommages causés par un prestataire en dehors des cas couverts par la Garantie Dommage et du traitement des réclamations décrit ci-dessus.</p>
    <h3>13. Propriété intellectuelle</h3>
    <p>Le nom ChapTarif, le logo, les textes et les visuels du site sont protégés. Toute reproduction sans autorisation écrite est interdite.</p>
    <h3>14. Données personnelles</h3>
    <p>Le traitement de vos données est décrit dans notre <a href="/confidentialite">politique de confidentialité</a>.</p>
    <h3>15. Modification des conditions</h3>
    <p>ChapTarif peut faire évoluer ces conditions. La version applicable à une réservation est celle en vigueur au moment où vous la validez.</p>
    <h3>16. Droit applicable</h3>
    <p>Ces conditions sont régies par le droit ivoirien. En cas de désaccord persistant, les tribunaux d'Abidjan sont compétents, après une tentative de solution amiable avec notre service client.</p>

<?php elseif ($route === 'confidentialite'): ?>
    <p>ChapTarif protège vos données personnelles conformément à la loi ivoirienne n° 2013-450 du 19 juin 2013 relative à la protection des données à caractère personnel. Cette page explique ce que nous collectons, pourquoi, combien de temps nous le gardons et comment exercer vos droits.</p>
    <h3>1. Responsable du traitement</h3>
    <p><?= e($S('legal_name') ?: 'ChapTarif') ?><?= $S('legal_address') !== '' ? ', ' . e($S('legal_address')) : ', Abidjan (Côte d\'Ivoire)' ?>. Contact pour toute question sur vos données : <?= $contact ?>.</p>
    <h3>2. Données que nous collectons</h3>
    <p><b>Tous les utilisateurs :</b> nom et prénom, date de naissance (pour vérifier la majorité), numéro de téléphone, mot de passe (conservé uniquement sous forme chiffrée irréversible), réservations, messages envoyés à notre service client, informations techniques de connexion (adresse IP, navigateur) utilisées pour la sécurité.</p>
    <p><b>Prestataires :</b> en plus, les pièces nécessaires à la vérification de votre dossier, selon votre activité : pièce d'identité (CNI ou équivalent), extrait de casier judiciaire, permis de conduire, carte grise et assurance du véhicule, photo de profil, coordonnées de paiement. Le casier judiciaire est une donnée sensible : il n'est demandé que pour vérifier l'honorabilité des personnes qui interviennent chez des clients ou transportent des passagers.</p>
    <h3>3. Pourquoi nous les utilisons</h3>
    <ul>
      <li>créer et sécuriser votre compte, traiter vos réservations et vos paiements ;</li>
      <li>vérifier l'identité et l'honorabilité des prestataires avant leur ouverture sur la plateforme ;</li>
      <li>traiter les réclamations, prévenir la fraude et protéger la plateforme ;</li>
      <li>vous contacter au sujet de vos réservations (SMS ou WhatsApp).</li>
    </ul>
    <p>Nous ne vendons pas vos données et ne les utilisons pas pour de la publicité de tiers.</p>
    <h3>4. Qui y a accès</h3>
    <p>Les pièces d'identité et le casier judiciaire sont stockés dans un espace privé, jamais visible publiquement. Seuls les membres de l'équipe habilités les consultent, et chaque consultation est enregistrée. Vos coordonnées sont communiquées à l'autre partie (usager ou prestataire) uniquement dans la mesure nécessaire à la réservation. Nous faisons appel à des prestataires techniques (hébergement, envoi de SMS, paiement Mobile Money) qui n'agissent que pour notre compte. Certains peuvent être situés hors de Côte d'Ivoire ; dans ce cas, nous veillons à ce que vos données restent protégées.</p>
    <h3>5. Comment nous les protégeons</h3>
    <ul>
      <li>connexion au site chiffrée (HTTPS) ;</li>
      <li>mots de passe conservés sous forme chiffrée irréversible ;</li>
      <li>pièces justificatives dans un espace privé à accès restreint et journalisé ;</li>
      <li>sauvegardes chiffrées conservées hors de la base principale ;</li>
      <li>accès de l'équipe protégé par une double authentification ;</li>
      <li>possibilité de vous connecter avec l'empreinte ou le code de verrouillage de votre téléphone.</li>
    </ul>
    <p>Aucun système n'est infaillible : en cas d'incident touchant vos données, nous vous en informons ainsi que l'autorité compétente.</p>
    <h3>6. Combien de temps nous les gardons</h3>
    <p>Les données de votre compte sont conservées tant que le compte est actif. Les pièces des candidatures de prestataires refusées sont supprimées au plus tard 2 ans après le refus. Les pièces d'un prestataire dont le compte est supprimé sont effacées immédiatement. Certaines données de réservation et de paiement peuvent être conservées plus longtemps lorsque la loi l'exige.</p>
    <h3>7. Vos droits</h3>
    <p>Vous pouvez demander l'accès à vos données, leur rectification, leur suppression, ou vous opposer à certains usages, en écrivant <?= $contact ?><?= $tel !== '' ? ' ou par téléphone au ' . e($tel) : '' ?>. Nous répondons dans un délai raisonnable. Vous pouvez aussi saisir l'<b>ARTCI</b> (Autorité de Régulation des Télécommunications/TIC de Côte d'Ivoire), autorité de protection des données personnelles, si vous estimez que vos droits ne sont pas respectés.</p>
    <?php if ($S('legal_artci') !== ''): ?><p>Déclaration / autorisation ARTCI : <?= e($S('legal_artci')) ?>.</p><?php endif; ?>
    <h3>8. Cookies</h3>
    <p>Le site utilise uniquement des cookies nécessaires à son fonctionnement (session de connexion, sécurité, langue). Il n'utilise pas de cookies publicitaires.</p>
    <h3>9. Mise à jour</h3>
    <p>Nous pouvons modifier cette politique ; la date de mise à jour figure en haut de cette page.</p>

<?php else: ?>
    <h3>Éditeur du site</h3>
    <p><b><?= e($S('legal_name') ?: 'ChapTarif') ?></b><?= $S('legal_form') !== '' ? ' · ' . e($S('legal_form')) : '' ?><br>
    <?php if ($S('legal_address') !== ''): ?><?= e($S('legal_address')) ?><br><?php else: ?>Abidjan, Côte d'Ivoire<br><?php endif; ?>
    <?php if ($S('legal_rccm') !== ''): ?>RCCM : <?= e($S('legal_rccm')) ?><br><?php endif; ?>
    <?php if ($S('legal_ifu') !== ''): ?>N° de compte contribuable / IFU : <?= e($S('legal_ifu')) ?><br><?php endif; ?>
    <?php if ($S('legal_director') !== ''): ?>Directeur de la publication : <?= e($S('legal_director')) ?><br><?php endif; ?>
    Site : chaptarif.com</p>
    <h3>Contact</h3>
    <p><?= $mail !== '' ? 'E-mail : ' . $contact . '<br>' : '' ?><?= $tel !== '' ? 'Téléphone : ' . e($tel) . '<br>' : '' ?>Chat service client : <a href="/chat">ouvrir le chat</a> · <a href="/contact">formulaire de contact</a></p>
    <h3>Hébergement</h3>
    <p>Le site est hébergé par Render Services, Inc., 525 Brannan Street, Suite 300, San Francisco, CA 94107, États-Unis (render.com).</p>
    <h3>Activité</h3>
    <p>ChapTarif est une plateforme de comparaison, de mise en relation et de paiement sécurisé entre usagers et prestataires indépendants en Côte d'Ivoire. Les conditions de réservation figurent dans nos <a href="/conditions-generales">conditions générales</a>.</p>
    <h3>Données personnelles</h3>
    <p>Voir notre <a href="/confidentialite">politique de confidentialité</a>. Vous pouvez exercer vos droits d'accès, de rectification et de suppression <?= $contact ?>.</p>
    <h3>Propriété intellectuelle</h3>
    <p>Le nom ChapTarif, le logo, les textes et les visuels sont la propriété de ChapTarif. Toute reproduction sans autorisation écrite est interdite.</p>
<?php endif; ?>
  </div>
</section>
<?php view('layout/footer');
