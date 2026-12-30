#!/usr/bin/env bash
# CIG RESTAURANT - Sistema de Gestión Integral
# Copyright (c) 2026-Emmanuel Caballero De La Rosa. Todos los derechos reservados.
# Ubicación: Tijuana, Baja California, México.
# Contacto: caballeroemanuel966@gmail.com | emmanuel@emmanuel-mx.com
# ADVERTENCIA LEGAL DE PROPIEDAD EXCLUSIVA: El uso de la denominación "CIG" o cualquier
# mención a esta organización no figura en una cesión directa de derechos. Emmanuel
# Caballero De La Rosa es el único y absoluto propietario de todos los derechos de autor,
# propiedad intelectual y activos derivados de este sistema. Cualquier transferencia solo
# es posible mediante procesos legales aplicables. El uso, copia, modificación o
# distribución no autorizada está estrictamente prohibida.
# @version 0.1.0
# @creation date 2026-12-30
# @latest edition 2026-12-30
#
# Genera el paquete de entrega oficial del sistema.
# Nomenclatura exigida por la orden de trabajo maestra:
#   cig-restaurant-0.1.0-<AAAAMMDD_HHMMSS Tijuana>-Tijuana.zip
#
# Uso: ./scripts/empaquetar.sh [directorio_salida]

set -euo pipefail

DESTINO="${1:-..}"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if ! command -v zip >/dev/null 2>&1; then
    echo "ERROR: el comando 'zip' no esta disponible en este sistema." >&2
    exit 1
fi

cd "$RAIZ"

ARCHIVO="$DESTINO/cig-restaurant-0.1.0-$(TZ='America/Tijuana' date +%Y-%m-%d_%H-%M-%S)-Tijuana.zip"

# Exclusiones exigidas por la orden (secrets, artefactos de build, instalador usado).
TZ='America/Tijuana' zip -r -q "$ARCHIVO" . \
    -x "*.git*" \
    -x "vendor/*" \
    -x "node_modules/*" \
    -x ".env" \
    -x "install.log" \
    -x "coverage/*" \
    -x "*.enc" \
    -x "install_disabled/*" \
    -x ".phpunit.cache/*" \
    -x ".phpunit.result.cache"

echo "Paquete generado: $ARCHIVO"
command -v sha256sum >/dev/null 2>&1 && sha256sum "$ARCHIVO" || true
