# AzerothCore PHP/SQL sweep

Every PHP file in the project was checked against the current
AzerothCore world schema (`data/sql/base/db_world` upstream). The
queries below still used MaNGOS-era tables and columns and failed
(or would fail) on AzerothCore. Old result names are kept as SQL
aliases, so templates and page code did not need changes.

## What was fixed

- **Locale tables**: `locales_creature`, `locales_item` and
  `locales_quest` (with `name_loc<N>` columns) do not exist in
  AzerothCore. All 19 joins now use `creature_template_locale`,
  `item_template_locale` and `quest_template_locale`, matching the
  locale string (`enUS`, `deDE`, `esES`, `frFR`, `ruRU`) through the
  new `WoW_Locale::GetAzerothCoreLocale()` helper. Item search by
  localized name uses `item_template_locale` too.
- **Quests**: `quest_template` was renamed almost completely
  (`entry` -> `ID`, `Title` -> `LogTitle`, `RewItemId1` ->
  `RewardItem1`, `RewChoiceItemId1` -> `RewardChoiceItemID1`,
  `RewOrReqMoney` -> `RewardMoney`, `ZoneOrSort` -> `QuestSortID`,
  `SrcItemId` -> `StartItem`, `PlayersSlain` ->
  `RequiredPlayerKills`, reputation reward columns, and more).
  The quest list, quest detail and the item "quest reward" source
  now select the AzerothCore columns under the old names.
  `OfferRewardText` and `RequestItemsText` come from
  `quest_offer_reward` / `quest_request_items` (and their
  `_locale` tables), where AzerothCore stores them.
- **Quest givers**: `creature_questrelation` /
  `creature_involvedrelation` are now `creature_queststarter` /
  `creature_questender`; `faction_A` / `faction_H` are the single
  AzerothCore `faction` column (also in item drop/vendor lists).
- **NPC detail**: `minhealth` / `maxhealth`, `modelid_1..4` and
  `spell1..4` no longer exist on `creature_template`. Health is
  computed from `creature_classlevelstats` (`basehp0/1/2` by `exp`)
  times `HealthModifier`; models come from
  `creature_template_model`; spells from `creature_template_spell`;
  "same model" searches `creature_template_model`.
- **Items**: `Flags2` is `FlagsExtra` in AzerothCore (item list and
  extended item info).
- **Loot percent helper**: `ChanceOrQuestChance`, `groupid` and
  `mincountOrRef` are `Chance`, `GroupId` and `MinCount`.
- **Achievement rewards**: `achievement_reward` uses `ID`,
  `TitleA`, `TitleH` and `ItemID` (was `entry`, `title_A`,
  `title_H`, `item`). Two invalid comma joins in
  `GetBasicAchievementInfo()` were also fixed.
- **`DB::WoW()` did not exist**: rating, instance-data and loot
  percent helpers called it and would fatal. They now use
  `DB::World()` (the `wowhead_*` tables are already addressed
  qualified through that connection).
- **Random page**: the random quest picked an id from
  `creature_template`; it now picks from `quest_template`.`ID`.

## Not covered here

Some `wowhead_*` tables referenced by the code are not in the old
dump (`wowhead_rating`, `wowhead_instance_data`, `wowhead_faction`,
`wowhead_classes`, `wowhead_races`, `wowhead_pets`,
`wowhead_itemset`). Those queries return false and are logged;
creating that data is a separate step. Icons and maps are still
missing from the repository.

## Test

Download the GitHub ZIP over the `wowhead` folder keeping your
config files, delete the old `_debug/tmp.dbg`, Ctrl+F5, then open:
items list, one item, NPCs list, one NPC, quests list, one quest,
achievements, one achievement, and a search. No new SQL errors
should appear in the fresh `tmp.dbg`.
