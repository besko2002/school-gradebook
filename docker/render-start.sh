#!/bin/sh
set -eu

: "${APP_KEY:?Set a persistent Laravel APP_KEY in Render}"
: "${DB_URL:?Set DB_URL to the Render Postgres internal connection URL}"
: "${RENDER_EXTERNAL_URL:?Render must supply the public service URL}"

case "$RENDER_EXTERNAL_URL" in
    https://*) ;;
    *) printf '%s\n' 'Render must supply an HTTPS service URL.' >&2; exit 1 ;;
esac

export APP_URL="$RENDER_EXTERNAL_URL"
export APP_ENV=production APP_DEBUG=false DB_CONNECTION=pgsql SESSION_SECURE_COOKIE=true

# Render terminates public TLS before forwarding to this Apache service.
printf '%s\n' 'SetEnv HTTPS on' > /etc/apache2/conf-enabled/gradebook-render-https.conf

runuser -u www-data -- php artisan migrate --force --no-interaction

if [ -n "${GRADEBOOK_ADMIN_EMAIL:-}" ] || [ -n "${GRADEBOOK_ADMIN_PASSWORD:-}" ]; then
    : "${GRADEBOOK_ADMIN_EMAIL:?Set an admin email for Gradebook bootstrap}"
    : "${GRADEBOOK_ADMIN_PASSWORD:?Set a private admin password for Gradebook bootstrap}"
    runuser -u www-data -- php artisan admin:create 'Portfolio Admin' "$GRADEBOOK_ADMIN_EMAIL" --from-env --no-interaction
fi
unset GRADEBOOK_ADMIN_PASSWORD

exec apache2-foreground
