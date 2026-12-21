#!/bin/sh
set -e

# Render preDeployCommand (eligible paid services) should run migrations once.
# If you configure preDeployCommand: "php artisan migrate --force", set
# RUN_STARTUP_MIGRATIONS=false to avoid running migrations on every container start.
# Default remains true for backward compatibility / plans without preDeployCommand.
if [ "${RUN_STARTUP_MIGRATIONS:-true}" = "false" ]; then
  echo "Startup migrations skipped (RUN_STARTUP_MIGRATIONS=false)."
else
  echo "Running migration preflight..."
  if ! php artisan app:migrate-preflight; then
    echo "ERROR: migration preflight failed; refusing to run migrations."
    exit 1
  fi

  echo "Waiting for database connection (max 12 attempts, 5s apart = at least 60s total wait)..."
  attempt=0
  while [ "$attempt" -lt 12 ]; do
    attempt=$((attempt + 1))
    # Print the real migration error to the Render log on every attempt.
    if output=$(php artisan migrate --force 2>&1); then
      printf '%s\n' "$output"
      break
    fi
    printf '%s\n' "$output"
    if [ "$attempt" -ge 12 ]; then
      echo "ERROR: migrations still failing after 12 attempts; exiting non-zero so Render marks the deploy failed."
      exit 1
    fi
    echo "Migration attempt $attempt/12 failed; retrying in 5 seconds..."
    sleep 5
  done
fi
echo "Migrations completed."

echo "🔗 Creating storage link (if not exists)..."
# Ensure the target directory exists
mkdir -p storage/app/public

# Idempotent: `storage:link` logs an ERROR when the link already exists,
# so skip the command entirely on deploys where the symlink is still valid.
if [ -L public/storage ]; then
  echo "Storage link already exists; skipping."
elif php artisan storage:link; then
  :
else
  echo "⚠️ Storage link creation failed. Retrying after 2 seconds..."
  sleep 2
  php artisan storage:link || {
    echo "❌ Storage link could not be created. Exiting."
    exit 1
  }
fi

# Verify the symlink actually points to the right place
if [ -L public/storage ] && [ -d storage/app/public ]; then
  echo "✅ Storage link verified (public/storage -> storage/app/public)"
else
  echo "❌ Storage link verification failed. Exiting."
  exit 1
fi

echo "🛠️ Setting permissions for storage and public..."
chown -R www-data:www-data storage bootstrap/cache public
chmod -R 775 storage bootstrap/cache

echo "⚡ Caching configuration, routes and views for production..."
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "🚀 Starting Supervisor (Apache web server)..."
# Web container runs Apache and a database queue worker via supervisord as a
# safe fallback so uploaded analyses are not stranded if a separate worker is
# unavailable. See supervisord.conf and render.yaml.
exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf