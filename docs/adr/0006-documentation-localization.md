# ADR 0006: Documentation localization

- **Status:** Accepted
- **Date:** 2026-12-08

## Context

The Ostrel documentation is written in English. Localized versions are wanted in French, Spanish, Italian, German and Brazilian Portuguese. The documentation site generator is not chosen yet, so the source layout must not depend on a specific tool.

## Decision

### Languages

| Language | Locale | Directory | Role |
|---|---|---|---|
| English | `en` | `docs/` (root) | Source of truth |
| French | `fr` | `docs/fr/` | Translation |
| Spanish | `es` | `docs/es/` | Translation |
| Italian | `it` | `docs/it/` | Translation |
| German | `de` | `docs/de/` | Translation |
| Brazilian Portuguese | `pt-BR` | `docs/pt-br/` | Translation |

Locale codes follow [BCP 47][bcp47][^bcp47]. Directory names are lowercase.

### Layout

English pages live at the root of `docs/`. Each translation mirrors the English tree under its locale directory, with identical file names:

```
docs/
├─ getting-started.md
├─ fr/
│  └─ getting-started.md
├─ es/
│  └─ getting-started.md
└─ ...
```

The project `README.md` is the only exception: the English version stays at the repository root, and its translations live in `docs/<locale>/README.md`.

This "root locale plus locale directories" layout is the one used natively by [VitePress i18n][vitepress-i18n], and can be adapted to other generators.

### Scope

- **Translated:** user documentation (guides, reference, cookbook).
- **English only:** contributor and design documents (`architecture.md`, `roadmap.md`, `adr/`), and the changelog.

### Rules

1. A change is always made in English first. Translations follow, in the same pull request or a later one.
2. A missing translation is acceptable: the English page is the fallback.
3. Each translated page declares, as an HTML comment on its first line, the content of the English page it translates, as the Git blob hash given by `git rev-parse --short=12 HEAD:README.md`:

   ```markdown
   <!-- source_blob: 1a2b3c4d5e6f -->
   ```

   A blob hash depends on the content only: unlike a commit hash, it survives a rewritten history, and a page can be translated in the commit that changes it.

   An HTML comment is used rather than YAML front matter because GitHub renders front matter as a visible table, while comments stay hidden on every renderer.

4. A CI check compares `source_blob` with the blob hash of the English page and reports outdated translations. It warns and does not block merges.
5. Code samples, identifiers, attribute names and configuration keys are never translated.

### Site pages

The documentation site requires YAML front matter on its pages. Their `source_blob` is declared there instead of in an HTML comment ([ADR 0020](0020-documentation-site.md)).

## Consequences

- Translators work on plain Markdown, without tooling lock-in.
- Outdated translations are detected automatically instead of silently diverging.
- The documentation site generator must declare the six locales above. It is chosen in [ADR 0020](0020-documentation-site.md).

[^bcp47]: BCP 47 is the IETF standard for language tags, such as `fr` or `pt-BR`.

[bcp47]: https://www.rfc-editor.org/info/bcp47
[vitepress-i18n]: https://vitepress.dev/guide/i18n
