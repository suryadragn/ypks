#!/bin/bash
# Render manual book: Markdown -> HTML (pandoc) -> PDF (WebKit bawaan macOS lewat build/html2pdf.swift) + DOCX (pandoc).
# Pakai: ./build.sh manual-book-rapat-online cover-rapat-online
set -euo pipefail
cd "$(dirname "$0")"
NAMA=$1; COVER=${2:-}
ARG=(); [ -n "$COVER" ] && ARG=(--include-before-body "build/$COVER.html")
pandoc "$NAMA.md" -s --toc --toc-depth=2 --embed-resources --resource-path=. -c build/style.css "${ARG[@]}" -o "build/$NAMA.html"
# Alat cetak dikompilasi sekali (cache di TMPDIR), diulang bila sumbernya berubah.
# (Di dalam folder sendiri: WebKit membuat folder cache bernama sama dengan program di TMPDIR.)
ALAT="${TMPDIR:-/tmp}/ypks-manual-book/html2pdf"
if [ ! -x "$ALAT" ] || [ build/html2pdf.swift -nt "$ALAT" ]; then
  mkdir -p "$(dirname "$ALAT")"
  swiftc -O -o "$ALAT" build/html2pdf.swift
fi
"$ALAT" "$PWD/build/$NAMA.html" "$PWD/$NAMA.pdf" >/dev/null
pandoc "$NAMA.md" --toc --resource-path=. -o "$NAMA.docx"
echo "OK: $NAMA.pdf ($(pdfinfo "$NAMA.pdf" 2>/dev/null | awk '/^Pages/{print $2}') hlm), $NAMA.docx"
