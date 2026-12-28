# Installing on AzerothCore (step 1)

This is step 1 of reviving this old Wowhead clone: configure it for
AzerothCore and open the home page on current PHP. Item, NPC and quest
pages are adapted in later steps, together with the `wowhead_*` tables
and the missing icons/maps.

## 1. Put the files in the web root

Copy this whole folder into your web root as `wowhead`, next to the
Armory folder. With USBWebServer that is `root/wowhead`, and the site
opens at `http://localhost/wowhead/`.

## 2. Create the configuration files

In `includes/configs/`:

- Copy `DatabaseConfig.php.default` to `DatabaseConfig.php`
- Copy `WoWConfig.php.default` to `WoWConfig.php`

## 3. Edit DatabaseConfig.php

The defaults are the stock AzerothCore values:

- World database: `acore_world`
- Auth database: `acore_auth`
- Characters database: `acore_characters`

Change host, port, user, password and database names to yours.

USBWebServer note: its MySQL usually runs on port **3307**, not 3306.
The Armory `configuration.php` in the same install already has the host,
port, user and password that work on your machine - copy those values
into all three blocks, and use your real world/auth database names.

## 4. Edit WoWConfig.php

With the folder layout above, the defaults already match:

- `$WoW_Path = '/wowhead'`
- `$Static_Url = '/wowhead/static'`
- `$DefaultLocale = 'en'` (English; pt-BR is a later step)

Only change these if the folder name or location is different.

## 5. Open the site

Open `http://localhost/wowhead/` and hard-refresh with Ctrl+F5.

Expected in step 1:

- The home page opens with its CSS and JavaScript.
- If the configuration files are missing, the page tells you exactly
  which files to copy.
- If the database connection or the `wowhead_*` tables are not ready
  yet, the site still opens and the warning is written to
  `_debug/tmp.dbg`.

Not expected yet:

- Item, NPC and quest pages may be empty or show errors. Their queries
  still target the old MaNGOS schema and the `wowhead_*` tables are not
  imported yet. That is step 2.
- Item icons and zone maps are missing from this repository; the old
  download links are dead. They are restored from another source in a
  later step.

Do not import the old `sql/wowhead_r2.7z` dump into your world database
yet. It is checked and adapted first, so nothing old lands in
`acore_world` by accident.
