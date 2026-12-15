Changelog for Jevix.

1.4.0 pl
==============
- Default config: table caption/colgroup/col and cell colspan/rowspan/scope are now preserved; formatted tables no longer get stray <br> inside sections.
- YouTube embeds now also convert watch URLs with parameters before v=, /shorts/ and /embed/ URLs, music./m. subdomains, schemeless URLs, and <video> tags with attributes.

1.3.3 pl
==============
- Jevix core is now maintained as the modx-pro/jevix composer package (v1.2.8) with PHP 8 fixes; the abandoned agelxnash/jevix dependency is gone. Repeated processing no longer double-encodes ampersands in links, and entity-obfuscated javascript: URLs are rejected.
- Fixed PHP 8 incompatibilities in the wrapper and the snippet: snippet options are merged over properties, zero input is no longer dropped, parse errors fail closed.
- Configuration is applied once in the constructor; pre/postProcess hooks are wired in.
- Default config fixes: blockquote and tbody are preserved, links get rel="noopener noreferrer" by default (target is allowed), obsolete img attributes (align/hspace/vspace) are dropped, YouTube embeds use modern iframe attributes.
- Transport packages are built with production dependencies installed (composer install at build time); unit tests and CI (lint/unit/build-smoke/release) added.

1.3.2 pl
==============
- Updated Jevix core to version 1.2.4.
- Fixed processing of relative links without leading dot or slash.

1.3.1 pl
==============
- Updated Jevix core to version 1.2.3.
- Fixed punctuation signs at the end of auto-generated link.

1.3.0 pl
==============
- Added "agelxnash/jevix" as composer dependency.
- PSR-2 code refactor.
- No more "Jevix" category in manager.
- Requires PHP 5.4+

1.2.2 pl
==============
- Added new parameter escapeTags, disabled by default.

1.2.1 pl
==============
- Improved default cfgSetAutoPregReplace for support of YouTube https.

1.2.0 pl2
==============
- Fixed the punctuation at the end of the link.
- Fixed nested tags in a preformatted blocks.
- Support for MODX tags in a preformatted blocks.
- Improved checking of urls.
- Main class refactor.

1.1.1
==============
- Fixed errors handling

1.1.0
==============
- Updated Jevix class from LiveStreet CMS
- New parameter cfgSetTagBlockType for tags which do not need to insert <br> after.
- New parameter cfgSetAutoPregReplace for auto replace with support of regular expressions.
- Tuned default properties, enabled tables.
- Links are now supports modx tags, e.g. [[~1]], [[+link]]

1.0.0
==============
- Initial release.