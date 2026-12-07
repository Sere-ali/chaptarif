# ChapTarif Finance (privé)

Logiciel de gestion financière **séparé du site** : aucun lien depuis chaptarif.com, adresse non référencée (noindex + robots.txt),
la seule page qui répond est l'adresse secrète de connexion (toute autre adresse = 404).

- Connexion : e-mail + mot de passe (≥ 12 car., majuscule/minuscule/chiffre/symbole, renouvelé tous les 90 jours) + code TOTP obligatoire.
- Blocage 15 min après 5 échecs ; limite par IP ; déconnexion après 15 min d'inactivité.
- Rôles : Super Admin, Finance, Opération, Support, Lecture (Audit). Droits contrôlés côté serveur.
- Journal d'audit chaîné (SHA-256) : connexions, exports, validations, changements de comptes.
- Données du site lues en **lecture seule** (connexion PostgreSQL `default_transaction_read_only=on`).
- Dépenses au-dessus du seuil (FIN_APPROVAL_THRESHOLD, 100 000 FCFA) : validation par une deuxième personne.

Variables Render : `APP_ENV=production`, `DATABASE_URL` (URL interne de la base), `FIN_LOGIN_PATH` (adresse secrète),
`FIN_ADMIN_EMAIL` / `FIN_ADMIN_PASSWORD` (création du 1er compte, à retirer ensuite), optionnel `FIN_ALLOWED_IPS`, `FIN_IDLE_MIN`.

Test local : `php -S localhost:8098 -t public tests/router.php` puis `node tests/smoke.mjs`.
