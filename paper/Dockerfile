# Reproducible LaTeX toolchain for the manuscript (TeX Live 2026 + IEEEtran)
FROM texlive/texlive:latest-medium
RUN tlmgr install ieeetran booktabs listings cite || (tlmgr update --self && tlmgr install ieeetran booktabs listings cite)
WORKDIR /paper
