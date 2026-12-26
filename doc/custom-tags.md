# Custom tags: the Exponential Platform custom tag library

Exponential Platform Legacy 4.6 uses the Exponential Platform custom tag library,
[`se7enxweb/exponential-platform-custom-tags-bundle`](https://github.com/se7enxweb/exponential-platform-custom-tags-bundle) on its branch **4.x** (Symfony 5.4,
PHP 7.4 or later). It adds ready-made rich text custom tags with typed attributes, nesting rules, translated
labels (English and German) and accessible Twig templates, and writes the rich text (`ibexa_fieldtype_richtext`) and Online Editor
configuration for them. Editors find the tags in the custom tag group of the CKEditor 5 toolbar.

This project requires the bundle (Symfony Flex registers it when the project is created); the settings are in `config/packages/exponential_platform_custom_tags.yaml`.

## The tags

| Tag | Inline | What it is |
| --- | --- | --- |
| `callout` | no | A highlighted note: info, tip, warning, danger or success, with an optional title |
| `collapsible_section` | no | A section that opens and closes (`details`/`summary`); stored alias `Ausklappbarer_Textabschnitt` |
| `video_player` | no | A YouTube or Vimeo video behind a consent facade: nothing loads from the video host until the visitor agrees |

`tag_set: all` offers every tag of the library, `enabled` and `disabled` change the set, and `library_paths` adds
your own tags. Templates are `@ibexadesign/custom_tags/<id>.html.twig` and can be overridden in your theme.

## What the library checks

- Values of library tags are checked by type when content is saved: numbers and their range, text length, link
  schemes (no `javascript:`), options, colors, dates and nesting. Messages name the tag and the line.
- Stored content is never rewritten. A tag you disable still renders where it is used.
- Tags outside the library are left to the platform's own rich text rules.

## Tools

```bash
bin/console exponential:custom-tags:list            # the library and what the editor offers
bin/console exponential:custom-tags:list --json     # the library as a manifest, for the parity check
bin/console exponential:custom-tags:draft --manifest=<file> --output=var/custom-tags-drafts
bin/console exponential:custom-tags:parity --manifest=<file>
```

## The Exponential 6 kernel library

Exponential Platform Legacy runs the Exponential 6 kernel next to the platform. The kernel has its own custom tag library
(`content.ini`, the legacy Online Editor and the admin4 editor), which arrives with **kernel 6.0.15**. This line does
not require 6.0.15: its kernel constraint already allows it, so `composer update` brings it in when it is released.
Until then the legacy administration keeps the custom tags it has today.

The two libraries have separate definitions and never read each other's configuration. They share tag ids,
attribute names, attribute types and markup, so content converted from the legacy rich text renders the same on
both sides. With kernel 6.0.15, `./console exp:customtag:export` and `bin/console exponential:custom-tags:parity`
keep them in step.

## Releases

This line's releases come out before the Exponential 6.0.15 kernel release and require no particular kernel version.

## More

- [Installing and configuring](https://github.com/se7enxweb/exponential-platform-custom-tags-bundle/blob/4.x/doc/eng-us/index.md), [the library](https://github.com/se7enxweb/exponential-platform-custom-tags-bundle/blob/4.x/doc/eng-us/library.md),
  [tooling](https://github.com/se7enxweb/exponential-platform-custom-tags-bundle/blob/4.x/doc/eng-us/tooling.md)
- Deutsch: [Custom Tags](ger-de/custom-tags.md)
