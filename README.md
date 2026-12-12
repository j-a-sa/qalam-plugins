# Qalam official plugins

Plugins by Jumaat Alamal for [Qalam](https://qalamcms.com). Each folder under `plugins/` is one plugin, published on [market.qalamcms.com](https://market.qalamcms.com).

Copyright 2026 Jumaat Alamal (https://j-a.sa). Everything here is free software under the [GNU General Public License](LICENSE), version 2 or (at your option) any later version, like Qalam itself, and is distributed without any warranty. `tools/build.php` adds the license to every package. The names "Qalam" and "قلم" and the Qalam logo are trademarks of Jumaat Alamal; see https://qalamcms.com/license.

## Build marketplace packages

```
php tools/build.php                 # every plugin
php tools/build.php qalam-forms     # one plugin
```

ZIPs land in `dist/` (tests are left out). Upload each one under its item in the developer portal.

## Test inside Qalam

```
php tools/sync.php C:\path\to\qalam
cd C:\path\to\qalam
php vendor/bin/pest plugins
```

`sync.php` copies every plugin into Qalam's `plugins/` folder (ignored by Qalam's git). Tests require Qalam 1.0 or newer.
