# E-Mail-Versand

Tragen Sie in `.env.local` unter `MAILER_DSN` Ihren Mailserver ein, bevor die Website in Betrieb geht. Ohne diesen Wert
bricht der Versand im Produktivbetrieb mit einer Fehlermeldung ab, die die Einstellung nennt. In der
Entwicklungsumgebung und in Tests wird keine E-Mail verschickt, solange Sie den Wert nicht setzen.

Der Wert `null://null` verwirft jede E-Mail, ohne einen Fehler zu melden. Verwenden Sie ihn nur für die Entwicklung.
