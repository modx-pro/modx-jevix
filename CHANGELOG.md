# Changelog

Format: [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
Versioning: [Semantic Versioning](https://semver.org/spec/v2.0.0.html)

## [Unreleased]

## [1.7.0-pl] - 2026-12-15

### Added

- MODX Revolution 3.x support in the same package and repository (dual-mode build; CI build-smoke on MODX 3.2.4 alongside 2.8.8; the MODX 2-built release package installs and runs on MODX 3).

## [1.6.0-pl] - 2026-12-15

### Added

- `JevixFilter` plugin filtering configured resource fields/TVs through Jevix on save (`OnBeforeDocFormSave`/`OnDocFormSave`), with field list and preset controllable via plugin properties (recursion-safe by idempotent filtering).

## [1.5.0-pl] - 2026-12-15

### Added

- Preset configurations (`comments`, `strict`) selectable via the `preset` snippet property or the `jevix_preset` system setting (registered by the package); explicit properties always win over the preset. `article` is the shipped defaults themselves.

## [1.4.0-pl] - 2026-12-15

### Added

- Default config: table `caption`/`colgroup`/`col` and cell `colspan`/`rowspan`/`scope` are now preserved; formatted tables no longer get stray `<br>` inside sections.
- YouTube embeds now also convert watch URLs with parameters before `v=` (including `&amp;` separators), `/shorts/` and `/embed/` URLs, `music.`/`m.` subdomains, schemeless URLs, fragment/query tails, and `<video>` tags with attributes.

## [1.3.3-pl] - 2026-12-15

### Added

- Transport packages are built with production dependencies installed (`composer install` at build time); unit tests and CI (lint/unit/build-smoke/release) added.
- Link attributes `target` and `rel` are now allowed by default.

### Changed

- Jevix core is now maintained as the `modx-pro/jevix` composer package (v1.2.9) with PHP 8 fixes; the abandoned `agelxnash/jevix` dependency is gone.
- Configuration is applied once in the constructor; `preProcess`/`postProcess` hooks are wired in.
- Default `rel` for links is `noopener noreferrer` (author-provided values are merged by the core for `target="_blank"`); obsolete `img` attributes (`align`/`hspace`/`vspace`) are dropped; YouTube embeds use modern iframe attributes.

### Fixed

- PHP 8 incompatibilities in the wrapper and the snippet: snippet options are merged over properties, zero input is no longer dropped, parse errors fail closed.
- Default config: `blockquote` and table sections (`thead`/`tbody`/`tfoot`) are preserved instead of being stripped.
- Repeated processing no longer double-encodes ampersands in links and titles.

### Security

- Entity-obfuscated `javascript:` URLs (e.g. `jav&#97;script:`, `java&Tab;script:`) are rejected by the core URL validation (core 1.2.8).

## [1.3.2-pl] - 2019-03-29

- Updated Jevix core to version 1.2.4.
- Fixed processing of relative links without leading dot or slash.

## [1.3.1-pl] - 2019-03-25

- Updated Jevix core to version 1.2.3.
- Fixed punctuation signs at the end of auto-generated link.

## [1.3.0-pl] - 2019-03-20

- Added `agelxnash/jevix` as composer dependency.
- PSR-2 code refactor.
- No more "Jevix" category in manager.
- Requires PHP 5.4+

## [1.2.2-pl] - 2015-12-13

- Added new parameter `escapeTags`, disabled by default.

## [1.2.1-pl] - 2013-12-23

- Improved default `cfgSetAutoPregReplace` for support of YouTube https.

## [1.2.0-pl2] - 2013-12-21

- Fixed the punctuation at the end of the link.
- Fixed nested tags in a preformatted blocks.
- Support for MODX tags in a preformatted blocks.
- Improved checking of urls.
- Main class refactor.

## [1.1.1] - 2012-12-25

- Fixed errors handling

## [1.1.0] - 2012-11-28

- Updated Jevix class from LiveStreet CMS
- New parameter `cfgSetTagBlockType` for tags which do not need to insert `<br>` after.
- New parameter `cfgSetAutoPregReplace` for auto replace with support of regular expressions.
- Tuned default properties, enabled tables.
- Links are now supports modx tags, e.g. `[[~1]]`, `[[+link]]`

## [1.0.0] - 2012-08-29

- Initial release.
