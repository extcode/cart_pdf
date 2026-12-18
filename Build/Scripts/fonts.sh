#!/usr/bin/env bash
#
# Generates the fonts of tecnickcom/tc-lib-pdf-font, if they are missing.
# cart_pdf ships no fonts, projects generate them the same way, see
# Documentation/Administrator/Fonts.
#
# Usage:
#   Build/Scripts/fonts.sh

source "$(dirname "${BASH_SOURCE[0]}")/common.sh"

FONT_PACKAGE=".Build/vendor/tecnickcom/tc-lib-pdf-font"

if [ -f "${FONT_PACKAGE}/target/fonts/core/helvetica.json" ]; then
    exit 0
fi

runPhp "${FONT_PACKAGE}/util/build_fonts.php"
