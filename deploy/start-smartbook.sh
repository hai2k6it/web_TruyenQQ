#!/bin/sh

if [ "${SMARTBOOK_SETUP_PAYOS:-0}" = "1" ]; then
    php /opt/smartbook/setup-payos.php
fi

exec apache2-foreground
