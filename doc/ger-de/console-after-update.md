# Wenn die Konsole nach einem Update stehen bleibt

Zwei Dinge können jeden Befehl anhalten, auch `cache:clear`.

**1. Der Container von vor dem Update.** Im Produktivbetrieb startet die Konsole mit dem Container, der vor dem Update
gebaut wurde. Er kann eine neue Klasse mit den alten Argumenten aufrufen. Die Meldung nennt dann eine Klasse und ein
Argument:

```
AuditUserDatabaseCommand::__construct(): Argument #3 ($gateway) must be of type …
```

Verschieben Sie den alten Container. Der nächste Befehl baut einen neuen:

```bash
mv var/cache/prod var/cache/prod.old
php bin/console cache:clear --env=prod
```

Laden Sie danach PHP neu (PHP-FPM, Apache oder Exponential Velocity), denn ein laufendes PHP behält den alten Code.

**2. Eine fehlende Zeile in `config/bundles.php`.** Seit Core v6.0.0.7 ersetzt das Paket
`se7enxweb/jms-translation-bundle` das Paket `ibexa/jms-translation-bundle`. Während Composer die beiden austauscht, kann
Symfony Flex die Zeile des Bundles entfernen. Die Meldung lautet:

```
There is no extension able to load the configuration for "jms_translation"
```

Tragen Sie die Zeile wieder ein und verschieben Sie dann den Container wie oben:

```php
JMS\TranslationBundle\JMSTranslationBundle::class => ['all' => true],
```
