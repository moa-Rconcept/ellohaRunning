# elloha Running

Calendrier des courses du 66, version 16 de l'aperçu. Le dossier `site/` contient le site statique, avec les visuels intégrés d'origine séparés en fichiers identiques et les affiches chargées depuis leurs URLs sources.

## Déploiement OVH
Adresse cible : https://elloha-running.wrconcept.fr
Dossier FTP racine : `public_html/ellohaRunning`.

Dans Settings → Secrets and variables → Actions, créer les secrets :
- `OVH_FTP_HOST` : hôte SFTP testé dans FileZilla : `ftp.cluster130.hosting.ovh.net`, sans protocole ni chemin.
- `OVH_FTP_USER` : identifiant FTP.
- `OVH_FTP_PASSWORD` : mot de passe FTP.

Le workflow déploie exclusivement les fichiers de `site/` dans le dossier dédié, via SFTP (port 22), avec vérification de la clé publique du serveur approuvée dans FileZilla ; aucune suppression distante. Il est lancé manuellement depuis Actions ou automatiquement sur main après changement du site. Le workflow vérifie les affiches et les ressources visuelles, puis échoue explicitement si les secrets sont absents.

Si OVH modifie le serveur ou sa clé publique, vérifier la nouvelle identité auprès d’OVH avant de mettre à jour le workflow. Ne jamais déposer d'identifiants dans le dépôt.

## Base MySQL et accès au club

Ajouter les secrets GitHub `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` et `CLUB_SETUP_TOKEN` (code aléatoire privé d’au moins 24 caractères, uniquement nécessaire avant la première activation). La configuration générée pendant le déploiement SFTP est enregistrée dans `~/.elloha-running-private/config.json`, en dehors de `public_html`, avec des permissions 700/600. Aucun secret n’est commité.

Après activation effective du HTTPS, ouvrir le site, cliquer sur Connexion → Configurer le club, renseigner une adresse @elloha.com, le code privé et choisir un mot de passe de 12 caractères minimum. Cette opération est unique. Une fois connecté, l’administrateur peut créer des invitations individuelles valables sept jours via Mon compte. Transmettre chaque code au collègue de façon privée ; il l’utilisera via « J’ai une invitation ». Une fois le premier administrateur créé, supprimer le secret CLUB_SETUP_TOKEN et redéployer pour effacer le hash de configuration (aucun impact sur les comptes existants).

L’API PHP crée ses tables préfixées `er_` dans la base dédiée au premier appel. Aucun accès MySQL depuis GitHub n’est requis. Les requêtes d’écriture requièrent un compte, une session HTTPS et un jeton CSRF. Les données individuelles des membres sont réservées aux membres connectés ; le calendrier et les totaux d’engagement restent publics. Une course ajoutée par un membre est proposée au club et le membre devient son référent. Le statut « Liste transmise » implique au moins cinq intentions fermes. Les liens d’affiches peuvent être mis à jour par le référent ou l’administrateur. Aucun fichier distant existant n’est supprimé lors du déploiement.

Le calendrier de référence (92 courses) est conservé. Les nouvelles courses du flux Localrun restent consultables ; il faut les proposer pour ouvrir un vote partagé. L’import/export GPX reste local à l’appareil et les profils personnels d’inscription, l’envoi des invitations par e-mail, la récupération de mot de passe et les résultats d’équipe restent à ajouter. Les votes historiques de la démo ne sont pas importés automatiquement.

Avant exploitation collective : tester sur OVH le HTTPS, la connexion PDO, l’activation du premier administrateur, une invitation, deux connexions distinctes et un vote partagé. Les API d’écriture sont bloquées si la base ou HTTPS n’est pas disponible. Le calendrier de référence reste consultable en lecture seule.

## Pass Prévention Santé (PPS)

Les membres majeurs peuvent enregistrer et retirer leur numéro PPS et la date d’expiration imprimée sur le Pass dans Mon compte (date de délivrance facultative). Le Pass annuel FFA coûte 5 € ; le paiement et le téléchargement s’effectuent sur https://pps.athle.fr/, pas sur le site du club. La date anniversaire est exclue de la validité. Pour les dates de course indicatives, le contrôle demeure indicatif. Le PPS ne bloque pas les votes et sa validité déclarée ne constitue pas une vérification auprès de la FFA. Les référents voient le statut des participants fermes de leur course et le numéro seulement avec accord explicite et si valable à la date de la course. Le numéro et la date de délivrance sont privés par défaut ; aucun PDF ni donnée médicale n’est demandé. La migration de `er_pps` préserve les anciennes saisies et les comptes existants. Pour une ancienne saisie sans échéance explicite, le calcul précédent reste utilisé.

## Intentions, validation et inscriptions payées

Une réponse « Je veux participer » est une intention, jamais une inscription. Le référent transmet la liste dès cinq intentions fermes. Un administrateur enregistre ensuite l’accord effectivement donné par la direction. Le référent ou un administrateur confirme individuellement les inscriptions réellement finalisées et payées ; le site ne déclenche aucun paiement. Les votes existants restent des intentions, y compris les listes déjà transmises. Deux nouvelles tables `er_approvals` et `er_registrations` conservent les confirmations, avec verrou par course et contraintes d’intégrité. Le retrait d’une confirmation corrige uniquement le suivi interne et n’annule ni inscription ni paiement externe. Il faut retirer toutes les confirmations avant de pouvoir retirer un accord de la direction.
