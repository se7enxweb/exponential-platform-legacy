# Die Rezepte neu installieren

Kopieren Sie die Zeile `APP_SECRET` aus `.env` nach `.env.local`, bevor Sie die Rezepte mit
`composer recipes:install --force` neu installieren. Sonst wird die Zeile entfernt und ein neues Geheimnis erzeugt:
Früher ausgestellte Web-Tokens gelten nicht mehr, und `cache:clear` bricht ab, bis Sie `var/cache` geleert haben.

Kopieren Sie auch die Zeilen `APP_ENV`, `MAILER_DSN` und `MESSENGER_TRANSPORT_DSN`, wenn Sie sie geändert haben. Sie
werden ebenfalls entfernt, und Ihre Werte gelten dann nicht mehr.

Wenn Sie Ihre eigene Datei `config/packages/messenger.yaml` behalten, kopieren Sie die Zeile `MESSENGER_TRANSPORT_DSN`
in jedem Fall. Sonst brechen Befehle, die diese Einstellung lesen, mit `Environment variable not found` ab.
