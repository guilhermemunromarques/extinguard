#!/bin/bash

set -e

echo "==> Configuring PHP upload limits..."
sudo bash -c 'echo -e "upload_max_filesize = 25M\npost_max_size = 25M\nmemory_limit = 256M" > /usr/local/etc/php/conf.d/uploads.ini'

if [ "$CODESPACES" = "true" ]; then
    APP_URL="https://${CODESPACE_NAME}-8000.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN}"

    if grep -q "^APP_URL=" .env; then
        sed -i "s|^APP_URL=.*|APP_URL=${APP_URL}|" .env
    else
        echo "APP_URL=${APP_URL}" >> .env
    fi

    echo "==> Codespaces APP_URL: ${APP_URL}"
fi

gh codespace ports visibility 5173:public -c "$CODESPACE_NAME"
