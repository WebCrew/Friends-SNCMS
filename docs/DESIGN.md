# Design panel / Designpanel

© Andreas Holzer · [@WebCrew](https://github.com/WebCrew) · [Net-Twin.de](https://net-twin.de)

## Administration

![Design panel with an isolated live color preview](images/design-panel-en.jpg)

Open **Administration → Design**. Settings belong to the currently active theme; activate a theme under **Themes** first. No additional SQL installation is needed. The CMS stays MIT licensed; a separately purchased theme can have its own license.

1. Enable **Use my custom colors and appearance**.
2. Set separate day/night colors for backgrounds, text, borders, accent/icons, links, header, welcome card and buttons. The sample preview updates locally and shows a contrast warning for selected text/background pairs below 4.5:1. This is a useful check, not an accessibility certification of the full site or its artwork.
3. Choose the default appearance (device/light/dark), heading font and card corners. A visitor's saved mode preference takes precedence. Font choices use installed system fonts, never remote downloads.
4. Optionally upload separate day/night logos (PNG/JPEG/WebP, at most 1 MB each). One supplied logo is used for both modes. Logos work independently of the color switch. Images are decoded and re-encoded as PNG, with the existing pixel limits; no SVG or executable format is accepted.
5. Save. The preview alone does not publish changes. Switching customization off keeps saved values but restores original theme CSS. **Restore theme defaults** clears this theme's overrides and logo references; it never edits the theme package or another theme's settings.

Theme changes and reset are POST-only, CSRF protected and restricted to administrators. A form opened for a different theme is rejected. No raw HTML/CSS/JavaScript editor is exposed.

Deutsch: Unter **Administration → Design** zuerst eigene Farben aktivieren, danach Tag-/Nachtfarben anpassen und speichern. Die Vorschau verändert nur das Muster, nicht sofort die Community. Logos für beide Modi sind optional. Eigene Werte werden je Theme in der Datenbank gespeichert, nicht in dessen Dateien. Zurücksetzen betrifft nur das aktive Theme. Mitglieder können den vom Admin gewählten Standardmodus mit ihrer eigenen Tag-/Nachtwahl überschreiben.

## Theme authors

API 1 remains compatible with existing CSS-only packages. New packages may declare `design` defaults in `manifest.json`:

```json
{
  "id": "my-theme",
  "type": "themes",
  "api": 1,
  "name": "My theme",
  "version": "1.0.0",
  "author": "Your name",
  "design": {
    "mode": "dark",
    "font": "serif",
    "radius": "14",
    "palettes": {
      "light": {"accent": "#245bc1"},
      "dark": {"accent": "#8db5ff"}
    }
  }
}
```

`mode`: `system`, `light`, `dark`. `font`: `system`, `serif`, `mono` (headings). `radius`: string `8`, `14`, `20` (pixels). Colors must be six-digit hex values. Complete palettes are recommended. Available tokens:

`bg`, `surface`, `ink`, `muted`, `line`, `accent`, `on-accent`, `soft`, `hero`, `hero-ink`, `hero-line`, `avatar`, `nav`, `nav-ink`, `link`, `button`, `on-button`.

Core styling consumes these variables. A saved override is emitted after theme CSS; values equal to manifest defaults are omitted from storage so updated defaults can take effect. Existing CSS-only themes keep their CSS until customization is enabled. For these legacy packages the initial editor values use the bundled palette; add manifest defaults to accurately represent a custom starting palette. Settings survive switching themes and replacing theme files in a reviewed manual update.

An optional **root `artwork.png`** is the only new binary package slot. It must fit the existing one-MB entry limit both before and after server re-encoding. It is decorative, used on the feed and as a subdued site backdrop, without replacing user profile/group images. It must be an actual supported raster image and is always normalized to PNG. No arbitrary image paths, SVG, remote CSS URLs, font files, imports or executable theme templates are enabled. All normal package size/path/trust checks remain. The public `theme_asset` route resolves only the active enabled theme's fixed artwork or its stored logo references, never a caller-provided filesystem path.

## Updating and backups

Back up code, database, themes/plugins and private storage. Deploy the changed core files including `design.css`/`design.js` while preserving `storage/config.php` and runtime content. No schema migration is required. Overrides live in `f_settings` under `design.THEME_ID`; private normalized logos live beside the configuration in `design/`. Back up both. Replaced/reset logos become unreferenced and cannot be requested through the asset route; old files are retained privately for backup recovery and can be removed by a server administrator after checking references. Theme package replacement remains a reviewed manual operation, not a new automatic updater.
