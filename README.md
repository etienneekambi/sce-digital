# SCE DIGITAL – Request Management System

Application interne exclusive à SMART CONSULTING ENGINEERING (SCE).

## Objectifs

- Digitalisation des demandes de besoins.
- Digitalisation des demandes de permission.
- Simplification des circuits de validation.
- Suivi des demandes et des instructions.
- Traçabilité des décisions.
- Archivage numérique.
- Pilotage des activités par des indicateurs pertinents.

## Architecture technique

### Backend

- PHP 8.3
- Symfony 7.4 LTS
- Doctrine ORM
- MariaDB 10.11
- API REST JSON

### Frontend

- React
- TypeScript
- Vite
- Tailwind CSS
- TanStack Query
- React Router
- React Hook Form
- Zod
- Lucide React
- Recharts

## Structure du projet

- backend/ : application Symfony
- frontend/ : application React

## Installation locale

### Backend

    cd backend
    composer install

Configurer la connexion à la base de données dans .env.local.

    symfony server:start --no-tls --port=8000

### Frontend

    cd frontend
    npm ci
    npm run dev

## Adresses locales

- Frontend : http://localhost:5173
- Backend : http://127.0.0.1:8000
- API Health : http://localhost:5173/api/health

## Contrôle qualité

Frontend :

    npm run lint
    npm run build
    npm audit

Backend :

    php bin/console lint:container
    composer audit

## État du projet

MVP en cours de développement.

## Confidentialité

Projet privé et confidentiel.
Application exclusivement destinée à SCE.
Toute diffusion non autorisée est interdite.
