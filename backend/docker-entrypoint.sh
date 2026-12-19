#!/bin/sh
# Démarrage du conteneur : prépare la base (migrations, données initiales,
# premier super administrateur), puis lance le serveur web FrankenPHP.
set -e
cd /app
php artisan config:cache >/dev/null 2>&1 || true
php artisan codyng:deploy || echo "codyng:deploy a échoué, le site démarre quand même (voir les journaux)."
exec frankenphp run --config /etc/frankenphp/Caddyfile
