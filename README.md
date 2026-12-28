# elloha Running

Calendrier des courses du 66, version 16 de l'aperçu. Le dossier `site/` contient le site statique, avec les visuels intégrés d'origine séparés en fichiers identiques et les affiches chargées depuis leurs URLs sources.

## Déploiement OVH
Adresse cible : https://elloha-running.wrconcept.fr
Dossier FTP racine : `public_html/ellohaRunning`.

Dans Settings → Secrets and variables → Actions, créer les secrets :
- `OVH_FTP_HOST` : hôte FTP fourni par OVH, sans protocole ni chemin.
- `OVH_FTP_USER` : identifiant FTP.
- `OVH_FTP_PASSWORD` : mot de passe FTP.

Le workflow déploie exclusivement les fichiers de `site/` dans le dossier dédié, via FTP avec TLS explicite (FTPS) ; aucune suppression distante. Il est lancé manuellement depuis Actions ou automatiquement sur main après changement du site. Le workflow vérifie les affiches et les ressources visuelles, puis ne déploie pas si les secrets sont absents.

Si l'offre OVH utilise un autre chemin FTP ou un accès SFTP uniquement, adapter le workflow avant de l'activer. Ne jamais déposer d'identifiants dans le dépôt.

## État de cette version
Les engagements, les modifications d'affiches et les GPX restent en local dans le navigateur. Les comptes, les droits et MySQL partagé seront ajoutés avant l'usage collectif. Le dépôt est public : aucune donnée de participant ou identifiant de base ne doit y être commise.
