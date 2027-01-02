# Speicher für Composer und die Konsole

English: [INSTALL.md](../../INSTALL.md#memory-for-composer-and-the-console)

Stellen Sie das ein, bevor Sie das Projekt anlegen. Sonst kann Composer abbrechen, während es den Cache aufbaut, und das
Projekt bleibt unvollständig. Auf der Kommandozeile benutzt PHP in vielen Installationen eine eigene `php.ini`. So finden
Sie die Datei:

```bash
php --ini
```

Der Pfad steht hinter „Loaded Configuration File“. PHP 8.5 gibt ihn in Anführungszeichen aus; lassen Sie diese weg, wenn
Sie die Datei öffnen. Tragen Sie dort ein:

```ini
memory_limit = 2G
```

`-1`, also ohne Grenze, geht auch. Der Webserver braucht diesen Wert nicht.

`COMPOSER_MEMORY_LIMIT=-1` reicht auf dieser Linie nicht: Es gilt nicht für die Konsolenbefehle, die Composer startet.

**Ist `composer create-project` schon wegen zu wenig Speicher abgebrochen?** Stellen Sie den Wert ein, wechseln Sie in den
Ordner des Projekts und führen Sie `composer install` aus. Das holt die fehlenden Schritte nach.
