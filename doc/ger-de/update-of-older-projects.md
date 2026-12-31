# Ältere Projekte aktualisieren: Exponential Platform Legacy 5.0

Diese Seite ist die deutsche Fassung des Abschnitts "Updating an older project" der [Installationsanleitung](../../INSTALL.md#17-updating-the-codebase).

Arbeiten Sie in einer Kopie des Projekts (Entwicklung oder Test), nicht auf dem Live-Server, und bringen Sie das
Ergebnis mit Git auf den Live-Server.

Die Pakete älterer Projekte sind durch ihre Nachfolger von `se7enxweb` ersetzt. Bei `composer update` nimmt Symfony
Flex deshalb die Dateien der alten Pakete aus dem Projekt und schreibt die der neuen hinein. Dabei ändert es `.env`,
`.gitignore`, `config/bundles.php` und weitere Dateien, und eigene Einträge können verloren gehen.
Das betrifft Projekte, die mit v5.0.3.11 oder älter angelegt wurden.
Zeigt `git status` in Schritt 2 nur `composer.lock` und `symfony.lock`, wurde nichts ersetzt: Lassen Sie die Schritte 3
und 4 aus.

1. Committen Sie Ihre eigenen Dateien, aber keine Datenbanken und keine hochgeladenen Dateien. Übernehmen Sie dann die
   Anforderungen der neuen Version in Ihre `composer.json` und committen Sie auch das. Lassen Sie Namen weg, die es in Ihrem
   Projekt nicht gibt: Meldet Git "pathspec ... did not match", hat es nichts getan. Wiederholen Sie den Befehl dann
   ohne diesen Namen.
   ```bash
   git status
   git add .env .env.dev .gitignore composer.json composer.lock symfony.lock config src templates assets translations
   git commit -m "Vor der Aktualisierung"
   # composer.json bearbeiten
   git commit -m "composer.json der neuen Version" composer.json
   ```
2. Aktualisieren Sie, vorerst ohne die Skripte, und sehen Sie sich die Änderungen an:
   ```bash
   composer update --no-scripts
   git status
   git diff
   ```
3. Holen Sie Ihre Dateien zurück. Damit gilt auch wieder Ihr eigenes `APP_SECRET`: Flex hängt ein weiteres an das Ende
   von `.env` an, und das letzte zählt. Lassen Sie auch hier Namen weg, die es in Ihrem Projekt nicht gibt: Meldet Git
   "pathspec ... did not match", hat es nichts zurückgeholt. Wiederholen Sie den Befehl dann ohne diesen Namen.
   ```bash
   git checkout HEAD -- .env .env.dev .gitignore config src
   ```
4. Von den neuen Dateien braucht das Projekt nur `config/packages/synergy.yaml`. Lassen Sie sich die übrigen anzeigen (in
   Bash):
   ```bash
   new='assets config public/favicon.ico public/favicon.png src templates translations :!config/packages/synergy.yaml'
   git ls-files --others --exclude-standard -- $new
   ```
   Verschieben Sie sie dann in einen Ordner neben dem Projekt:
   ```bash
   to=../added-by-the-update/$(date +%Y%m%d-%H%M%S)
   git ls-files -z --others --exclude-standard -- $new | while IFS= read -r -d '' f; do
       mkdir -p "$to/$(dirname "$f")" && mv "$f" "$to/$f"
   done
   ```
5. Schieben Sie den alten Cache beiseite, prüfen Sie die Konsole, lassen Sie die Skripte laufen, bauen Sie das
   Frontend und öffnen Sie eine Seite der Website:
   ```bash
   mv var/cache/prod var/cache/prod.before-update
   php bin/console list
   composer install
   yarn install
   yarn build
   yarn ibexa:build
   php bin/console cache:clear
   ```
   Wenn alles stimmt, committen Sie:
   ```bash
   git add .env .env.dev .gitignore composer.json composer.lock symfony.lock config src templates assets translations
   git commit -m "Pakete aktualisiert"
   ```
6. Holen Sie das Ergebnis auf dem Live-Server mit Git. `symfony.lock` kommt dabei mit, deshalb lässt Flex Ihre Dateien
   dort in Ruhe. Während die Pakete ersetzt werden, kann die Website nicht arbeiten. Schalten Sie deshalb vorher in
   den Wartungsmodus:
   ```bash
   git pull
   composer install --no-scripts
   mv var/cache/prod var/cache/prod.before-update
   composer install
   yarn install
   yarn build
   yarn ibexa:build
   php bin/console cache:clear
   git status
   ```
