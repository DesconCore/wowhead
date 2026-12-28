# Database sections audit

Audit of every entry in the Database menu against master `6f022f0`.

## Already working (not touched)

- Achievements / Achievement
- Items / Item
- NPCs / NPC
- Quests / Quest

## Were placeholders, now implemented

All twelve sections below only assigned a template index; the content
templates never existed, so they showed "This section is not
available yet." They are now built by `WoW_Database`
(`includes/classes/class.database.php`) and rendered server-side by
`wowhead_content_database_section.php`, so they work without
mod_rewrite.

| Section | Data source |
| --- | --- |
| Item Sets / Item Set | `item_template.itemset` grouped; pieces with icons. Set names/bonuses are client ItemSet.dbc data, not in the AzerothCore database, so sets are listed by id. |
| Classes / Class | Built-in 3.3.5 class list + usable-item counts and class-restricted items from `item_template`. |
| Races / Race | Built-in 3.3.5 race list with faction and available classes. |
| Currencies / Currency | Curated item-based 3.3.5 currencies joined with `item_template`; vendors via `npc_vendor` + `wowhead_extended_cost`. Honor/arena points are character values, not items. |
| Factions / Faction | Built-in reputation faction list + quests giving reputation from `quest_template`. |
| Hunter Pets / Pet | `creature_template` beasts with the tameable type flag. |
| Objects / Object | `gameobject_template`, spawn counts, chest loot from `gameobject_loot_template`. |
| Skills / Skill | `wowhead_skills`; items requiring the skill from `item_template`. |
| Spells / Spell | `wowhead_spell` + `wowhead_spell_icon`; items carrying the spell. |
| Titles / Title | `wowhead_titles`; awarding achievements via `achievement_reward`. |
| World Events / Event | `game_event` plus event creature/object counts. |
| Zones / Zone | `wowhead_areas`; quests sorted into the zone. |

Missing locale titles for currencies, factions, pets and events were
added to the English and Russian locale files (the page title showed
the raw locale key before).

## Search was broken, now fixed

`class.search.php` only searched items; the NPC/object/spell/skill/
quest search methods were empty stubs, and the search template
shipped hard-coded sample data from the original Wowhead site
("Initiate ..." results for every query). Search now queries items,
NPCs, quests, objects, spells, skills and zones and renders real
results server-side.

## Known limits

- Item set names and set bonuses, class/race/faction names and
  currency definitions live in client DBC files. The built-in lists
  cover the 3.3.5 content; anything custom on the server will not
  appear in those four sections.
- List pages show the first 300-500 rows; use search for a specific
  spell, object or zone.
- The `wowhead_*` tables referenced by older code but missing from
  the dump (`wowhead_classes`, `wowhead_races`, `wowhead_faction`,
  `wowhead_pets`, `wowhead_itemset`, `wowhead_rating`,
  `wowhead_instance_data`) are no longer needed for these sections.
