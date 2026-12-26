# Custom Tags: die Custom-Tag-Bibliothek von Exponential Platform

Exponential Platform Legacy 4.6 verwendet die Custom-Tag-Bibliothek von Exponential Platform,
[`se7enxweb/exponential-platform-custom-tags-bundle`](https://github.com/se7enxweb/exponential-platform-custom-tags-bundle) auf ihrem Branch **4.x** (Symfony 5.4,
PHP 7.4 oder neuer). Sie bringt fertige Rich-Text-Custom-Tags mit typisierten Attributen,
Verschachtelungsregeln, übersetzten Beschriftungen (Englisch und Deutsch) und barrierefreien Twig-Templates und
schreibt die Rich-Text- (`ibexa_fieldtype_richtext`) und Online-Editor-Konfiguration dafür. Redakteure finden die Tags in der Custom-Tag-Gruppe der CKEditor-5-Werkzeugleiste.

Dieses Projekt verlangt das Bundle (Symfony Flex registriert es beim Anlegen des Projekts); die Einstellungen stehen in `config/packages/exponential_platform_custom_tags.yaml`.

## Die Tags

| Tag | Inline | Was er ist |
| --- | --- | --- |
| `callout` | nein | Ein hervorgehobener Hinweis: info, tip, warning, danger oder success, mit optionalem Titel |
| `collapsible_section` | nein | Ein Abschnitt zum Auf- und Zuklappen (`details`/`summary`); gespeicherter Alias `Ausklappbarer_Textabschnitt` |
| `video_player` | nein | Ein YouTube- oder Vimeo-Video hinter einer Einwilligungsfassade: Vom Videoanbieter lädt nichts, bevor der Besucher zustimmt |

`tag_set: all` bietet jeden Tag der Bibliothek an, `enabled` und `disabled` ändern die Auswahl, und `library_paths`
fügt eigene Tags hinzu. Die Templates sind `@ibexadesign/custom_tags/<id>.html.twig` und lassen sich im eigenen Theme
überschreiben.

## Was die Bibliothek prüft

- Werte von Bibliothekstags werden beim Speichern nach Typ geprüft: Zahlen und ihr Bereich, Textlänge, Link-Schemata
  (kein `javascript:`), Optionen, Farben, Datumswerte und Verschachtelung. Meldungen nennen den Tag und die Zeile.
- Gespeicherte Inhalte werden nie umgeschrieben. Ein abgeschalteter Tag wird dort, wo er steht, weiter dargestellt.
- Tags außerhalb der Bibliothek folgen den eigenen Rich-Text-Regeln der Plattform.

## Werkzeuge

```bash
bin/console exponential:custom-tags:list            # die Bibliothek und was der Editor anbietet
bin/console exponential:custom-tags:list --json     # die Bibliothek als Manifest, für die Paritätsprüfung
bin/console exponential:custom-tags:draft --manifest=<datei> --output=var/custom-tags-drafts
bin/console exponential:custom-tags:parity --manifest=<datei>
```

## Die Bibliothek des Exponential-6-Kernels

Exponential Platform Legacy betreibt den Exponential-6-Kernel neben der Plattform. Der Kernel hat eine eigene Custom-Tag-Bibliothek
(`content.ini`, der klassische Online-Editor und der admin4-Editor), die mit **Kernel 6.0.15** kommt. Diese Linie
verlangt 6.0.15 nicht: Ihre Kernel-Bedingung erlaubt die Version bereits, sodass `composer update` sie bei ihrer
Veröffentlichung mitbringt. Bis dahin behält die klassische Administration ihre heutigen Custom Tags.

Die beiden Bibliotheken haben getrennte Definitionen und lesen nie die Konfiguration der anderen. Sie teilen Tag-IDs,
Attributnamen, Attributtypen und Markup, sodass aus dem klassischen Rich Text konvertierte Inhalte auf beiden Seiten
gleich aussehen. Mit Kernel 6.0.15 halten `./console exp:customtag:export` und
`bin/console exponential:custom-tags:parity` sie im Gleichschritt.

## Veröffentlichungen

Die Versionen dieser Linie erscheinen vor der Kernel-Version Exponential 6.0.15 und verlangen keine bestimmte
Kernel-Version.

## Mehr

- [Installieren und konfigurieren](https://github.com/se7enxweb/exponential-platform-custom-tags-bundle/blob/4.x/doc/ger-de/index.md), [die Bibliothek](https://github.com/se7enxweb/exponential-platform-custom-tags-bundle/blob/4.x/doc/ger-de/bibliothek.md),
  [Werkzeuge](https://github.com/se7enxweb/exponential-platform-custom-tags-bundle/blob/4.x/doc/ger-de/werkzeuge.md)
- English: [Custom tags](../custom-tags.md)
