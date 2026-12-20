# Limites de l’API et pistes pour Anas

Les routes nécessaires au périmètre public, candidat et entreprise sont présentes dans le backend f1d22b2. Aucun changement Symfony requis pour le développement local.

## Contraintes actuelles

- Le JWT dure une heure. Il ne contient aucun identifiant utilisateur et aucun renouvellement n’est disponible. Les coordonnées du compte, notamment le courriel et le mot de passe, ne sont pas éditables.
- La messagerie compare les noms uniquement lorsque les participants ont des noms distincts et que le nom ne correspond pas à plusieurs expéditeurs dans le fil. Le nom du compte recruteur peut différer du nom commercial. Les homonymes restent possibles. L’expéditeur fourni reste affiché. Les identifiants de profil ne servent jamais à reconnaître un expéditeur.
- La liste des messages est globale. Le client filtre le fil actif et interroge les messages toutes les 12 secondes et les conversations toutes les 20 secondes uniquement dans la messagerie. Les notifications sont actualisées chaque minute dans l’espace privé. TanStack Query suspend les intervalles en arrière-plan.
- Seule une entreprise peut ouvrir un fil avec un candidat ayant postulé. Aucun participant ne peut modifier ou supprimer un message. Les notifications peuvent seulement être marquées comme lues, une à une. Aucune notification automatique candidat.
- Les entretiens, décisions sur candidatures et validations d’offres appartiennent à l’administration. Les statuts de candidature sont libres. Une modification remet une offre approuvée en attente et conserve un refus. Les candidatures empêchent la suppression d’une offre.
- Les profils complets des autres utilisateurs sont indisponibles. Les fichiers sont remplaçables sans suppression autonome. Une offre enregistrée peut devenir indisponible. La pagination est locale.

## Évolutions suggérées

Ajouter un identifiant utilisateur stable ou un champ isMine sur les messages, puis une pagination par conversation et un mécanisme de mise à jour temps réel. Envisager des indicateurs de présence des photos et logos sur les listes, une lecture groupée des notifications et une exposition CORS de Retry-After. Définir les statuts de candidature avec l’équipe avant de leur associer des traductions.
