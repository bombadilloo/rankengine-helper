# Rank Engine for WordPress

The WordPress plugin for Rank Engine, a private SEO console that runs title, description and content changes as measured, reversible experiments from Google Search Console data.

The plugin does nothing on its own. It lets a Rank Engine install, signed in with a WordPress application password, do two things:

1. **SEO title and meta description.** Read and update them on every public page type: in Rank Math, in Yoast, or, on a site without an SEO plugin, in two fields of its own that it prints in the page head.
2. **Words and links inside a page's own content.** Read and change them, one approved edit at a time. It covers:
   - the post body;
   - the text of Elementor's text, heading, button, icon box, image box, icon list, accordion, toggle and tab widgets, and the links of image and icon widgets;
   - the page's own text custom fields: ACF text fields, and text meta the theme registers.

Every change is compare-and-save: nothing is written if the page changed since Rank Engine read it. The plugin never touches layout, styling, templates or settings, and answers only users who may edit that page.

## Install

1. Download `rank-engine.zip` from the [latest release](https://github.com/bombadilloo/rankengine-helper/releases/latest). Use that file, not GitHub's "Download ZIP": the folder must be called `rank-engine`.
2. In WordPress, go to Plugins → Add New Plugin → Upload Plugin, then install and activate it. If an older Rank Engine plugin is installed, choose "Replace current with uploaded".
3. In Rank Engine, run Check connections on the site's Connections tab.

## Updates

From 3.2 on, WordPress offers each new release under Plugins like any other plugin, and "Enable auto-updates" works. The plugin asks this repository's latest release, at most every 6 hours. It sends no site address and installs only the `rank-engine.zip` attached to a release here.

## Requirements

WordPress 5.8 or later, PHP 7.4 or later.

## Changes

See [CHANGELOG.md](CHANGELOG.md). The source is maintained in the Rank Engine app's repository and published here for each release.

## License

GPL-2.0-or-later.
