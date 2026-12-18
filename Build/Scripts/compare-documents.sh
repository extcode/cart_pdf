#!/usr/bin/env bash
#
# Compares the documents rendered by the functional tests with the reference
# images in Tests/Functional/Fixtures/Documents, page by page. Run the
# functional tests first.
#
# A page differs, if more than MAX_DIFFERENT_PIXELS pixels differ in brightness
# by more than THRESHOLD. The threshold tolerates the different anti-aliasing
# of poppler versions. The differences are marked in red in
# .Build/test-artifacts/pdf-diff.
#
# Usage:
#   Build/Scripts/compare-documents.sh            compare the documents
#   Build/Scripts/compare-documents.sh --update   replace the reference images
#
# Environment variables used as overrides:
#   PDFTOPPM_BIN          pdftoppm binary to use (poppler), defaults to "pdftoppm"
#   PDFINFO_BIN           pdfinfo binary to use (poppler), defaults to "pdfinfo"
#   MAGICK_BIN            ImageMagick binary to use, defaults to "magick" (version 7)
#                         or "convert" (version 6)
#   THRESHOLD             tolerated difference in brightness, defaults to "25%"
#   MAX_DIFFERENT_PIXELS  tolerated number of different pixels, defaults to "10"
#   SUBSTITUTE_FONTS_PATH directory of the TeX Gyre fonts, defaults to the one of the
#                         Ubuntu package fonts-texgyre

source "$(dirname "${BASH_SOURCE[0]}")/common.sh"

PDFTOPPM_BIN="${PDFTOPPM_BIN:-pdftoppm}"
PDFINFO_BIN="${PDFINFO_BIN:-pdfinfo}"
MAGICK_BIN="${MAGICK_BIN:-$(command -v magick || echo convert)}"
THRESHOLD="${THRESHOLD:-25%}"
MAX_DIFFERENT_PIXELS="${MAX_DIFFERENT_PIXELS:-10}"
SUBSTITUTE_FONTS_PATH="${SUBSTITUTE_FONTS_PATH:-/usr/share/texmf/fonts/opentype/public/tex-gyre}"

readonly RESOLUTION=72
readonly ARTIFACT_PATH="${PROJECT_ROOT}/.Build/test-artifacts/pdf"
readonly RENDERED_PATH="${PROJECT_ROOT}/.Build/test-artifacts/pdf-pages"
readonly DIFF_PATH="${PROJECT_ROOT}/.Build/test-artifacts/pdf-diff"
readonly REFERENCE_PATH="${PROJECT_ROOT}/Tests/Functional/Fixtures/Documents"

update=false
if [ "${1:-}" = "--update" ]; then
    update=true
fi

if ! compgen -G "${ARTIFACT_PATH}/*.pdf" > /dev/null; then
    echo "No rendered documents in ${ARTIFACT_PATH}, please run the functional tests first." >&2
    exit 1
fi

# The core fonts Helvetica, Times and Courier are not embedded into the PDF,
# poppler renders them with a substitute font found by fontconfig. The
# substitute depends on the fonts of the system, so only the TeX Gyre fonts
# are offered.
configureSubstituteFonts() {
    if [ ! -f "${SUBSTITUTE_FONTS_PATH}/texgyreheros-regular.otf" ]; then
        echo "Missing the TeX Gyre fonts in ${SUBSTITUTE_FONTS_PATH}, install fonts-texgyre or set SUBSTITUTE_FONTS_PATH." >&2
        exit 1
    fi

    local fontconfigPath="${PROJECT_ROOT}/.Build/test-artifacts/fontconfig"
    mkdir -p "${fontconfigPath}"
    cat > "${fontconfigPath}/fonts.conf" <<FONTCONFIG
<?xml version="1.0"?>
<!DOCTYPE fontconfig SYSTEM "fonts.dtd">
<fontconfig>
    <dir>${SUBSTITUTE_FONTS_PATH}</dir>
    <cachedir>${fontconfigPath}/cache</cachedir>
    <alias binding="same"><family>Helvetica</family><prefer><family>TeX Gyre Heros</family></prefer></alias>
    <alias binding="same"><family>Times</family><prefer><family>TeX Gyre Termes</family></prefer></alias>
    <alias binding="same"><family>Courier</family><prefer><family>TeX Gyre Cursor</family></prefer></alias>
</fontconfig>
FONTCONFIG
    export FONTCONFIG_FILE="${fontconfigPath}/fonts.conf"
}

renderPages() {
    local pdf="$1" targetPath="$2"
    local name pageCount page
    name="$(basename "${pdf}" .pdf)"
    pageCount="$("${PDFINFO_BIN}" "${pdf}" | awk '/^Pages:/ { print $2 }')"
    for ((page = 1; page <= pageCount; page++)); do
        "${PDFTOPPM_BIN}" -gray -png -r "${RESOLUTION}" -f "${page}" -l "${page}" -singlefile \
            "${pdf}" "${targetPath}/${name}-page-${page}"
    done
}

configureSubstituteFonts
rm -rf "${RENDERED_PATH}" "${DIFF_PATH}"
mkdir -p "${RENDERED_PATH}" "${DIFF_PATH}"
for pdf in "${ARTIFACT_PATH}"/*.pdf; do
    renderPages "${pdf}" "${RENDERED_PATH}"
done

if [ "${update}" = true ]; then
    rm -rf "${REFERENCE_PATH}"
    mkdir -p "${REFERENCE_PATH}"
    cp "${RENDERED_PATH}"/*.png "${REFERENCE_PATH}/"
    echo "Updated the reference images in ${REFERENCE_PATH}."
    exit 0
fi

# Writes the rendered page with the differences marked in red.
markDifferences() {
    if [ "$(basename "${MAGICK_BIN}")" = "magick" ]; then
        "${MAGICK_BIN}" compare -fuzz "${THRESHOLD}" "$1" "$2" "$3" 2> /dev/null || true
    else
        compare -fuzz "${THRESHOLD}" "$1" "$2" "$3" 2> /dev/null || true
    fi
}

failures=0
for rendered in "${RENDERED_PATH}"/*.png; do
    name="$(basename "${rendered}")"
    reference="${REFERENCE_PATH}/${name}"
    if [ ! -f "${reference}" ]; then
        echo "FAIL ${name}: no reference image, run \"$0 --update\" if the page is new."
        failures=$((failures + 1))
        continue
    fi

    differentPixels="$("${MAGICK_BIN}" "${reference}" "${rendered}" -compose difference -composite \
        -threshold "${THRESHOLD}" -format '%[fx:round(mean*w*h)]' info: 2>&1)" || true
    if ! [[ "${differentPixels}" =~ ^[0-9]+$ ]]; then
        echo "FAIL ${name}: ${differentPixels}"
        failures=$((failures + 1))
    elif [ "${differentPixels}" -gt "${MAX_DIFFERENT_PIXELS}" ]; then
        echo "FAIL ${name}: ${differentPixels} pixels differ"
        markDifferences "${reference}" "${rendered}" "${DIFF_PATH}/${name}"
        failures=$((failures + 1))
    fi
done

for reference in "${REFERENCE_PATH}"/*.png; do
    name="$(basename "${reference}")"
    if [ ! -f "${RENDERED_PATH}/${name}" ]; then
        echo "FAIL ${name}: the page has not been rendered."
        failures=$((failures + 1))
    fi
done

if [ "${failures}" -gt 0 ]; then
    echo "${failures} page(s) differ from the reference images, see ${DIFF_PATH}." >&2
    echo "Run \"$0 --update\" if the changes are intended." >&2
    exit 1
fi

echo "All pages match the reference images."
