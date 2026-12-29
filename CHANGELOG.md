# Changelog

## [0.5.5] - 2026-12-29

### Removed
- The "show on the home page" setting. Almanacs stay out of the latest posts; home page lists that select the category show them.

## [0.5.4] - 2026-12-28

### Added
- Settings → Reading: choose the almanac category.
- Posts in its subcategories are almanacs too.
- The directory shows the almanac category's description, banner picture included, above the cards.

## [0.5.3] - 2026-12-27

### Changed
- The separate "Almanaklar" menu is now one entry under Posts. Its list has "Almanak Ekle" (add) and "Almanak Yükle" (upload) buttons.

### Fixed
- Table column headings are visible in the site theme; they showed as an empty white row.

## [0.5.2] - 2026-12-27

### Fixed
- The update notice no longer says the plugin is not tested with your WordPress version: it now carries the "Tested up to" value of the plugin header.

## [0.5.1] - 2026-12-27

### Changed
- README rewritten in English and Turkish: features, installation, things to know, updates and development.
- Badges for the latest release, tests, security checks, requirements and license.

## [0.5.0] - 2026-12-27

### Added
- Images in an almanac open in a lightbox with captions, previous/next and keyboard controls.
- The converter reads the newer page layout: table cards, chart boxes with their data, `data-q` quarters, "Kaynak" filters and "Kapsam" as the period.
- The first image of a converted file becomes the featured image when the post has none.
- The upload results list the parts kept as Custom HTML.

### Changed
- Links between almanac files and old upload addresses also match when file names differ only in Turkish characters or spacing.
- External links in the archive open in a new tab.
- Reading time is cached until the post is saved.

### Fixed
- `\uXXXX` escapes in chart and archive data are decoded.

Thanks to Efe-Ulas (#1).

## [0.4.5] - 2026-12-27

### Changed
- The year's almanacs ("2026 Almanakları") are listed under the title, open, instead of at the end. Editors also see unpublished ones there, labelled.
- The list groups by year the same way the directory does, so almanacs without a year in their details are included.

## [0.4.4] - 2026-12-27

### Changed
- The list at the bottom is headed with the year ("2026 Almanakları").

## [0.4.3] - 2026-12-27

### Added
- Previous and next almanac links at the bottom of each almanac.
- In the site theme, a list of the other almanacs under the title and a link to the directory.

## [0.4.2] - 2026-12-27

### Added
- Administrators and editors also see draft, pending, scheduled and private almanacs in the directory, labelled.

## [0.4.1] - 2026-12-27

### Added
- Own icon in the admin menu and on the update screens.

## [0.4.0] - 2026-12-27

### Changed
- Almanacs are ordinary posts in the "Almanak" category, so they follow the site's address structure and are reported by statistics plugins like any post. Existing almanacs are converted on update; old `/almanak/...` addresses redirect.
- The directory is a page named "Almanaklar", created on update.
- Almanacs are left out of the home page unless chosen in Settings → Reading.
- Author and date are hidden on almanacs.

## [0.3.0] - 2026-12-27

### Changed
- Almanacs and the `/almanaklar/` directory now appear inside the site theme by default, like other posts. The section menu sits under the title and stays in view while reading. The standalone design is still a setting.

## [0.2.0] - 2026-12-26

### Added
- HTML almanacs are converted into editable block posts (or kept as they are). Images inside the file go to the media library.
- Chart, archive and footnote blocks; chronology and archive filters and search.
- "Site theme" appearance, for the whole site (Settings → Reading) or one almanac.

### Changed
- No bundled fonts: the theme's fonts are used.

## [0.1.0] - 2026-12-26

### Added
- "Almanak" post type with its own address (`/almanak/...`) and directory (`/almanaklar/`, also a block).
- New almanacs start with a skeleton of sections.
- Blocks: section, stat cards, table, chronology, cards (dynamic, threshold, scenario), related reading.
- Full-page design with section menu, table of contents, sibling almanacs, text size and dark mode.
- "HTML Yükle": ready-made HTML almanacs, from the media library or your computer, are published as they are and listed in the directory.
- Update notifications from GitHub releases. Turkish and English.
