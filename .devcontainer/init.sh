#!/bin/bash

# Iniciar Mailpit en background (SMTP :1025, UI :8025)
if command -v mailpit &> /dev/null; then
    if ! pgrep -x mailpit > /dev/null; then
        nohup mailpit > /dev/null 2>&1 &
        echo "Mailpit iniciado: UI en http://localhost:8025, SMTP en puerto 1025"
    else
        echo "Mailpit ya está corriendo"
    fi
else
    echo "ADVERTENCIA: Mailpit no está instalado"
fi

# Iniciar Redis en background (puerto :6379)
if command -v redis-server &> /dev/null; then
    if ! pgrep -x redis-server > /dev/null; then
        redis-server --daemonize yes --bind 127.0.0.1 --port 6379
        echo "Redis iniciado en 127.0.0.1:6379"
    else
        echo "Redis ya está corriendo"
    fi
else
    echo "ADVERTENCIA: Redis no está instalado"
fi
