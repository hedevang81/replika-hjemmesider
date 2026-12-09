# REPLIKA – hjemmesider

Kildefilerne til replikapartyband.dk, replikaunplugged.dk (mappen `site/unplugged`) og Backstage (`site/medlemmer`).

Alt under `site/` udrulles automatisk til Simply via FTP, når der kommer ændringer på `main`
(se `.github/workflows/deploy.yml`). Kun ændrede filer sendes; filer på serveren, som ikke ligger her,
røres ikke.

Bliver **aldrig** lagt her og **aldrig** overskrevet på serveren:
Backstage-data (`medlemmer/data/`), `kalender-config.php`, `medlemmer-config.php`, invitationskoder og nøgler.
