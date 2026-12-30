#!/bin/sh
set -eu

# 1. Dynamic Railway PORT binding (0.0.0.0:$PORT)
APP_PORT="${PORT:-8080}"
case "$APP_PORT" in
    ''|*[!0-9]*)
        echo "[entrypoint] ERROR: Invalid PORT value '$APP_PORT'" >&2
        exit 1
        ;;
esac

echo "[entrypoint] Configuring Apache to listen on 0.0.0.0:${APP_PORT}..."
printf "Listen 0.0.0.0:%s\n" "$APP_PORT" > /etc/apache2/ports.conf

cat > /etc/apache2/sites-available/000-default.conf <<EOF
<VirtualHost 0.0.0.0:${APP_PORT}>
    ServerAdmin webmaster@localhost
    DocumentRoot /var/www/html

    <Directory /var/www/html>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog /dev/stderr
    CustomLog /dev/stdout combined
</VirtualHost>
EOF

# 2. Enforce a single compatible MPM module (mpm_prefork for mod_php)
rm -f /etc/apache2/mods-enabled/mpm_event.load \
      /etc/apache2/mods-enabled/mpm_event.conf \
      /etc/apache2/mods-enabled/mpm_worker.load \
      /etc/apache2/mods-enabled/mpm_worker.conf
if [ ! -e /etc/apache2/mods-enabled/mpm_prefork.load ]; then
    a2enmod mpm_prefork >/dev/null
fi

# 3. Persistent storage & seed gallery preservation (never overwrites existing files)
STORAGE_DIR="${STORAGE_PATH:-${RAILWAY_VOLUME_MOUNT_PATH:-/var/www/html/storage}}"
GALLERY_DIR="${STORAGE_DIR%/}/gallery"
mkdir -p "$GALLERY_DIR"

if [ -d /opt/lem-seed/gallery ]; then
    for src in /opt/lem-seed/gallery/*; do
        [ -f "$src" ] || continue
        base="$(basename "$src")"
        dest="${GALLERY_DIR}/${base}"
        if [ ! -f "$dest" ]; then
            cp -p "$src" "$dest"
        fi
    done
    echo "[entrypoint] Seed gallery images synced (no-clobber) into ${GALLERY_DIR}."
fi

# Ensure storage directory has protective .htaccess even when backed by a fresh volume
if [ ! -f "${STORAGE_DIR%/}/.htaccess" ]; then
    cat > "${STORAGE_DIR%/}/.htaccess" <<'EOF'
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order allow,deny
    Deny from all
</IfModule>
EOF
fi

chown -R www-data:www-data "$STORAGE_DIR" 2>/dev/null || true
chmod -R u+rwX,g+rwX,o+rX "$STORAGE_DIR" 2>/dev/null || true

# 4. Optional safe, idempotent DB schema initialization (never drops/overwrites data)
if [ "${AUTO_INIT_DB:-0}" = "1" ]; then
    echo "[entrypoint] AUTO_INIT_DB=1 detected; verifying database schema safely..."
    php /var/www/html/scripts/init_db.php || {
        echo "[entrypoint] WARNING: Database initialization failed; continuing startup so health check reports status." >&2
    }
fi

# 5. Validate Apache configuration before starting
apache2ctl -t

echo "[entrypoint] Starting Apache..."
exec "$@"
