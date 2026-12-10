# ADR 0020: Documentation site

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

Users only have the README, and ADRs that explain decisions rather than usage. A documentation site is needed, in the six languages of [ADR 0006](0006-documentation-localization.md), hosted for free on [GitHub Pages][github-pages].

GitHub Pages publishes static files. Something must build them from Markdown. The same small site, with a page missing in five languages, was built with [Starlight][starlight] 0.43 and [VitePress][vitepress] 1.6:

| | Starlight | VitePress |
|---|---|---|
| Last stable version | November 2026 | August 2025, 2.0 in alpha |
| Page without translation | English content, with a notice in the language of the reader | `404` |
| Interface in the six languages | Provided | To translate |
| Footnotes | Yes | With an extension |
| Links between `.md` files | Not converted | Converted |
| Search | One index per language, no external service | Local |

Not tested:

- Jekyll, built into GitHub Pages, has no supported plugin for languages, and stays on version 3.10.
- Docusaurus keeps translations in its own tree, unlike ADR 0006.
- MkDocs relies on a third-party plugin for languages.

## Decision

### Generator and hosting

The site is built with Starlight and published on GitHub Pages, at `https://ostrel-php.github.io/ostrel/`. A GitHub Actions workflow builds it for every pull request, and publishes it for every push to `main`.

Missing translations decide: with six languages some are always late, and ADR 0006 makes the English page the fallback.

### Layout

```
docs/                  # English pages
docs/<locale>/         # translations, same file names
docs/adr/, architecture.md, roadmap.md
website/               # Starlight project: configuration, styles, dependencies
```

- The pages stay where ADR 0006 puts them, readable on GitHub.
- The design documents and the READMEs are not part of the site, which links to them on GitHub.

### Pages

Starlight requires a title, in YAML front matter. Translations declare the page they translate in the same block:

```markdown
---
title: Démarrer
source_blob: 1a2b3c4d5e6f
---
```

The READMEs keep the HTML comment of ADR 0006, since GitHub shows front matter as a table.

Links between pages are relative links to `.md` files, which work on GitHub. The build converts them to the addresses of the site, and fails on a broken link.

### Versions

The site documents the last version. Several versions may be needed after 1.0.

### Tooling

Node.js runs in Docker Compose, like PHP: `make docs` serves the site locally, `make docs-build` builds it and checks the links. The lock file of `website/` is committed. The Composer package does not contain `docs/` nor `website/`.

## Consequences

- Users find guides in their language, or in English while a translation is missing.
- The repository gets a JavaScript toolchain, used for the documentation only.
- Starlight is in 0.x versions: upgrades may need changes in `website/`, not in the pages.
- The site is public as soon as GitHub Pages is enabled.

[github-pages]: https://docs.github.com/en/pages
[starlight]: https://starlight.astro.build/
[vitepress]: https://vitepress.dev/
