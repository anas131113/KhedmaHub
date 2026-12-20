# KhedmaHub · Interface publique, candidat et entreprise

## Démarrage local

Utiliser Node 22.12+ ou 24 (testé avec Node 24), npm et Chrome. La version 18 de Laragon est trop ancienne pour Vite 7. Depuis la racine, lancer le Symfony configuré par Anas avec PHP 8.2+, les dépendances du fichier composer.lock, la base de développement et les clés JWT du projet.

```powershell
php -S localhost:8000 -t public
```

Dans un autre terminal, depuis la racine du dépôt, exécuter les commandes suivantes.

```powershell
Set-Location frontend
npm ci --ignore-scripts
npm run dev
```

Ouvrir http://localhost:3000. Le port est strict et CORS exige localhost. VITE_API_URL vaut http://localhost:8000 par défaut. Pour le modifier, copier .env.example vers .env.local et relancer Vite. Utiliser une origine sans suffixe /api et sans barre finale. Les variables VITE sont publiques. Ne jamais y placer un secret.

## Navigation et intégration

- Le public accède à /, /offres, /offres/:id, /connexion et /inscription. La recherche par mots clés et lieu utilise les paramètres q et lieu. Seules les offres approuvées alimentent la découverte.
- /candidat regroupe le tableau de bord, les favoris et le CV. /offres est aussi la recherche du candidat connecté.
- /entreprise regroupe le tableau de bord, les offres de l’entreprise, publier et modifier/:id. L’identifiant de company-profile/me détermine les offres gérées. Après inscription, remplacer le nom initial par celui de l’entreprise.
- Les deux espaces proposent profil, candidatures avec détail, messages avec fil et notifications avec détail. Les informations privées proviennent de Symfony. Le pourcentage de profil compte les champs remplis et les fichiers présents à poids égal.
- src/api.ts centralise les appels, la session JWT dans sessionStorage et le cache en mémoire. La fermeture de session et le délai exp effacent le cache. Symfony vérifie toujours le jeton. Les fichiers privés passent par fetch et des URL Blob temporaires.
- Pour Dhia, réserver /admin au serveur ou au routeur de son application avant la réécriture SPA. Le décodeur refuse ROLE_ADMIN avec un message dédié. Aucun jeton ne transite par l’URL. Les composants src/ui.tsx et les styles de base sont réutilisables après adaptation de leurs imports.
- Pour le déploiement, servir dist avec une réécriture des routes React vers index.html. Laisser /api et /admin à leurs services. Coordonner avec Anas les origines CORS et HTTPS avant mise en ligne.

## Contrôles

```powershell
npm run check
npm run lint
npm run build
npm test
```

Le lint vérifie le format Prettier. Le contrôle TypeScript strict couvre src et la configuration Vite. Playwright utilise le navigateur Chrome local et attend le serveur Vite déjà démarré. Les tests publics fonctionnent sans jeton. Les captures sont sous test-results et sont remplacées au prochain lancement.

Pour exécuter le parcours complet, utiliser exclusivement un serveur de test local jetable avec la base SQLite, les clés et les répertoires de test décrits dans le README racine. Configurer APP_ENV=test pour le processus PHP et vérifier la cible de la connexion Doctrine. Démarrer Vite avec VITE_API_URL pointant sur ce serveur. Dans le terminal Playwright, définir TEST_API sur cette même origine et TEST_ADMIN_TOKEN avec un JWT temporaire obtenu auprès de la fixture administrateur de test. Ne jamais commiter ce jeton. Sans ces variables, le parcours est ignoré. Le test crée deux comptes et une offre, puis passe par la route officielle d’approbation. Les enregistrements restent dans la base jetable. La limite de dix inscriptions par heure peut affecter les répétitions.

## Sources

Interface, illustration orbitale CSS et composants originaux. Aucun modèle externe. React, React DOM, React Router et TanStack Query sont sous licence MIT. Les icônes Lucide incluent des portions de Feather (ISC et MIT). Inter et Plus Jakarta Sans sont distribuées localement via Fontsource sous SIL OFL 1.1. Les versions exactes figurent dans package-lock.json. Le build copie les licences dans dist/THIRD-PARTY.txt. Outils de développement utilisés — Vite, TypeScript, Prettier et Playwright.
