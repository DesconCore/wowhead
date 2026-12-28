# Installing on AzerothCore (steps 1-2)

Step 1 configured this old Wowhead clone for AzerothCore and opened the
home page on current PHP. Step 2 imports the `wowhead_*` tables into
their own separate database (default name: `wowhead`), which fixes the
`wowhead_db_version` / `wowhead_site_titles` errors in
`_debug/tmp.dbg`. Nothing is imported into the AzerothCore world
database. Item, NPC and quest queries and the missing icons/maps are
adapted in later steps.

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
- Wowhead database: `wowhead` (separate, only the `wowhead_*` tables)
- Auth database: `acore_auth`
- Characters database: `acore_characters`

Change host, port, user, password and database names to yours. The
wowhead database must be on the same MySQL server as the world
database, and the user needs access to both (root always has it):
queries that mix world tables with `wowhead_*` tables address them as
`` `wowhead`.`wowhead_<table>` `` on the world connection.

USBWebServer note: check the MySQL port of your install (3306 or
3307). The Armory `configuration.php` in the same install already has
the host, port, user and password that work on your machine - copy
those values into every block, and use your real world/auth database
names.

If your `DatabaseConfig.php` was created before the separate-database
change, it has no `$wowhead` block yet: copy that block from the new
`DatabaseConfig.php.default` into your `DatabaseConfig.php` (keeping
your host, port, user and password), or the site keeps looking for the
`wowhead_*` tables inside the world database.

## 4. Edit WoWConfig.php

With the folder layout above, the defaults already match:

- `$WoW_Path = '/wowhead'`
- `$Static_Url = '/wowhead/static'`
- `$DefaultLocale = 'en'` (English; pt-BR is a later step)

Only change these if the folder name or location is different.
`$WoW_Path` is only a fallback: the site folder is detected from each
request, so a stale or empty value there no longer breaks the links.

## 5. Open the site

Open `http://localhost/wowhead/` and hard-refresh with Ctrl+F5.

Expected in step 1:

- The home page opens with its CSS and JavaScript.
- If the configuration files are missing, the page tells you exactly
  which files to copy.
- If the database connection or the `wowhead_*` tables are not ready
  yet, the site still opens and the warning is written to
  `_debug/tmp.dbg`.

## 6. Import the wowhead_* tables (step 2)

The dump was audited before this step: every `DROP`, `CREATE` and
`INSERT` in it only touches tables whose names start with `wowhead_`.
It is imported into a separate database (default name: `wowhead`), so
the AzerothCore world database is not touched at all.

1. Extract `sql/wowhead_r2.7z` into the `sql` folder. You should get
   `wowhead_r2.sql` (about 5 MB) and `wowhead_r2_data.sql` (about
   248 MB, mostly spell/icon DBC data).
2. Run `sql/import-wowhead-tables.bat`. It asks for the MySQL user
   (default `root`), port (default 3306; type only the number) and
   wowhead database name (default `wowhead`), creates that database
   if it does not exist yet, and MySQL itself asks for the password.
   The password is not saved anywhere.
3. The script imports, in this order:
   - `wowhead_r2.sql`
   - `wowhead_r2_data.sql`
   - `updates/wowhead_r7_ext_cost.sql`
   - `updates/wowhead_r24_titles.sql`
   - `azerothcore_site_titles_fix.sql` (renames the old misspelled
     `titile_fr` column to `title_fr`)
4. Do not use phpMyAdmin for the 248 MB data file; it will time out.
   The `.bat` uses `mysql.exe` directly for that reason.

Verify afterwards, in phpMyAdmin or MySQL, inside the `wowhead`
database:

```sql
USE wowhead;
SELECT revision FROM wowhead_db_version;   -- expect 24
SELECT COUNT(*) FROM wowhead_site_titles;  -- expect 55
```

If an earlier attempt already imported the tables into the world
database, they are harmless there and can be dropped later; the site
now reads them from the separate `wowhead` database.

Then delete the old `_debug/tmp.dbg`, open
`http://localhost/wowhead/` and press Ctrl+F5. The
`wowhead_db_version` and `wowhead_site_titles` errors should no longer
appear in the new log.

Not expected yet:

- Item, NPC and quest pages may still be empty or show errors. Their
  queries still target the old MaNGOS schema, and a few referenced
  tables (`wowhead_classes`, `wowhead_races`, `wowhead_faction`,
  `wowhead_pets`, `wowhead_itemset`, `wowhead_rating`,
  `wowhead_instance_data`) are not in the old dump at all. That is a
  later step.
- Zone maps are missing from this repository; the old download links
  are dead. They are restored from another source in a later step.
  Item icons are served from the sibling Armory install (section 8).

## 7. Database links

Generated links look like `http://localhost/wowhead/index.php?/items`
and `http://localhost/wowhead/index.php?/item=123`. They do not need
Apache mod_rewrite or `.htaccess`, so the Database menu (Items, NPCs,
Quests, Achievements, ...) works on a plain USBWebServer install.
Pretty URLs such as `http://localhost/wowhead/items` are still
accepted when rewrite is enabled.

Test after updating: hard-refresh with Ctrl+F5, then open Database >
Items, an item, Database > NPCs, an NPC, Database > Quests, a quest
and a search. Sections that were never finished in the original
project (Classes, Races, Zones, ...) show a "not available yet" page
instead of a broken link.

## 8. Item icons

The original `icons.7z` download is dead and the icon files are not in
this repository, so item/spell/achievement icons used to show as empty
black boxes. They are now served by `icon.php` in the site folder,
which looks, in order, in:

1. `static/images/wow/icons/<size>/` (the original layout, if the
   files are ever restored there);
2. the sibling Armory install's `wow-icons/_images/` folder, which
   already carries every 3.3.5 icon. With `root/wowhead` next to
   `root/Armory` this works with no configuration. If your Armory
   folder has another name or place, set
   `WoWConfig::$ArmoryIconsPath` in `includes/configs/WoWConfig.php`
   (copy the line from `WoWConfig.php.default` if your config predates
   it) to that `wow-icons/_images` folder, relative to the wowhead
   folder or absolute;
3. a `?` placeholder, so a missing icon never breaks the layout.
   The special tiny icons that only existed in the dead download
   (class/race/quest markers) show this placeholder for now.

Test after updating: hard-refresh with Ctrl+F5, then open Database >
Items. The bag icons in the list (and the icon on an item page) should
show the real pictures instead of empty boxes.

## 9. Zone maps

The zone map images are not in this repository either (the original
maps download is dead), so the map on NPC/quest/object pages used to
show a black box with only the pins on it. The mapper now tries, in
order:

1. `static/images/wow/maps/<locale>/<size>/<zone>.jpg` (the original
   layout, if the map files are ever restored there);
2. Wowhead's public WotLK map images, then the Classic ones, which
   use the same zone ids and sizes (`normal`, `zoom`, `original`,
   `small`). This needs internet access in the visitor's browser;
   the pins and coordinates come from your own database either way.

If you restore the map files locally, they win over the public ones
and no internet is needed.

Test after updating: hard-refresh with Ctrl+F5, then open an NPC that
has a location (for example a Plainstrider in Mulgore). The zone map
should show behind the pin instead of a black box.

## 10. Hover tooltips

Hovering an item, quest, NPC, spell, object or achievement link shows
a tooltip. The tooltip script (`static/widgets/power.js`) used to ask
`www.<your-domain>` for the data, which never answers on a localhost
or IP install, and only items and achievements had a tooltip answer
on the server at all - so quest links (for example on a faction page)
stayed on "Loading..." forever. The script now asks this same site,
and quests, NPCs, spells and objects answer with a tooltip built from
your world database, like items and achievements already did.
Profile and statistic links have no tooltip data here, so they are
plain links now instead of loading forever.

Test after updating: hard-refresh with Ctrl+F5, then hover a quest on
Database > Factions > a faction. The quest tooltip (name, level and
objectives) should appear instead of "Loading...". Item, NPC, spell,
object and achievement links should show their tooltips too.

### Loading audit

The whole repository was then audited for the same "stuck on
Loading..." class of bug. Fixed: item/achievement tooltips for
missing ids and for names/descriptions containing an apostrophe
(the script answer broke), item links carrying rand/ench/gems/sock
variants (the answer registered under the plain id and never
matched the waiting hover), spell buff tooltips, live search
suggestions while typing (they returned a hard-coded "ragnaros"
sample, so nothing ever matched), and the old ajax endpoints
(comment rating/rate, achievement check, talent-calculator
explored, visited page, contact form, profile status, weight
scales) which returned the home page HTML to scripts waiting for
a small answer. Those features need user accounts this install
does not have, so they now answer honestly instead of hanging.

Not loading bugs, left as they are: itemset/class/race/faction/
pet/title/event/skill/currency/zone links are not intercepted by
the tooltip script (they simply navigate), the 3D model viewer
still needs the old Java applet, and jQuery/recaptcha still load
from Google in the page header.

## 11. Languages

The site has two languages: **English** and **Russian**. Those are
the only ones with string files (`includes/locales/locale_en.php`,
`locale_ru.php`), script/style locales (`static/js/locale_enus.js`,
`locale_ruru.js`) and data files (`data/zones-0.js`, `zones-8.js`,
and friends).

The language menu used to also offer French, German and Spanish.
Picking one stored it in a year-long cookie, and from then on every
page asked for `locale_frfr.js` / `locale_dede.js` /
`locale_eses.js` and `data/zones-2.js` style files that do not
exist - the interface script died (`LANG` undefined) and the whole
site looked broken, with no way back through the menu. The menu now
only offers English and Russian, and an unsupported language from an
old cookie, a `?locale=fr` link or a stale config default falls
back to English and overwrites the cookie, so an install already
stuck in a broken language heals itself on the next page load. No
cookie clearing needed.

Switching to Russian also had its own bugs, fixed at the same time:
the JavaScript locale id for Russian was 7 while PHP uses 8, so the
page never actually set the JS locale; the items and achievements
lists keyed names `name_ruru` while the listview looks up
`name_enus` (the value is localized either way), leaving names
blank; the quests list selected a leftover MaNGOS column
(`Title_loc8`) instead of `quest_template_locale.Title`; and a few
strings missing from the Russian file (armor types) showed their raw
key instead of falling back to English.

Test after updating: hard-refresh with Ctrl+F5. If the site was
broken by a language switch, it should open in English again by
itself. Then use the language menu (top right, and in the footer) to
switch to Russian and back to English, opening Database > Items,
Quests and Achievements in both - menus, names and lists should work
in each, with no blank names.

## 12. NPC location column ("undefined")

The Location column in NPC listviews (Same model as, the NPCs list,
Sold by / Dropped by on item pages) is rendered from a zone id the
server sends, looked up in the `g_zones` table in the locale script.
An unknown id - above all `0` - printed literally as "undefined".

Two things fed it `0`. Difficulty variants of raid bosses (10/25-man,
heroic) have no spawn of their own in `creature`; only the base entry
is spawned and the core swaps the template, so their zone lookup found
nothing (for example the Baltharus the Warborn variants in The Ruby
Sanctum). `GetNpcAreaInfo()` now falls back to the base entry's spawn,
or to a spawned difficulty variant, so those NPCs resolve to their
real zone. And the NPCs list never selected a zone at all; it now
resolves one from the spawn coordinates, like the other pages.

Whatever still has no known zone (an NPC with no spawn anywhere) is
sent as `-1`, which the listview renders as "...", and the renderer
itself now treats any zone id missing from `g_zones` the same way
instead of printing "undefined".

Test after updating: hard-refresh with Ctrl+F5, open Baltharus the
Warborn and check the Same model as tab - Location should read
"The Ruby Sanctum" for every row. Database > NPCs should show real
zone names (or "..." for unspawned NPCs), never "undefined".

## 13. NPC screenshots

NPC pages now show screenshots like the official site: a thumbnail
in the Quick Facts infobox under "Screenshots (N)" and the
Screenshots tab in Related, both opening the full-size viewer. The
original project shipped no screenshot data, so every NPC said
"None yet - Submit one!".

Screenshots are plain image files, no database table needed. Drop
them into `static/uploads/screenshots/npc/` named after the NPC
entry id: `39751.jpg` (Baltharus the Warborn, included as the first
example), `39751-2.jpg` for more, or a `39751/` folder of images.
`.jpg`, `.jpeg`, `.png` and `.gif` are accepted; the first file
found is the infobox image. Difficulty variants of a raid boss fall
back to their `difficulty_entry_*` templates, so one image named
after the base entry covers every variant page.

Test after updating: hard-refresh with Ctrl+F5, open Baltharus the
Warborn - the infobox should read "Screenshots (1)" with his picture
under it, clicking it opens the viewer, and the Related tab
"Screenshots" shows the same image. NPCs without a file still say
"None yet - Submit one!".

## 14. Baltharus screenshot and location, second pass

The first screenshot pass did not show on a site updated from the
GitHub ZIP: the example image `39751.jpg` is a binary file and
binary uploads are refused, so the ZIP never contained it and the
infobox stayed on "None yet - Submit one!". The Baltharus picture
is now also bundled as base64 text in `class.screenshots.php` and
served by `screenshot.php?npc=39751`, so the GitHub ZIP alone is
enough. A real file in `static/uploads/screenshots/npc/` still
wins over the bundled copy.

The Same model as Location column also still showed the
unknown-location diamond for two Baltharus rows. The difficulty
links form a chain (39751 -> 39920 -> 39922), so the one-level
fallback never reached the spawned base entry from 39922; the
family lookup is now transitive (`WoW_Utils::GetDifficultyFamily`,
also used for screenshots). The remaining row, the script-summoned
clone 39899, has no spawn and no difficulty link; same-name,
same-model entries now inherit the viewed NPC's zone. A creature
with no spawn is a normal state and no longer writes a
"was not found in `creature` table" line to `_debug/tmp.dbg`.

Test after updating: download the GitHub ZIP over the `wowhead`
folder keeping your config files, delete the old `_debug/tmp.dbg`,
Ctrl+F5 and open Baltharus the Warborn. The infobox should read
"Screenshots (1)" with his picture, and every Same model as row
should read "The Ruby Sanctum" - no diamond. The new `tmp.dbg`
should have no "was not found" lines.

## 15. Archimonde map and screenshot

Archimonde (17968) showed no map and no screenshot: he is summoned
by the Hyjal instance script, so AzerothCore has no `creature`
spawn row for him and the zone lookup found nothing - the page had
a blank block above Related and "None yet" in the infobox.

`WoW_Utils::GetKnownNpcLocation()` is the fallback for that class
of NPC: verified zone and map pin (Hyjal Summit, zone 3606, pin
66.5, 33.0) used only when the spawn/bounds lookup fails, so real
spawn data always wins. It also fills the Location column in the
NPCs list. His screenshot is bundled as base64 text like
Baltharus (section 14) and served by `screenshot.php?npc=17968`;
a real `17968.jpg` in `static/uploads/screenshots/npc/` overrides
it.

Test after updating: download the GitHub ZIP over the `wowhead`
folder keeping your config files, Ctrl+F5 and open Archimonde.
The page should read "This NPC can be found in Hyjal Summit" with
the Hyjal map and pin, and the infobox should read
"Screenshots (1)" with his picture.

## 16. More creature screenshots

More iconic creatures now have a bundled screenshot like the
official site, served by `screenshot.php?npc=<entry>` so the
GitHub ZIP alone is enough (section 14): Onyxia (10184),
Ragnaros (11502), Kel'Thuzad (15990), Illidan Stormrage (22917),
Yogg-Saron (33288), Anub'arak (34564), The Lich King (36597),
Professor Putricide (36678), Sindragosa (36853), Lady
Deathwhisper (36855), Deathbringer Saurfang (37813),
Blood-Queen Lana'thel (37955) and Halion (39863) - on top of
Baltharus the Warborn (39751) and Archimonde (17968) from
sections 13-15. Difficulty variants share the base entry's
picture, and a real file in `static/uploads/screenshots/npc/`
named after the entry still wins over the bundled copy, so any
of these can be replaced by dropping in your own `<entry>.jpg`.

Test after updating: download the GitHub ZIP over the `wowhead`
folder keeping your config files, Ctrl+F5 and open The Lich King
or Sindragosa - the infobox should read "Screenshots (1)" with
the picture, clicking it opens the viewer, and the Related tab
"Screenshots" shows the same image.

## 17. Spell page like the official site

The spell page used to be a bare table (Rank / Level / School /
Spell ID), which looked broken for internal spells - for example
80864 showed an empty rank, level 0 and school "-". It now
follows the official layout: Quick Facts infobox (spell ID, icon,
school, level and rank when they exist), the spell tooltip box
with icon, cost, cast time, cooldown and description, a Spell
Details table (cost, cast time, cooldown, GCD, school, mechanic,
dispel type and effects) and Related sections (other ranks,
items with this spell, NPCs casting it, trainers teaching it and
quests rewarding it) - each shown only when it has rows.

`wowhead_spell` is a trimmed Spell.dbc dump whose exact column
set varies between imports, so the page reads the whole row and
picks fields by name; a missing column hides that detail line
instead of erroring. School mask 0 (internal/cooldown spells)
reads as Physical, like the official page. The spells list also
shows "-" instead of an empty rank or level 0.

Test after updating: download the GitHub ZIP over the `wowhead`
folder keeping your config files, Ctrl+F5 and open spell 80864 -
Quick Facts and Spell Details should show Cost None, Cooldown
15 seconds (when the dump carries RecoveryTime), School
Physical and Effect #1 Dummy, with no empty rank or level 0.
Then open a normal spell such as Frostbolt and check the
tooltip box, description and Other ranks.

## 18. WowheadParser for WotLK

`tools/wowhead-parser/` holds a command line parser that reads
Wrath of the Lich King pages from the official Wowhead
(`www.wowhead.com/wotlk/...`) and writes reviewable SQL for
AzerothCore: NPC drops/skinning/pickpocketing, vendor items, quest
starters/enders, item sources, object loot and quest relations go
to `acore_world`; item sets (name, pieces, bonuses) go to a
`wowhead_itemset` table in this site's `wowhead` database. It never
connects to a database: review the generated file, back up, then
import it yourself. This replaces the idea of using the old
AshamaneProject WowheadParser, which targeted retail TrinityCore
tables that do not exist in AzerothCore.

On Windows, double-click
`tools/wowhead-parser/run-wowhead-parser.bat` and type for example
`npc 36597`; it finds the USBWebServer `php.exe` by itself. From a
terminal: `php WowheadParser.php npc 36597 --out=icc.sql`, and
`php WowheadParser.php --help` lists every option, including
`--loot-entry` for NPCs whose `lootid` differs from their entry,
`--trainer-id` for `trainer_spell` rows, `--screenshots-dir` to
download the NPC screenshot into
`static/uploads/screenshots/npc/`, and `--input-dir`/`--cache-dir`
for saved pages. By default only the exact generated loot/vendor/
quest pairs are deleted before inserting, so unrelated rows are
kept; vendor items costing emblems are skipped with a warning
because the page does not give their ExtendedCost id.

Test after updating: run the parser for one NPC you know, open the
generated `.sql`, and check the loot chances and item IDs against
the official WotLK page before importing anything.
