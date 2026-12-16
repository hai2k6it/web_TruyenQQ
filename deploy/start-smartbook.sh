#!/bin/sh

if [ "${SMARTBOOK_INSTALL_PASSWORD_RESET:-0}" = "1" ]; then
    php /opt/smartbook/install-password-reset.php
fi

if [ "${SMARTBOOK_RESTORE_CATALOG:-0}" = "1" ]; then
    php /opt/smartbook/restore-catalog.php
fi

if [ "${SMARTBOOK_SETUP_PAYOS:-0}" = "1" ]; then
    php /opt/smartbook/setup-payos.php
fi

exec apache2-foreground
