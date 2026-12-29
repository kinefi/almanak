# Almanak (WordPress plugin)

**English** | [Türkçe](README.tr.md)

[![Release](https://img.shields.io/github/v/release/kinefi/almanak?label=Release)](https://github.com/kinefi/almanak/releases/latest)
[![Tests](https://github.com/kinefi/almanak/actions/workflows/tests.yml/badge.svg)](https://github.com/kinefi/almanak/actions/workflows/tests.yml)
[![Security](https://github.com/kinefi/almanak/actions/workflows/security.yml/badge.svg)](https://github.com/kinefi/almanak/actions/workflows/security.yml)
![WordPress 7.0+](https://img.shields.io/badge/WordPress-7.0%2B-21759b?logo=wordpress&logoColor=white)
![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777bb4?logo=php&logoColor=white)
[![License: GPL v3](https://img.shields.io/badge/License-GPLv3-blue)](LICENSE)

A WordPress plugin for writing and publishing yearly almanacs. Every almanac is an ordinary post in the "Almanak" category (or one you choose) or its subcategories, built with blocks for sections, stat cards, tables, charts, chronologies and archives, and listed in a directory at `/almanaklar/`. Ready-made HTML almanacs can be turned into editable posts.

> **Status:** writing, HTML conversion, the directory, the two appearances and the lightbox work. Changes are listed in the [CHANGELOG](CHANGELOG.md).

## Features

- **Almanacs are posts:** they appear under Posts and under **Posts → Almanaklar**, follow your permalink structure, are part of the RSS feed and are counted by WP Statistics like any post.
- **New almanac:** starts with the category and a seven-section skeleton.
- **Blocks:** section, stat cards, table, chart, chronology, card grid, reading, archive, notes and directory. Chronologies and archives can be filtered and searched.
- **HTML upload:** pick files from the media library or your computer and convert them into editable blocks, or keep a page as it is. Parts that are not recognised stay as Custom HTML and are listed in the result.
- **Old addresses:** links between the converted files are rewritten, and old upload addresses redirect (301) to the post.
- **Directory:** the `/almanaklar/` page is created automatically. The category description (and a banner in it) is shown at the top. Editors also see unpublished almanacs there, labelled.
- **Reading:** a section menu, the other almanacs of the year under the title, previous and next links, and a lightbox for images.
- **Appearance:** your site theme (default) or the almanac design, site-wide or per almanac. Fonts come from the theme.
- **Update notices:** WordPress offers new GitHub releases on the **Plugins** screen ([Updates](#updates)).
- **Turkish and English** interface.

## Requirements

- WordPress 7.0 or later
- PHP 8.3 or later

## Installation

1. Download `almanak-X.Y.Z.zip` from the [latest release](https://github.com/kinefi/almanak/releases/latest) (**Assets**) and upload it with **Plugins → Add New → Upload Plugin**.
2. Activate **Almanak**.
3. Open **Posts → Almanaklar** and use **Almanak Ekle** (add almanac), or **Almanak Yükle** (upload almanac) for ready-made HTML files.
4. In the **Almanak künyesi** (almanac details) panel, enter the year, the period covered and the publisher. The excerpt appears under the title.

## Good to know

- The almanac category can be changed under **Settings → Reading**. Changing it does not move posts.
- Almanacs are left out of the latest posts on the home page. A home page block or list that selects the almanac category shows them.
- Author and date are not shown on almanacs.
- Only users with the `unfiltered_html` capability can upload HTML.
- Uploading a file with the same name again **replaces the content** of that almanac with the file's, so edits made in the editor are lost.
- A page kept as it is shows its own design; the theme is not applied.
- In the almanac design only fonts declared by block themes can be used; classic themes get the system font.
- Images hosted on other sites stay there. Images embedded in the file are saved to the media library.
- Deleting the plugin keeps your almanacs; they are your posts.

## Updates

Once a day the plugin asks GitHub for the latest release of `kinefi/almanak`. If it is newer than the installed version, WordPress shows the usual update notice on the **Plugins** screen and you update with one click; nothing is installed automatically. Only the `almanak-X.Y.Z.zip` file of a release in this repository is accepted. The request sends the plugin version and the site address in its User-Agent header, and nothing else. To publish an update, raise the version, add a CHANGELOG entry, then `git tag vX.Y.Z && git push origin vX.Y.Z` (the release workflow builds the zip).

## Development

```sh
sh tests/run.sh                  # syntax checks and tests, no WordPress needed
php tools/extract-strings.php    # refreshes languages/almanak.pot
python3 tools/build-catalog.py   # builds the English files from tools/en_US.py
python3 tools/embed-css.py       # rebuilds assets/css/embed.css from almanak.css
```

## License

[GNU General Public License v3.0](LICENSE)
