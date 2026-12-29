#!/usr/bin/env bash
#
# Despliegue sin tiempo fuera para una instalación de Farmadev.
#
# Cada despliegue se arma en releases/<fecha> y, si todo sale bien, el enlace
# "current" pasa a apuntar a él en un solo paso. Si algo falla antes de ese
# paso, la versión anterior sigue atendiendo.
#
# Uso (en el servidor, como el usuario dueño de la app):
#   deploy/deploy.sh [rama-o-tag]     despliega (por defecto main)
#   deploy/deploy.sh --volver         regresa a la versión anterior
#
# Variables opcionales: APP_DIR, REPO, CONSERVAR.
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/farmadev}"
REPO="${REPO:-git@github.com:mcfreeman92/API-farmadev.git}"
CONSERVAR="${CONSERVAR:-5}"

RELEASES="$APP_DIR/releases"
SHARED="$APP_DIR/shared"

reiniciar_procesos() {
    php "$APP_DIR/current/artisan" queue:restart
    php "$APP_DIR/current/artisan" reverb:restart || true
}

if [[ "${1:-}" == "--volver" ]]; then
    actual="$(readlink -f "$APP_DIR/current")"
    anterior="$(ls -1d "$RELEASES"/*/ | sed 's#/$##' | awk -v actual="$actual" '$0 < actual' | tail -n 1)"
    [[ -n "$anterior" ]] || { echo "No hay una versión anterior."; exit 1; }
    ln -sfn "$anterior" "$APP_DIR/current.tmp" && mv -Tf "$APP_DIR/current.tmp" "$APP_DIR/current"
    reiniciar_procesos
    echo "Se volvió a $(basename "$anterior"). Ojo: las migraciones no se revierten solas."
    exit 0
fi

REF="${1:-main}"
RELEASE="$RELEASES/$(date +%Y%m%d%H%M%S)"

[[ -f "$SHARED/.env" ]] || { echo "Falta $SHARED/.env (copia .env.example y llénalo)."; exit 1; }

mkdir -p "$RELEASES" \
    "$SHARED/storage/app/public" \
    "$SHARED/storage/framework/cache" \
    "$SHARED/storage/framework/sessions" \
    "$SHARED/storage/framework/views" \
    "$SHARED/storage/logs"

echo "→ Descargando $REF"
git clone --quiet --depth 1 --branch "$REF" "$REPO" "$RELEASE"
cd "$RELEASE"

rm -rf storage
ln -s "$SHARED/storage" storage
ln -s "$SHARED/.env" .env

echo "→ Dependencias"
composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader
npm ci --no-audit --no-fund
npm run build
rm -rf node_modules

echo "→ Base de datos y permisos"
php artisan migrate --force
php artisan farmadev:permisos
php artisan farmadev:catalogos

echo "→ Cachés"
php artisan storage:link --force
php artisan optimize

echo "→ Activando la versión"
ln -sfn "$RELEASE" "$APP_DIR/current.tmp" && mv -Tf "$APP_DIR/current.tmp" "$APP_DIR/current"
reiniciar_procesos

# Conserva solo las últimas versiones.
ls -1d "$RELEASES"/*/ | sed 's#/$##' | head -n "-$CONSERVAR" | while read -r vieja; do
    [[ "$vieja" != "$(readlink -f "$APP_DIR/current")" ]] && rm -rf "$vieja"
done

echo "→ Revisión de producción"
php "$APP_DIR/current/artisan" farmadev:verificar || echo "⚠ La revisión encontró algo que corregir (ver arriba)."

echo "✓ Desplegado $REF en $(basename "$RELEASE")"
