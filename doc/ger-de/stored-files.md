# Dateien im Standard-Dateispeicher: Exponential Platform Legacy

Diese Seite ist die deutsche Fassung des Abschnitts "Files in the default file storage" der [Installationsanleitung](../../INSTALL.md#files-in-the-default-file-storage).

Eigener Code kann Dateien mit dem Dienst `League\Flysystem\Filesystem` speichern (`default_filesystem` in
`config/packages/oneup_flysystem.yaml`). Die Plattform selbst benutzt ihn nicht: Hochgeladene Bilder und Dateien liegen
an anderer Stelle.

Neue Projekte bewahren diese Dateien in `var/storage/flysystem/` auf. `cache:clear` lässt diesen Ordner in Ruhe, und Git
ignoriert ihn. Der Webserver muss unterhalb von `var/` schreiben dürfen, und der Ordner gehört in Ihre Sicherung.

Früher angelegte Projekte bewahren sie in `var/cache/<Umgebung>/flysystem/` auf, wo `cache:clear` sie löscht. Eine
Aktualisierung der Pakete mit Composer ändert diese Einstellung nicht. Wenn Sie eine neuere Version dieses Repositorys in
Ihr Projekt übernehmen (`git merge`), ändert sie sich. Verschoben werden die Dateien in keinem der beiden Fälle. Wenn Ihr
Code diesen Dienst benutzt, gehen Sie so vor, während niemand Dateien schreibt, **vor** dem nächsten `cache:clear` und
bevor Sie die neuere Version übernehmen:

1. Kopieren Sie die Dateien (hier für die Produktion; im neuen Ordner wird nichts überschrieben):

   ```bash
   mkdir -p var/storage/flysystem
   cp -Rpn var/cache/prod/flysystem/. var/storage/flysystem/
   ```

   Wurde der alte Cache schon beiseitegelegt, von Composer oder von Hand, liegen die Dateien darin im Ordner
   `flysystem/`, zum Beispiel in `var/cache/prod.before-update-<Zeit>/flysystem/`.
2. Setzen Sie in `config/packages/oneup_flysystem.yaml` den Eintrag
   `location: '%kernel.project_dir%/var/storage/flysystem'`.
3. Steht `/var/` nicht in `.gitignore`, fügen Sie `/var/storage/flysystem/` hinzu.
4. Führen Sie `php bin/console cache:clear --env=prod` aus.
