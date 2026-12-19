#!/usr/bin/env sh
# Compile the manuscript reproducibly with TeX Live in Docker (same sources compile on Overleaf):
#   sh paper/build.sh
set -e
cd "$(dirname "$0")"
docker build -q -t covertype-paper . >/dev/null
MSYS_NO_PATHCONV=1 docker run --rm -v "$(pwd):/paper" -w /paper covertype-paper sh -c '
  pdflatex -interaction=nonstopmode main >/dev/null; bibtex main >/dev/null
  pdflatex -interaction=nonstopmode main >/dev/null
  pdflatex -interaction=nonstopmode main | grep -E "Output written|Error|undefined|Overfull" || true
  cp main.pdf Journal_Manuscript.pdf'
