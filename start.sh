#!/usr/bin/env bash
set -e

PORT="${PORT:-10000}"

# Configure Apache to listen on Render's dynamic $PORT
sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Reverse Proxy & Canonical Port Fix (prevent :10000 leaks in redirects)
cat << 'EOF' > /etc/apache2/conf-available/reverse-proxy-fix.conf
ServerName localhost
UseCanonicalName Off
UseCanonicalPhysicalPort Off

<Directory /var/www/html>
    Options Indexes FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
EOF

a2enconf reverse-proxy-fix

# Enable AllowOverride All globally in apache2.conf for /var/www/
sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

# Pass HTTPS status from reverse proxy to PHP
if ! grep -q "X-Forwarded-Proto" /etc/apache2/conf-available/reverse-proxy-fix.conf; then
  echo 'SetEnvIf X-Forwarded-Proto "https" HTTPS=on' >> /etc/apache2/conf-available/reverse-proxy-fix.conf
fi

exec apache2-foreground
