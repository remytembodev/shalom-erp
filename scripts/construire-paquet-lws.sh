#!/usr/bin/env bash
# Construit erp-lws.zip (installation manuelle sur LWS, voir DEPLOIEMENT.md) à partir de la dernière
# version enregistrée dans git : bibliothèques de production seulement, sans tests ni fichiers de développement.
# Usage : scripts/construire-paquet-lws.sh   (depuis n'importe quel dossier du dépôt)
set -euo pipefail

RACINE=$(git -C "$(dirname "$0")" rev-parse --show-toplevel)
TRAVAIL=$(mktemp -d)
trap 'rm -rf "$TRAVAIL"' EXIT

echo "→ Extraction de backend/ (version $(git -C "$RACINE" rev-parse --short HEAD))"
git -C "$RACINE" archive HEAD backend | tar -x -C "$TRAVAIL"
mv "$TRAVAIL/backend" "$TRAVAIL/erp"
cd "$TRAVAIL/erp"

echo "→ Configuration de production (modèle, sans secret)"
cp .env.production.example .env

echo "→ Bibliothèques de production"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
find vendor -name .git -type d -prune -exec rm -rf {} +

echo "→ Retrait des fichiers inutiles en production"
rm -rf tests phpunit.xml phpstan.neon CLAUDE.md AGENTS.md .env.production.example storage/logs/*.log
rm -f database/database.sqlite

echo "→ Archive"
rm -f "$RACINE/erp-lws.zip"
(cd "$TRAVAIL" && zip -qr "$RACINE/erp-lws.zip" erp)
echo "✓ $RACINE/erp-lws.zip ($(du -h "$RACINE/erp-lws.zip" | cut -f1))"
