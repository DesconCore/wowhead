# WowheadParser for WotLK / AzerothCore

Reads **Wrath of the Lich King** pages from Wowhead
(`https://www.wowhead.com/wotlk/...`) and writes reviewable SQL files
for **AzerothCore** (`acore_world`), plus item-set data for this
site's own `wowhead` database.

It never connects to a database and never applies anything: it only
writes a `.sql` file for you to review, back up, and import yourself.

This is a fresh implementation for 3.3.5. The old
AshamaneProject/WowheadParser targeted retail-era TrinityCore pages
and tables (`npc_trainer`, `quest_template.id`, `item_wod`,
`blackmarket_template`, Black Market), none of which exist in
AzerothCore, so it could not generate Lich King SQL.

## Requirements

- PHP 7.4+ on the command line. With USBWebServer that is the
  bundled `php.exe`; nothing to compile.
- Internet access to wowhead.com (or saved page HTML, see
  `--input-dir`).

## Quick start (Windows)

Double-click `run-wowhead-parser.bat`, type for example:

```
npc 36597
```

The generated file (for example `wowhead-wotlk-npc-36597.sql`)
appears in this folder. Review it, back up `acore_world`, then import
it with your MySQL tool and restart the worldserver (or reload the
loot/vendor tables).

## Command line

```
php WowheadParser.php <type> <id[,id...]|from-to> [options]
```

| Type | What is generated |
| --- | --- |
| `npc` | `creature_loot_template` (drops), `skinning_loot_template`, `pickpocketing_loot_template`, `npc_vendor` (sells), `creature_queststarter` / `creature_questender`, and `trainer_spell` when `--trainer-id` is given |
| `item` | Loot rows for the NPCs/objects that drop, skin, pickpocket or contain it, plus `npc_vendor` rows for its vendors |
| `object` | `gameobject_loot_template` (contains/herbalism/mining), `gameobject_queststarter` / `gameobject_questender` |
| `quest` | Starter/ender rows for NPCs and objects |
| `item-set` | `wowhead_itemset` row (name, piece item IDs, bonus text) for the **wowhead** database, not `acore_world` |

Examples:

```
php WowheadParser.php npc 36597,36853 --out=icc.sql
php WowheadParser.php item 49623
php WowheadParser.php quest 24545
php WowheadParser.php item-set 884
php WowheadParser.php npc 17968 --screenshots-dir=../../static/uploads/screenshots/npc
```

Run `php WowheadParser.php --help` for every option.

## Safety defaults

- **Only the generated pairs are deleted.** Before inserting, the SQL
  deletes the exact `Entry`+`Item` (or vendor/quest) pairs it is
  about to insert, so unrelated rows in your tables are kept.
  `--replace-loot` deletes the whole loot table for that Entry
  instead; use it only when you really want to replace a loot table.
- **Loot Entry**: rows use the NPC/object entry. If
  `creature_template.lootid` or `gameobject_template.data1` differs,
  pass `--loot-entry=<id>` (single ID per run).
- **Vendor extended costs**: items that cost emblems/items on Wowhead
  are skipped with a warning, because the page does not give the
  `ItemExtendedCost` id and inserting them with `ExtendedCost = 0`
  would make them free.
- **Trainer spells**: AzerothCore stores them by `TrainerId`
  (`trainer_spell` + `creature_default_trainer`), which the Wowhead
  page does not know. Pass `--trainer-id=<id>` to generate them.
- **Template updates** are off by default. `--template-updates` adds
  an `UPDATE creature_template` for name/subname/level/rank/type/
  family; check it does not overwrite custom data.
- Drop chances come from Wowhead user data (`count`/`outof`) and can
  differ from the stock AzerothCore tables. Raid difficulty variants
  are separate NPC entries in AzerothCore, so parse the exact entry
  you want; `--split-modes` emits one row per Wowhead difficulty mode
  when a page carries several.

## Offline / cached pages

```
php WowheadParser.php npc 36597 --cache-dir=cache
php WowheadParser.php npc 36597 --input-dir=saved-pages
```

`--cache-dir` stores fetched pages and reuses them (`--refresh`
fetches again). `--input-dir` reads saved HTML named
`npc-36597.html` (or `36597.html`) and never touches the network.
Requests are paused between pages (`--delay`, default 1500 ms) and a
run is capped at 500 IDs: this is a small personal tool, not a
crawler. Respect Wowhead's terms.

## Screenshots

`--screenshots-dir=DIR` (npc type) downloads the first screenshot
from the page as `<entry>.jpg` into DIR, which is exactly the layout
this site reads from `static/uploads/screenshots/npc/`.

## Tests

```
php tests/run-tests.php
```

Offline tests over saved HTML fixtures in `tests/fixtures/`.
