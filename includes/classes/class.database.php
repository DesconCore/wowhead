<?php

/**
 * Database sections that were never finished in the original project
 * (classes, races, currencies, factions, hunter pets, item sets,
 * objects, skills, spells, titles, world events and zones).
 *
 * Data comes from the AzerothCore world database and from the
 * wowhead_* tables that already exist in the separate wowhead
 * database (spell, skills, titles, areas). Sections whose names only
 * exist in client DBC files (classes, races, factions, currencies)
 * use a small built-in list and join it with live world data.
 *
 * Every page is rendered server-side as a simple table, so it works
 * without mod_rewrite and without the old Listview JavaScript data.
 */

Class WoW_Database extends WoW_Abstract {
    private static $m_data = array();

    public static function GetData() {
        return self::$m_data;
    }

    public static function InitPage($page_type, $action) {
        WoW_Template::SetPageData('activeTab', 0);
        $id = (int) $action;
        if(($page_type === 'spell' || $page_type === 'object') && self::IsPower()) {
            self::GetPower($page_type, $id); // Hover tooltip, exits
        }
        switch($page_type) {
            case 'itemsets':   self::ItemSets(); break;
            case 'itemset':    self::ItemSet($id); break;
            case 'classes':    self::Classes(); break;
            case 'class':      self::ClassPage($id); break;
            case 'races':      self::Races(); break;
            case 'race':       self::RacePage($id); break;
            case 'currencies': self::Currencies(); break;
            case 'currency':   self::Currency($id); break;
            case 'factions':   self::Factions(); break;
            case 'faction':    self::Faction($id); break;
            case 'pets':       self::Pets(); break;
            case 'pet':        self::Pet($id); break;
            case 'objects':    self::Objects(); break;
            case 'object':     self::ObjectPage($id); break;
            case 'skills':     self::Skills(); break;
            case 'skill':      self::Skill($id); break;
            case 'spells':     self::Spells(); break;
            case 'spell':      self::Spell($id); break;
            case 'titles':     self::Titles(); break;
            case 'title':      self::Title($id); break;
            case 'events':     self::Events(); break;
            case 'event':      self::EventPage($id); break;
            case 'zones':      self::Zones(); break;
            case 'zone':       self::Zone($id); break;
            default:
                WoW_Log::WriteError('%s : wrong page type (%s)!', __METHOD__, $page_type);
                return false;
        }
        if(isset(self::$m_data['title'])) {
            WoW_Template::SetPageData('db_page_title', self::$m_data['title'] . ' - ');
        }
        return true;
    }

    // Hover tooltip endpoint (power.js asks spell=<id>&power and
    // object=<id>&power). Without it those links stayed on
    // "Loading..." forever, like quests did.
    private static function GetPower($page_type, $id) {
        self::SetPowerLocale();
        header('Content-type: text/javascript');
        if($page_type === 'spell') {
            $spell = DB::World()->selectRow(
                "SELECT `a`.`id`, `a`.`SpellName_%s` AS `name`, `a`.`SpellName_en` AS `name_en`,
                        `a`.`Rank_1` AS `rank`, `a`.`spellLevel` AS `level`, `a`.`SchoolMask`, `b`.`icon`
                 FROM `DBPREFIX_spell` AS `a`
                 LEFT JOIN `DBPREFIX_spell_icon` AS `b` ON `b`.`id` = `a`.`SpellIconID`
                 WHERE `a`.`id` = %d", self::Locale(), $id);
            if(!$spell) {
                echo '$WowheadPower.registerSpell(' . $id . ', 0, {name_enus: "", tooltip_enus: ""});';
                exit;
            }
            $name = $spell['name'] ? $spell['name'] : $spell['name_en'];
            $schools = array(1 => 'Physical', 2 => 'Holy', 4 => 'Fire', 8 => 'Nature',
                16 => 'Frost', 32 => 'Shadow', 64 => 'Arcane');
            $schoolNames = array();
            foreach($schools as $bit => $school) {
                if($spell['SchoolMask'] & $bit) {
                    $schoolNames[] = $school;
                }
            }
            if(!$schoolNames) {
                $schoolNames = array('Physical');
            }
            $tooltip = '<table><tr><td><b class="q">'
                . htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8') . '</b>';
            if(!empty($spell['rank'])) {
                $tooltip .= '<br />' . htmlspecialchars((string) $spell['rank'], ENT_QUOTES, 'UTF-8');
            }
            if($spell['level'] > 0) {
                $tooltip .= '<br />Level ' . (int) $spell['level'];
            }
            if($schoolNames) {
                $tooltip .= '<br />' . implode(', ', $schoolNames);
            }
            $tooltip .= '</td></tr></table>';
            echo '$WowheadPower.registerSpell(' . $id . ', 0, {name_enus: '
                . json_encode((string) $name, JSON_INVALID_UTF8_SUBSTITUTE)
                . ', icon: ' . json_encode((string) $spell['icon'], JSON_INVALID_UTF8_SUBSTITUTE)
                . ', tooltip_enus: ' . json_encode($tooltip, JSON_INVALID_UTF8_SUBSTITUTE)
                . ', buff_enus: ' . json_encode($tooltip, JSON_INVALID_UTF8_SUBSTITUTE) . '});';
            exit;
        }
        $object = DB::World()->selectRow(
            "SELECT `entry`, `name`, `type` FROM `gameobject_template` WHERE `entry` = %d", $id);
        if(!$object) {
            echo '$WowheadPower.registerObject(' . $id . ', 0, {name_enus: "", tooltip_enus: ""});';
            exit;
        }
        $types = self::ObjectTypes();
        $spawns = DB::World()->selectCell("SELECT COUNT(*) FROM `gameobject` WHERE `id` = %d", $id);
        $tooltip = '<table><tr><td><b class="q">'
            . htmlspecialchars((string) $object['name'], ENT_QUOTES, 'UTF-8') . '</b>'
            . '<br />' . htmlspecialchars(isset($types[$object['type']]) ? $types[$object['type']] : (string) $object['type'], ENT_QUOTES, 'UTF-8');
        if($spawns !== false) {
            $tooltip .= '<br />Spawns in world: ' . (int) $spawns;
        }
        $tooltip .= '</td></tr></table>';
        echo '$WowheadPower.registerObject(' . $id . ', 0, {name_enus: '
            . json_encode((string) $object['name'], JSON_INVALID_UTF8_SUBSTITUTE)
            . ', tooltip_enus: ' . json_encode($tooltip, JSON_INVALID_UTF8_SUBSTITUTE) . '});';
        exit;
    }

    /* ---------- helpers ---------- */

    private static function Cell($text, $link = null, $icon = null, $quality = null) {
        return array('text' => $text, 'link' => $link, 'icon' => $icon, 'quality' => $quality);
    }

    private static function Link($page, $id) {
        return WoW::GetWoWPath() . '/' . $page . '=' . (int) $id;
    }

    private static function Locale() {
        return in_array(WoW_Locale::GetLocaleID(), array(LOCALE_EN, LOCALE_RU)) ? WoW_Locale::GetLocale() : 'en';
    }

    private static function Rows($rows) {
        return is_array($rows) ? $rows : array();
    }

    private static function NotFound($title) {
        self::$m_data = array(
            'title' => $title,
            'note' => 'Nothing was found for this entry in the world database.',
            'columns' => array(), 'rows' => array(),
        );
    }

    private static function ListPage($title, $note, $columns, $rows) {
        self::$m_data = array(
            'title' => $title, 'note' => $note,
            'columns' => $columns, 'rows' => $rows,
        );
    }

    private static function DetailPage($title, $info, $relatedTitle = null, $columns = array(), $rows = array(), $note = null) {
        self::$m_data = array(
            'title' => $title, 'info' => $info, 'note' => $note,
            'related_title' => $relatedTitle,
            'columns' => $columns, 'rows' => $rows,
        );
    }

    /* ---------- item sets ---------- */

    private static function ItemSets() {
        $sets = self::Rows(DB::World()->select(
            "SELECT `itemset` AS `id`, COUNT(*) AS `pieces`,
                    MIN(`ItemLevel`) AS `min_level`, MAX(`ItemLevel`) AS `max_level`,
                    MAX(`Quality`) AS `quality`, MIN(`RequiredLevel`) AS `req_level`
             FROM `item_template`
             WHERE `itemset` > 0
             GROUP BY `itemset`
             ORDER BY `max_level` DESC, `itemset` ASC
             LIMIT 500"));
        $rows = array();
        foreach($sets as $set) {
            $rows[] = array(
                self::Cell('Item Set #' . $set['id'], self::Link('itemset', $set['id']), null, $set['quality']),
                self::Cell($set['pieces']),
                self::Cell($set['min_level'] == $set['max_level'] ? $set['max_level'] : $set['min_level'] . ' - ' . $set['max_level']),
                self::Cell($set['req_level'] > 0 ? $set['req_level'] : '-'),
            );
        }
        self::ListPage('Item Sets',
            count($rows) . ' item sets found in the world database. Set names and bonuses live in the client ItemSet.dbc, which is not part of the AzerothCore database, so sets are listed by their set id.',
            array('Name', 'Pieces', 'Item Level', 'Req. Level'), $rows);
    }

    private static function ItemSet($id) {
        $items = self::Rows(DB::World()->select(
            "SELECT `a`.`entry`, `a`.`name`, `a`.`Quality`, `a`.`ItemLevel`,
                    `a`.`RequiredLevel`, `a`.`InventoryType`, `b`.`icon`
             FROM `item_template` AS `a`
             LEFT JOIN `DBPREFIX_icons` AS `b` ON `b`.`displayid` = `a`.`displayid`
             WHERE `a`.`itemset` = %d
             ORDER BY `a`.`InventoryType` ASC, `a`.`ItemLevel` DESC", $id));
        if(!$items) {
            self::NotFound('Item Set #' . $id);
            return;
        }
        $rows = array();
        foreach($items as $item) {
            $rows[] = array(
                self::Cell($item['name'], self::Link('item', $item['entry']), $item['icon'], $item['Quality']),
                self::Cell(WoW_Locale::GetString('template_item_invtype_' . $item['InventoryType'])),
                self::Cell($item['ItemLevel']),
                self::Cell($item['RequiredLevel'] > 0 ? $item['RequiredLevel'] : '-'),
            );
        }
        self::DetailPage('Item Set #' . $id,
            array(array('Set ID', $id), array('Pieces', count($items))),
            'Pieces of this set', array('Name', 'Slot', 'Item Level', 'Req. Level'), $rows,
            'Set bonuses are stored in the client ItemSet.dbc and are not available in the AzerothCore database.');
    }

    /* ---------- classes & races (DBC names, live counts) ---------- */

    private static function ClassList() {
        return array(
            1 => array('Warrior', 'Arms, Fury, Protection'),
            2 => array('Paladin', 'Holy, Protection, Retribution'),
            3 => array('Hunter', 'Beast Mastery, Marksmanship, Survival'),
            4 => array('Rogue', 'Assassination, Combat, Subtlety'),
            5 => array('Priest', 'Discipline, Holy, Shadow'),
            6 => array('Death Knight', 'Blood, Frost, Unholy'),
            7 => array('Shaman', 'Elemental, Enhancement, Restoration'),
            8 => array('Mage', 'Arcane, Fire, Frost'),
            9 => array('Warlock', 'Affliction, Demonology, Destruction'),
            11 => array('Druid', 'Balance, Feral, Restoration'),
        );
    }

    private static function Classes() {
        $rows = array();
        foreach(self::ClassList() as $id => $class) {
            $count = DB::World()->selectCell(
                "SELECT COUNT(*) FROM `item_template` WHERE `AllowableClass` = -1 OR (`AllowableClass` & %d) <> 0",
                1 << ($id - 1));
            $rows[] = array(
                self::Cell($class[0], self::Link('class', $id)),
                self::Cell($class[1]),
                self::Cell($count === false ? '-' : $count),
            );
        }
        self::ListPage('Classes', 'Playable classes in Wrath of the Lich King (3.3.5).',
            array('Name', 'Specializations', 'Usable Items'), $rows);
    }

    private static function ClassPage($id) {
        $classes = self::ClassList();
        if(!isset($classes[$id])) {
            self::NotFound('Class #' . $id);
            return;
        }
        $items = self::Rows(DB::World()->select(
            "SELECT `a`.`entry`, `a`.`name`, `a`.`Quality`, `a`.`ItemLevel`, `b`.`icon`
             FROM `item_template` AS `a`
             LEFT JOIN `DBPREFIX_icons` AS `b` ON `b`.`displayid` = `a`.`displayid`
             WHERE `a`.`AllowableClass` <> -1 AND (`a`.`AllowableClass` & %d) <> 0
             ORDER BY `a`.`ItemLevel` DESC LIMIT 50", 1 << ($id - 1)));
        $rows = array();
        foreach($items as $item) {
            $rows[] = array(
                self::Cell($item['name'], self::Link('item', $item['entry']), $item['icon'], $item['Quality']),
                self::Cell($item['ItemLevel']),
            );
        }
        self::DetailPage($classes[$id][0],
            array(array('Specializations', $classes[$id][1])),
            'Highest level class-restricted items', array('Name', 'Item Level'), $rows);
    }

    private static function RaceList() {
        return array(
            1 => array('Human', 'Alliance', 'Warrior, Paladin, Rogue, Priest, Death Knight, Mage, Warlock'),
            2 => array('Orc', 'Horde', 'Warrior, Hunter, Rogue, Death Knight, Shaman, Warlock'),
            3 => array('Dwarf', 'Alliance', 'Warrior, Paladin, Hunter, Rogue, Death Knight, Priest'),
            4 => array('Night Elf', 'Alliance', 'Warrior, Hunter, Rogue, Priest, Death Knight, Druid'),
            5 => array('Undead', 'Horde', 'Warrior, Rogue, Priest, Death Knight, Mage, Warlock'),
            6 => array('Tauren', 'Horde', 'Warrior, Hunter, Death Knight, Shaman, Druid'),
            7 => array('Gnome', 'Alliance', 'Warrior, Rogue, Death Knight, Mage, Warlock'),
            8 => array('Troll', 'Horde', 'Warrior, Hunter, Rogue, Priest, Death Knight, Shaman, Mage'),
            10 => array('Blood Elf', 'Horde', 'Paladin, Hunter, Rogue, Priest, Death Knight, Mage, Warlock'),
            11 => array('Draenei', 'Alliance', 'Warrior, Paladin, Hunter, Priest, Death Knight, Shaman, Mage'),
        );
    }

    private static function Races() {
        $rows = array();
        foreach(self::RaceList() as $id => $race) {
            $rows[] = array(
                self::Cell($race[0], self::Link('race', $id)),
                self::Cell($race[1]),
                self::Cell($race[2]),
            );
        }
        self::ListPage('Races', 'Playable races in Wrath of the Lich King (3.3.5).',
            array('Name', 'Faction', 'Classes'), $rows);
    }

    private static function RacePage($id) {
        $races = self::RaceList();
        if(!isset($races[$id])) {
            self::NotFound('Race #' . $id);
            return;
        }
        self::DetailPage($races[$id][0], array(
            array('Faction', $races[$id][1]),
            array('Classes', $races[$id][2]),
        ));
    }

    /* ---------- currencies (item based in 3.3.5) ---------- */

    private static function CurrencyList() {
        // entry => category. In 3.3.5 most currencies are items.
        return array(
            29434 => 'Dungeon and Raid', // Badge of Justice
            40752 => 'Dungeon and Raid', // Emblem of Heroism
            40753 => 'Dungeon and Raid', // Emblem of Valor
            45624 => 'Dungeon and Raid', // Emblem of Conquest
            47241 => 'Dungeon and Raid', // Emblem of Triumph
            49426 => 'Dungeon and Raid', // Emblem of Frost
            44990 => 'Dungeon and Raid', // Champion's Seal
            34170 => 'Dungeon and Raid', // Dalaran Jewelcrafter's Token
            43016 => 'Dungeon and Raid', // Dalaran Cooking Award
            37836 => 'Player vs. Player', // Venture Coin
            43589 => 'Player vs. Player', // Wintergrasp Mark of Honor
            20558 => 'Player vs. Player', // Warsong Gulch Mark of Honor
            20559 => 'Player vs. Player', // Arathi Basin Mark of Honor
            20560 => 'Player vs. Player', // Alterac Valley Mark of Honor
            29024 => 'Player vs. Player', // Eye of the Storm Mark of Honor
            42425 => 'Player vs. Player', // Strand of the Ancients Mark of Honor
            47395 => 'Player vs. Player', // Isle of Conquest Mark of Honor
            43228 => 'Miscellaneous', // Stone Keeper's Shard
            38425 => 'Miscellaneous', // Brewfest Prize Token
            21100 => 'Miscellaneous', // Coin of Ancestry
        );
    }

    private static function Currencies() {
        $list = self::CurrencyList();
        $items = self::Rows(DB::World()->select(
            "SELECT `a`.`entry`, `a`.`name`, `a`.`Quality`, `b`.`icon`
             FROM `item_template` AS `a`
             LEFT JOIN `DBPREFIX_icons` AS `b` ON `b`.`displayid` = `a`.`displayid`
             WHERE `a`.`entry` IN (%s)", array_keys($list)));
        $byEntry = array();
        foreach($items as $item) {
            $byEntry[$item['entry']] = $item;
        }
        $rows = array();
        foreach($list as $entry => $category) {
            if(!isset($byEntry[$entry])) {
                continue;
            }
            $item = $byEntry[$entry];
            $rows[] = array(
                self::Cell($item['name'], self::Link('currency', $entry), $item['icon'], $item['Quality']),
                self::Cell($category),
            );
        }
        self::ListPage('Currencies',
            'Item-based currencies of Wrath of the Lich King. Honor and arena points are character values, not items, so they are not listed here.',
            array('Name', 'Category'), $rows);
    }

    private static function Currency($id) {
        $list = self::CurrencyList();
        $item = DB::World()->selectRow(
            "SELECT `a`.`entry`, `a`.`name`, `a`.`Quality`, `a`.`description`, `b`.`icon`
             FROM `item_template` AS `a`
             LEFT JOIN `DBPREFIX_icons` AS `b` ON `b`.`displayid` = `a`.`displayid`
             WHERE `a`.`entry` = %d", $id);
        if(!$item) {
            self::NotFound('Currency #' . $id);
            return;
        }
        $vendors = self::Rows(DB::World()->select(
            "SELECT DISTINCT `c`.`entry`, `c`.`name`
             FROM `npc_vendor` AS `v`
             JOIN `creature_template` AS `c` ON `c`.`entry` = `v`.`entry`
             WHERE `v`.`ExtendedCost` IN (SELECT `id` FROM `DBPREFIX_extended_cost` WHERE `reqitem1` = %d OR `reqitem2` = %d OR `reqitem3` = %d OR `reqitem4` = %d OR `reqitem5` = %d)
             LIMIT 50", $id, $id, $id, $id, $id));
        $rows = array();
        foreach($vendors as $vendor) {
            $rows[] = array(self::Cell($vendor['name'], self::Link('npc', $vendor['entry'])));
        }
        self::DetailPage($item['name'], array(
            array('Category', isset($list[$id]) ? $list[$id] : 'Miscellaneous'),
            array('Item', 'View item page', self::Link('item', $id)),
            array('Description', $item['description']),
        ), 'Vendors accepting this currency', array('Vendor'), $rows);
    }

    /* ---------- factions (DBC names, live quest reputation) ---------- */

    private static function FactionList() {
        return array(
            72 => array('Stormwind', 'Alliance'), 47 => array('Ironforge', 'Alliance'),
            54 => array('Gnomeregan', 'Alliance'), 69 => array('Darnassus', 'Alliance'),
            930 => array('Exodar', 'Alliance'), 76 => array('Orgrimmar', 'Horde'),
            68 => array('Undercity', 'Horde'), 81 => array('Thunder Bluff', 'Horde'),
            530 => array('Darkspear Trolls', 'Horde'), 911 => array('Silvermoon City', 'Horde'),
            59 => array('Thorium Brotherhood', 'Neutral'), 270 => array('Zandalar Tribe', 'Neutral'),
            609 => array('Cenarion Circle', 'Neutral'), 749 => array('Hydraxian Waterlords', 'Neutral'),
            529 => array('Argent Dawn', 'Neutral'), 576 => array('Timbermaw Hold', 'Neutral'),
            809 => array("Shen'dralar", 'Neutral'), 910 => array('Brood of Nozdormu', 'Neutral'),
            933 => array('The Consortium', 'Neutral'), 934 => array('The Scryers', 'Neutral'),
            935 => array("The Sha'tar", 'Neutral'), 941 => array("The Mag'har", 'Horde'),
            942 => array('Cenarion Expedition', 'Neutral'), 946 => array('Honor Hold', 'Alliance'),
            947 => array('Thrallmar', 'Horde'), 978 => array('Kurenai', 'Alliance'),
            989 => array('Keepers of Time', 'Neutral'), 990 => array('The Scale of the Sands', 'Neutral'),
            1011 => array('Lower City', 'Neutral'), 1012 => array('Ashtongue Deathsworn', 'Neutral'),
            1031 => array("Sha'tari Skyguard", 'Neutral'), 1037 => array('Alliance Vanguard', 'Alliance'),
            1038 => array("Ogri'la", 'Neutral'), 1050 => array('Valiance Expedition', 'Alliance'),
            1064 => array('The Taunka', 'Horde'), 1067 => array('Horde Expedition', 'Horde'),
            1068 => array("Explorers' League", 'Alliance'), 1073 => array('The Kalu\'ak', 'Neutral'),
            1077 => array('Shattered Sun Offensive', 'Neutral'), 1085 => array('Warsong Offensive', 'Horde'),
            1090 => array('Kirin Tor', 'Neutral'), 1091 => array('The Wyrmrest Accord', 'Neutral'),
            1094 => array('The Silver Covenant', 'Alliance'), 1098 => array('Knights of the Ebon Blade', 'Neutral'),
            1104 => array('Frenzyheart Tribe', 'Neutral'), 1105 => array('The Oracles', 'Neutral'),
            1106 => array('Argent Crusade', 'Neutral'), 1119 => array('The Sons of Hodir', 'Neutral'),
            1124 => array('The Sunreavers', 'Horde'), 1126 => array('The Frostborn', 'Alliance'),
            1156 => array('The Ashen Verdict', 'Neutral'),
        );
    }

    private static function Factions() {
        $rows = array();
        foreach(self::FactionList() as $id => $faction) {
            $count = DB::World()->selectCell(
                "SELECT COUNT(*) FROM `quest_template`
                 WHERE `RewardFactionID1` = %d OR `RewardFactionID2` = %d OR `RewardFactionID3` = %d
                    OR `RewardFactionID4` = %d OR `RewardFactionID5` = %d",
                $id, $id, $id, $id, $id);
            $rows[] = array(
                self::Cell($faction[0], self::Link('faction', $id)),
                self::Cell($faction[1]),
                self::Cell($count === false ? '-' : $count),
            );
        }
        self::ListPage('Factions', 'Reputation factions. Quest counts come from the world database.',
            array('Name', 'Side', 'Quests Giving Reputation'), $rows);
    }

    private static function Faction($id) {
        $factions = self::FactionList();
        if(!isset($factions[$id])) {
            self::NotFound('Faction #' . $id);
            return;
        }
        $quests = self::Rows(DB::World()->select(
            "SELECT `ID`, `LogTitle`, `QuestLevel`,
                    CASE WHEN `RewardFactionID1` = %d THEN `RewardFactionValue1`
                         WHEN `RewardFactionID2` = %d THEN `RewardFactionValue2`
                         WHEN `RewardFactionID3` = %d THEN `RewardFactionValue3`
                         WHEN `RewardFactionID4` = %d THEN `RewardFactionValue4`
                         ELSE `RewardFactionValue5` END AS `rep`
             FROM `quest_template`
             WHERE `RewardFactionID1` = %d OR `RewardFactionID2` = %d OR `RewardFactionID3` = %d
                OR `RewardFactionID4` = %d OR `RewardFactionID5` = %d
             ORDER BY `QuestLevel` ASC LIMIT 100",
            $id, $id, $id, $id, $id, $id, $id, $id, $id));
        $rows = array();
        foreach($quests as $quest) {
            $rows[] = array(
                self::Cell($quest['LogTitle'], self::Link('quest', $quest['ID'])),
                self::Cell($quest['QuestLevel'] > 0 ? $quest['QuestLevel'] : '-'),
                self::Cell($quest['rep']),
            );
        }
        self::DetailPage($factions[$id][0],
            array(array('Side', $factions[$id][1])),
            'Quests giving reputation', array('Quest', 'Level', 'Reputation'), $rows);
    }

    /* ---------- hunter pets ---------- */

    private static function Pets() {
        $pets = self::Rows(DB::World()->select(
            "SELECT `entry`, `name`, `subname`, `minlevel`, `maxlevel`, `family`, `rank`
             FROM `creature_template`
             WHERE `type` = 1 AND (`type_flags` & 1) <> 0
             ORDER BY `minlevel` ASC, `name` ASC
             LIMIT 300"));
        $rows = array();
        foreach($pets as $pet) {
            $rows[] = array(
                self::Cell($pet['name'], self::Link('pet', $pet['entry'])),
                self::Cell($pet['minlevel'] == $pet['maxlevel'] ? $pet['minlevel'] : $pet['minlevel'] . ' - ' . $pet['maxlevel']),
                self::Cell($pet['family'] > 0 ? $pet['family'] : '-'),
                self::Cell($pet['rank'] > 0 ? 'Rare/Elite' : 'Normal'),
            );
        }
        self::ListPage('Hunter Pets',
            count($rows) . ' tameable beasts shown (first 300 by level). Family is the creature family id from the world database.',
            array('Name', 'Level', 'Family ID', 'Rank'), $rows);
    }

    private static function Pet($id) {
        $pet = DB::World()->selectRow(
            "SELECT `entry`, `name`, `subname`, `minlevel`, `maxlevel`, `family`, `rank`, `type`, `type_flags`
             FROM `creature_template` WHERE `entry` = %d", $id);
        if(!$pet) {
            self::NotFound('Pet #' . $id);
            return;
        }
        $spawns = DB::World()->selectCell("SELECT COUNT(*) FROM `creature` WHERE `id` = %d", $id);
        self::DetailPage($pet['name'], array(
            array('Level', $pet['minlevel'] == $pet['maxlevel'] ? $pet['minlevel'] : $pet['minlevel'] . ' - ' . $pet['maxlevel']),
            array('Family ID', $pet['family']),
            array('Tameable', ($pet['type'] == 1 && ($pet['type_flags'] & 1)) ? 'Yes' : 'No'),
            array('Spawns in world', $spawns === false ? '-' : $spawns),
            array('NPC page', 'View NPC page', self::Link('npc', $id)),
        ));
    }

    /* ---------- objects ---------- */

    private static function ObjectTypes() {
        return array(0 => 'Door', 1 => 'Button', 2 => 'Quest Giver', 3 => 'Chest',
            4 => 'Binder', 5 => 'Generic', 6 => 'Trap', 7 => 'Chair',
            8 => 'Spell Focus', 9 => 'Text', 10 => 'Goober', 11 => 'Transport',
            12 => 'Area Damage', 13 => 'Camera', 14 => 'Map Object', 15 => 'MO Transport',
            16 => 'Duel Arbiter', 17 => 'Fishing Node', 18 => 'Summoning Ritual',
            19 => 'Mailbox', 20 => 'Auction House', 21 => 'Guard Post',
            22 => 'Spell Caster', 23 => 'Meeting Stone', 24 => 'Flag Stand',
            25 => 'Fishing Hole', 26 => 'Flag Drop', 27 => 'Mini Game',
            28 => 'Lottery Kiosk', 29 => 'Capture Point', 30 => 'Aura Generator',
            31 => 'Dungeon Difficulty', 32 => 'Barber Chair', 33 => 'Destructible Building',
            34 => 'Guild Bank', 35 => 'Trap Door');
    }

    private static function Objects() {
        $types = self::ObjectTypes();
        $objects = self::Rows(DB::World()->select(
            "SELECT `entry`, `name`, `type` FROM `gameobject_template`
             WHERE `name` <> '' ORDER BY `name` ASC LIMIT 300"));
        $rows = array();
        foreach($objects as $object) {
            $rows[] = array(
                self::Cell($object['name'], self::Link('object', $object['entry'])),
                self::Cell(isset($types[$object['type']]) ? $types[$object['type']] : $object['type']),
            );
        }
        self::ListPage('Objects', count($rows) . ' objects shown (first 300 by name).',
            array('Name', 'Type'), $rows);
    }

    private static function ObjectPage($id) {
        $types = self::ObjectTypes();
        $object = DB::World()->selectRow(
            "SELECT `entry`, `name`, `type`, `size`, `data1` FROM `gameobject_template` WHERE `entry` = %d", $id);
        if(!$object) {
            self::NotFound('Object #' . $id);
            return;
        }
        $spawns = DB::World()->selectCell("SELECT COUNT(*) FROM `gameobject` WHERE `id` = %d", $id);
        $rows = array();
        if($object['type'] == 3 && $object['data1'] > 0) {
            $loot = self::Rows(DB::World()->select(
                "SELECT `l`.`Item`, `l`.`Chance`, `i`.`name`, `i`.`Quality`, `ic`.`icon`
                 FROM `gameobject_loot_template` AS `l`
                 LEFT JOIN `item_template` AS `i` ON `i`.`entry` = `l`.`Item`
                 LEFT JOIN `DBPREFIX_icons` AS `ic` ON `ic`.`displayid` = `i`.`displayid`
                 WHERE `l`.`Entry` = %d AND `l`.`Item` > 0
                 ORDER BY `l`.`Chance` DESC LIMIT 100", $object['data1']));
            foreach($loot as $item) {
                $rows[] = array(
                    self::Cell($item['name'] ? $item['name'] : 'Item #' . $item['Item'],
                        self::Link('item', $item['Item']), $item['icon'], $item['Quality']),
                    self::Cell($item['Chance'] . '%'),
                );
            }
        }
        self::DetailPage($object['name'], array(
            array('Type', isset($types[$object['type']]) ? $types[$object['type']] : $object['type']),
            array('Size', $object['size']),
            array('Spawns in world', $spawns === false ? '-' : $spawns),
        ), $rows ? 'Loot' : null, array('Item', 'Chance'), $rows);
    }

    /* ---------- skills / spells / titles (wowhead_* tables) ---------- */

    private static function Skills() {
        $skills = self::Rows(DB::World()->select(
            "SELECT `id`, `name_%s` AS `name`, `name_en` AS `name_en`
             FROM `DBPREFIX_skills` ORDER BY `name_en` ASC", self::Locale()));
        $rows = array();
        foreach($skills as $skill) {
            $rows[] = array(self::Cell(
                $skill['name'] ? $skill['name'] : $skill['name_en'],
                self::Link('skill', $skill['id'])));
        }
        self::ListPage('Professions & Skills', count($rows) . ' skills found.',
            array('Name'), $rows);
    }

    private static function Skill($id) {
        $skill = DB::World()->selectRow(
            "SELECT `id`, `name_%s` AS `name`, `name_en` AS `name_en`
             FROM `DBPREFIX_skills` WHERE `id` = %d", self::Locale(), $id);
        if(!$skill) {
            self::NotFound('Skill #' . $id);
            return;
        }
        $items = self::Rows(DB::World()->select(
            "SELECT `a`.`entry`, `a`.`name`, `a`.`Quality`, `a`.`RequiredSkillRank`, `b`.`icon`
             FROM `item_template` AS `a`
             LEFT JOIN `DBPREFIX_icons` AS `b` ON `b`.`displayid` = `a`.`displayid`
             WHERE `a`.`RequiredSkill` = %d
             ORDER BY `a`.`RequiredSkillRank` ASC LIMIT 100", $id));
        $rows = array();
        foreach($items as $item) {
            $rows[] = array(
                self::Cell($item['name'], self::Link('item', $item['entry']), $item['icon'], $item['Quality']),
                self::Cell($item['RequiredSkillRank']),
            );
        }
        self::DetailPage($skill['name'] ? $skill['name'] : $skill['name_en'],
            array(array('Skill ID', $id)),
            'Items requiring this skill', array('Name', 'Required Rank'), $rows);
    }

    private static function Spells() {
        $spells = self::Rows(DB::World()->select(
            "SELECT `a`.`id`, `a`.`SpellName_%s` AS `name`, `a`.`SpellName_en` AS `name_en`,
                    `a`.`Rank_1` AS `rank`, `a`.`spellLevel` AS `level`, `b`.`icon`
             FROM `DBPREFIX_spell` AS `a`
             LEFT JOIN `DBPREFIX_spell_icon` AS `b` ON `b`.`id` = `a`.`SpellIconID`
             WHERE `a`.`SpellName_en` <> ''
             ORDER BY `a`.`spellLevel` ASC, `a`.`id` ASC
             LIMIT 300", self::Locale()));
        $rows = array();
        foreach($spells as $spell) {
            $rows[] = array(
                self::Cell($spell['name'] ? $spell['name'] : $spell['name_en'],
                    self::Link('spell', $spell['id']), $spell['icon']),
                self::Cell($spell['rank'] ? $spell['rank'] : '-'),
                self::Cell($spell['level'] > 0 ? $spell['level'] : '-'),
            );
        }
        self::ListPage('Spells', count($rows) . ' spells shown (first 300 by level). Use search to find a specific spell.',
            array('Name', 'Rank', 'Level'), $rows);
    }

    // wowhead_spell is a trimmed Spell.dbc dump and its exact column
    // set varies between imports, so the spell page reads the whole
    // row and picks fields by name (case-insensitive, several known
    // aliases). A missing column simply hides that detail line
    // instead of breaking the query with an unknown-column error.
    private static function SpellField($spell, $names) {
        foreach($names as $name) {
            foreach($spell as $key => $value) {
                if(strcasecmp($key, $name) === 0 && $value !== null && $value !== '') {
                    return $value;
                }
            }
        }
        return null;
    }

    private static function SpellSeconds($ms) {
        if($ms === null || $ms === '' || $ms < 0) {
            return null;
        }
        if($ms == 0) {
            return '0 seconds';
        }
        $sec = $ms / 1000;
        $text = ($sec == floor($sec)) ? (string) (int) $sec
            : rtrim(rtrim(number_format($sec, 2, '.', ''), '0'), '.');
        return $text . ($sec == 1 ? ' second' : ' seconds');
    }

    private static function SpellSchools($spell) {
        $mask = self::SpellField($spell, array('SchoolMask', 'schoolMask', 'School', 'school'));
        $schools = array(1 => 'Physical', 2 => 'Holy', 4 => 'Fire', 8 => 'Nature',
            16 => 'Frost', 32 => 'Shadow', 64 => 'Arcane');
        $names = array();
        foreach($schools as $bit => $name) {
            if($mask & $bit) {
                $names[] = $name;
            }
        }
        // Mask 0 is how internal/cooldown spells are stored; the
        // official page still calls them Physical.
        return $names ? $names : array('Physical');
    }

    private static function SpellDescription($spell) {
        $locale = self::Locale();
        $text = self::SpellField($spell, array(
            'Description_' . $locale, 'Description_en', 'Description_1', 'Description',
            'ToolTip_' . $locale, 'ToolTip_en', 'ToolTip_1', 'ToolTip',
            'Tooltip_' . $locale, 'Tooltip_en', 'Tooltip'));
        if($text === null) {
            return null;
        }
        // Substitute the common $sN/$mN value codes from effect base
        // points when present, drop the rest instead of printing raw
        // codes like the old page would have.
        for($i = 1; $i <= 3; $i++) {
            $base = self::SpellField($spell, array(
                'EffectBasePoints_' . $i, 'EffectBasePoints' . $i, 'effectBasePoints_' . $i));
            $value = $base === null ? '' : (string) abs((int) $base + 1);
            $text = str_ireplace(array('$s' . $i, '$m' . $i, '$M' . $i), $value, $text);
            $amp = self::SpellField($spell, array('EffectAmplitude_' . $i, 'EffectAmplitude' . $i));
            $text = str_ireplace('$t' . $i, $amp === null ? '' : (string) max(1, round($amp / 1000)), $text);
        }
        $text = str_replace(array('$b', '$B'), "\n", $text);
        $text = preg_replace('/\$[a-zA-Z][0-9]*/', '', $text);
        $text = preg_replace('/[ \t]+/', ' ', $text);
        return trim($text) !== '' ? trim($text) : null;
    }

    private static function SpellEffectName($effect, $aura) {
        $effects = array(1 => 'Instakill', 2 => 'School Damage', 3 => 'Dummy',
            5 => 'Teleport Units', 6 => 'Apply Aura', 7 => 'Environmental Damage',
            8 => 'Power Drain', 9 => 'Health Leech', 10 => 'Heal', 11 => 'Bind',
            12 => 'Portal', 16 => 'Quest Complete', 17 => 'Weapon Damage (No School)',
            18 => 'Resurrect', 19 => 'Add Extra Attacks', 24 => 'Create Item',
            27 => 'Persistent Area Aura', 28 => 'Summon', 29 => 'Leap',
            30 => 'Energize', 31 => 'Weapon % Damage', 33 => 'Open Lock',
            35 => 'Apply Area Aura (Party)', 36 => 'Learn Spell', 38 => 'Dispel',
            39 => 'Language', 41 => 'Jump', 44 => 'Skill Step', 47 => 'Trade Skill',
            48 => 'Stealth', 53 => 'Enchant Item', 54 => 'Enchant Item (Temporary)',
            55 => 'Tame Creature', 56 => 'Summon Pet', 57 => 'Learn Pet Spell',
            58 => 'Weapon Damage', 59 => 'Create Random Item', 60 => 'Proficiency',
            62 => 'Power Burn', 63 => 'Threat', 64 => 'Trigger Spell',
            65 => 'Apply Area Aura (Raid)', 67 => 'Heal Max Health',
            68 => 'Interrupt Cast', 69 => 'Distract', 71 => 'Pickpocket',
            73 => 'Untrain Talents', 74 => 'Apply Glyph', 76 => 'Summon Object',
            77 => 'Script Effect', 78 => 'Attack', 79 => 'Sanctuary',
            80 => 'Add Combo Points', 82 => 'Bind Sight', 83 => 'Duel',
            85 => 'Summon Player', 86 => 'Activate Object');
        if(!isset($effects[$effect])) {
            return 'Effect #' . $effect;
        }
        if($effect == 6 && $aura) {
            $auras = array(2 => 'Mod Possess', 3 => 'Periodic Damage', 4 => 'Dummy',
                5 => 'Mod Confuse', 6 => 'Mod Charm', 7 => 'Mod Fear',
                8 => 'Periodic Heal', 9 => 'Mod Attack Speed', 12 => 'Mod Stun',
                13 => 'Mod Damage Done', 14 => 'Mod Damage Taken', 15 => 'Damage Shield',
                16 => 'Mod Stealth', 18 => 'Mod Invisibility', 21 => 'Mod Power Regen',
                22 => 'Mod Resistance', 23 => 'Periodic Trigger Spell',
                24 => 'Periodic Energize', 26 => 'Mod Root', 27 => 'Mod Silence',
                29 => 'Mod Stat', 31 => 'Mod Increase Speed',
                32 => 'Mod Increase Mounted Speed', 33 => 'Mod Decrease Speed',
                36 => 'Mod Shapeshift', 37 => 'Effect Immunity', 39 => 'School Immunity',
                40 => 'Damage Immunity', 42 => 'Proc Trigger Spell',
                44 => 'Track Creatures', 45 => 'Track Resources', 49 => 'Mod Dodge',
                51 => 'Mod Block Chance', 56 => 'Transform', 59 => 'Mod Damage Done (Creature)',
                77 => 'Mechanic Immunity', 79 => 'Mod Damage % Taken',
                80 => 'Mod Health Regen %', 85 => 'Mod Power Regen %',
                87 => 'Mod Damage % Taken (School)', 91 => 'Mod Healing Done',
                99 => 'Mod Attack Power', 101 => 'Mod Resistance %',
                107 => 'Add Flat Modifier', 108 => 'Add % Modifier',
                109 => 'Proc Trigger Spell With Value', 118 => 'Mod Healing % Done',
                123 => 'Mod Target Resistance', 124 => 'Mod Ranged Attack Power',
                135 => 'Mod Healing Taken', 137 => 'Mod Total Stat %',
                142 => 'Mod Base Resistance %', 143 => 'Mod Resistance Exclusive',
                168 => 'Mod Damage Done % (Creature)', 182 => 'Mod Resistance of Stat %',
                189 => 'Mod Rating', 226 => 'Periodic Dummy', 231 => 'Proc Trigger Spell With Value',
                234 => 'Mechanic Duration Mod', 237 => 'Mod Spell Damage of Attack Power',
                238 => 'Mod Spell Healing of Attack Power', 239 => 'Mod Scale 2',
                240 => 'Mod Expertise', 242 => 'Spell Trigger Damage',
                246 => 'Mod AOE Damage Avoidance', 269 => 'Mod Ignore Target Resist',
                271 => 'Mod Damage From Caster', 272 => 'Ignore Spell Reflect',
                274 => 'Mod Block Value %', 283 => 'Mod Healing Received',
                291 => 'Mod XP %', 310 => 'Mod Creature AOE Damage Avoidance',
                315 => 'Absorb Damage');
            return 'Apply Aura: ' . (isset($auras[$aura]) ? $auras[$aura] : 'Aura #' . $aura);
        }
        return $effects[$effect];
    }

    private static function Spell($id) {
        $spell = DB::World()->selectRow(
            "SELECT `a`.*, `b`.`icon` AS `icon_name`
             FROM `DBPREFIX_spell` AS `a`
             LEFT JOIN `DBPREFIX_spell_icon` AS `b` ON `b`.`id` = `a`.`SpellIconID`
             WHERE `a`.`id` = %d", $id);
        if(!$spell) {
            self::NotFound('Spell #' . $id);
            return;
        }
        $locale = self::Locale();
        $name = self::SpellField($spell, array('SpellName_' . $locale, 'SpellName_en', 'name'));
        $rank = self::SpellField($spell, array('Rank_1', 'Rank_' . $locale, 'Rank_en', 'Rank'));
        $level = (int) self::SpellField($spell, array('spellLevel', 'SpellLevel', 'level'));
        $schools = self::SpellSchools($spell);
        $description = self::SpellDescription($spell);

        // Tooltip lines, official style: cost / range, cast / cooldown.
        $powerTypes = array(0 => 'Mana', 1 => 'Rage', 2 => 'Focus', 3 => 'Energy',
            4 => 'Happiness', 5 => 'Runes', 6 => 'Runic Power');
        $powerType = self::SpellField($spell, array('powerType', 'PowerType'));
        $cost = self::SpellField($spell, array('manaCost', 'ManaCost', 'powerCost'));
        $costPct = self::SpellField($spell, array('manaCostPct', 'ManaCostPct'));
        $costText = 'None';
        if($costPct) {
            $costText = $costPct . '% of base ' . (isset($powerTypes[$powerType]) ? strtolower($powerTypes[$powerType]) : 'mana');
        } elseif($cost) {
            $costText = $cost . ' ' . (isset($powerTypes[$powerType]) ? $powerTypes[$powerType] : 'Mana');
        }
        $recovery = self::SpellField($spell, array('RecoveryTime', 'recoveryTime'));
        $categoryRecovery = self::SpellField($spell, array('CategoryRecoveryTime', 'categoryRecoveryTime'));
        $cooldownMs = max((int) $recovery, (int) $categoryRecovery);
        $gcd = self::SpellField($spell, array('StartRecoveryTime', 'startRecoveryTime'));
        $castMs = self::SpellField($spell, array('CastingTime', 'castingTime', 'CastTime'));
        $castText = $castMs === null ? null
            : ($castMs == 0 ? 'Instant' : self::SpellSeconds($castMs) . ' cast');

        $details = array();
        $details[] = array('Cost', $costText);
        if($castText !== null) {
            $details[] = array('Cast time', $castText);
        }
        $details[] = array('Cooldown', $cooldownMs > 0 ? self::SpellSeconds($cooldownMs) : 'n/a');
        if($gcd !== null) {
            $details[] = array('GCD', self::SpellSeconds($gcd));
        }
        $details[] = array('School', implode(', ', $schools));
        $mechanic = self::SpellField($spell, array('Mechanic', 'mechanic'));
        $mechanics = array(1 => 'Charm', 2 => 'Disoriented', 3 => 'Disarmed', 4 => 'Distracted',
            5 => 'Fleeing', 6 => 'Gripped', 7 => 'Rooted', 8 => 'Slowed', 9 => 'Silenced',
            10 => 'Asleep', 11 => 'Snared', 12 => 'Stunned', 13 => 'Frozen', 14 => 'Incapacitated',
            15 => 'Bleeding', 16 => 'Healing', 17 => 'Polymorphed', 18 => 'Banished',
            19 => 'Shielded', 20 => 'Shackled', 21 => 'Mounted', 22 => 'Infected',
            23 => 'Turned', 24 => 'Horrified', 25 => 'Invulnerable', 26 => 'Interrupted',
            27 => 'Dazed', 28 => 'Discovery', 29 => 'Immune Shield', 30 => 'Sapped',
            31 => 'Enraged');
        $details[] = array('Mechanic', isset($mechanics[$mechanic]) ? $mechanics[$mechanic] : 'n/a');
        $dispel = self::SpellField($spell, array('DispelType', 'Dispel', 'dispelType'));
        $dispels = array(1 => 'Magic', 2 => 'Curse', 3 => 'Disease', 4 => 'Poison',
            5 => 'Stealth', 6 => 'Invisibility', 7 => 'All', 8 => 'Special', 9 => 'Enrage');
        $details[] = array('Dispel type', isset($dispels[$dispel]) ? $dispels[$dispel] : 'n/a');
        for($i = 1; $i <= 3; $i++) {
            $effect = self::SpellField($spell, array('Effect_' . $i, 'Effect' . $i, 'effect_' . $i));
            if(!$effect) {
                continue;
            }
            $aura = self::SpellField($spell, array('EffectApplyAuraName_' . $i, 'EffectApplyAuraName' . $i));
            $base = self::SpellField($spell, array('EffectBasePoints_' . $i, 'EffectBasePoints' . $i));
            $text = self::SpellEffectName((int) $effect, (int) $aura);
            if($base !== null && $base != 0 && $base != -1) {
                $text .= ' (Value: ' . ((int) $base + 1) . ')';
            }
            $trigger = self::SpellField($spell, array('EffectTriggerSpell_' . $i, 'EffectTriggerSpell' . $i));
            if($trigger) {
                $text .= ' - triggers spell #' . (int) $trigger;
            }
            $details[] = array('Effect #' . $i, $text);
        }
        if($rank) {
            $details[] = array('Rank', $rank);
        }
        if($level > 0) {
            $details[] = array('Level', $level);
        }
        $details[] = array('Spell ID', $id);

        // Related: other ranks, items, trainers, NPCs casting it, quests.
        $related = array();
        if($name) {
            $ranks = self::Rows(DB::World()->select(
                "SELECT `a`.`id`, `a`.`Rank_1` AS `rank`, `a`.`spellLevel` AS `level`, `b`.`icon`
                 FROM `DBPREFIX_spell` AS `a`
                 LEFT JOIN `DBPREFIX_spell_icon` AS `b` ON `b`.`id` = `a`.`SpellIconID`
                 WHERE `a`.`SpellName_en` = '%s' AND `a`.`id` <> %d
                 ORDER BY `a`.`spellLevel` ASC, `a`.`id` ASC LIMIT 50",
                self::SpellField($spell, array('SpellName_en', 'name')), $id));
            $rows = array();
            foreach($ranks as $row) {
                $rows[] = array(
                    self::Cell($name, self::Link('spell', $row['id']), $row['icon']),
                    self::Cell($row['rank'] ? $row['rank'] : '-'),
                    self::Cell($row['level'] > 0 ? $row['level'] : '-'),
                );
            }
            if($rows) {
                $related[] = array('title' => 'Other ranks', 'columns' => array('Name', 'Rank', 'Level'), 'rows' => $rows);
            }
        }
        $items = self::Rows(DB::World()->select(
            "SELECT `a`.`entry`, `a`.`name`, `a`.`Quality`, `b`.`icon`
             FROM `item_template` AS `a`
             LEFT JOIN `DBPREFIX_icons` AS `b` ON `b`.`displayid` = `a`.`displayid`
             WHERE `a`.`spellid_1` = %d OR `a`.`spellid_2` = %d OR `a`.`spellid_3` = %d
                OR `a`.`spellid_4` = %d OR `a`.`spellid_5` = %d
             LIMIT 50", $id, $id, $id, $id, $id));
        $rows = array();
        foreach($items as $item) {
            $rows[] = array(self::Cell($item['name'], self::Link('item', $item['entry']), $item['icon'], $item['Quality']));
        }
        if($rows) {
            $related[] = array('title' => 'Items with this spell', 'columns' => array('Name'), 'rows' => $rows);
        }
        $npcs = self::Rows(DB::World()->select(
            "SELECT DISTINCT `c`.`entry`, `c`.`name`, `c`.`minlevel`, `c`.`maxlevel`
             FROM `creature_template_spell` AS `s`
             JOIN `creature_template` AS `c` ON `c`.`entry` = `s`.`CreatureID`
             WHERE `s`.`Spell` = %d ORDER BY `c`.`name` ASC LIMIT 50", $id));
        $rows = array();
        foreach($npcs as $npc) {
            $rows[] = array(
                self::Cell($npc['name'], self::Link('npc', $npc['entry'])),
                self::Cell($npc['minlevel'] == $npc['maxlevel'] ? $npc['minlevel'] : $npc['minlevel'] . ' - ' . $npc['maxlevel']),
            );
        }
        if($rows) {
            $related[] = array('title' => 'Cast by NPCs', 'columns' => array('Name', 'Level'), 'rows' => $rows);
        }
        // Current AzerothCore: trainer_spell + creature_default_trainer.
        // Older cores still have npc_trainer, so fall back to it.
        $trainers = DB::World()->select(
            "SELECT DISTINCT `c`.`entry`, `c`.`name`
             FROM `trainer_spell` AS `t`
             JOIN `creature_default_trainer` AS `d` ON `d`.`TrainerId` = `t`.`TrainerId`
             JOIN `creature_template` AS `c` ON `c`.`entry` = `d`.`CreatureId`
             WHERE `t`.`SpellId` = %d ORDER BY `c`.`name` ASC LIMIT 50", $id);
        if($trainers === false) {
            $trainers = DB::World()->select(
                "SELECT DISTINCT `c`.`entry`, `c`.`name`
                 FROM `npc_trainer` AS `t`
                 JOIN `creature_template` AS `c` ON `c`.`entry` = `t`.`ID`
                 WHERE `t`.`SpellID` = %d ORDER BY `c`.`name` ASC LIMIT 50", $id);
        }
        $trainers = self::Rows($trainers);
        $rows = array();
        foreach($trainers as $npc) {
            $rows[] = array(self::Cell($npc['name'], self::Link('npc', $npc['entry'])));
        }
        if($rows) {
            $related[] = array('title' => 'Taught by', 'columns' => array('Name'), 'rows' => $rows);
        }
        $quests = self::Rows(DB::World()->select(
            "SELECT `ID`, `LogTitle` FROM `quest_template`
             WHERE `RewardSpell` = %d ORDER BY `ID` ASC LIMIT 50", $id));
        $rows = array();
        foreach($quests as $quest) {
            $rows[] = array(self::Cell($quest['LogTitle'], self::Link('quest', $quest['ID'])));
        }
        if($rows) {
            $related[] = array('title' => 'Reward from quests', 'columns' => array('Name'), 'rows' => $rows);
        }

        self::$m_data = array(
            'title' => $name,
            'spell_page' => array(
                'id' => $id,
                'name' => $name,
                'rank' => $rank,
                'level' => $level,
                'icon' => isset($spell['icon_name']) ? $spell['icon_name'] : null,
                'school' => implode(', ', $schools),
                'cost' => $costText,
                'cast' => $castText,
                'cooldown' => $cooldownMs > 0 ? self::SpellSeconds($cooldownMs) . ' cooldown' : null,
                'description' => $description,
                'details' => $details,
                'related' => $related,
            ),
        );
    }

    private static function Titles() {
        $titles = self::Rows(DB::World()->select(
            "SELECT `id`, `title_M_%s` AS `title` FROM `DBPREFIX_titles`
             WHERE `title_M_%s` <> '' ORDER BY `id` ASC",
            self::Locale(), self::Locale()));
        $rows = array();
        foreach($titles as $title) {
            $rows[] = array(self::Cell($title['title'], self::Link('title', $title['id'])));
        }
        self::ListPage('Titles', count($rows) . ' titles found.', array('Name'), $rows);
    }

    private static function Title($id) {
        $title = DB::World()->selectRow(
            "SELECT `id`, `title_M_%s` AS `title_m`, `title_F_%s` AS `title_f`
             FROM `DBPREFIX_titles` WHERE `id` = %d",
            self::Locale(), self::Locale(), $id);
        if(!$title) {
            self::NotFound('Title #' . $id);
            return;
        }
        $achievements = self::Rows(DB::World()->select(
            "SELECT `a`.`id`, `a`.`name_%s` AS `name`
             FROM `achievement_reward` AS `r`
             JOIN `DBPREFIX_achievement` AS `a` ON `a`.`id` = `r`.`ID`
             WHERE `r`.`TitleA` = %d OR `r`.`TitleH` = %d
             LIMIT 50", self::Locale(), $id, $id));
        $rows = array();
        foreach($achievements as $ach) {
            $rows[] = array(self::Cell($ach['name'], self::Link('achievement', $ach['id'])));
        }
        self::DetailPage($title['title_m'], array(
            array('Male title', $title['title_m']),
            array('Female title', $title['title_f']),
        ), 'Awarded by achievements', array('Achievement'), $rows);
    }

    /* ---------- world events & zones ---------- */

    private static function Events() {
        $events = self::Rows(DB::World()->select(
            "SELECT `eventEntry` AS `id`, `description`, `start_time`, `end_time`, `holiday`
             FROM `game_event`
             WHERE `description` <> ''
             ORDER BY `eventEntry` ASC LIMIT 300"));
        $rows = array();
        foreach($events as $event) {
            $rows[] = array(
                self::Cell($event['description'], self::Link('event', $event['id'])),
                self::Cell($event['holiday'] > 0 ? 'Holiday' : 'World event'),
                self::Cell($event['start_time']),
                self::Cell($event['end_time']),
            );
        }
        self::ListPage('World Events', count($rows) . ' events found in the world database.',
            array('Name', 'Type', 'Starts', 'Ends'), $rows);
    }

    private static function EventPage($id) {
        $event = DB::World()->selectRow(
            "SELECT `eventEntry` AS `id`, `description`, `start_time`, `end_time`,
                    `occurence`, `length`, `holiday`
             FROM `game_event` WHERE `eventEntry` = %d", $id);
        if(!$event) {
            self::NotFound('Event #' . $id);
            return;
        }
        $creatures = DB::World()->selectCell(
            "SELECT COUNT(*) FROM `game_event_creature` WHERE `eventEntry` = %d", $id);
        $objects = DB::World()->selectCell(
            "SELECT COUNT(*) FROM `game_event_gameobject` WHERE `eventEntry` = %d", $id);
        self::DetailPage($event['description'], array(
            array('Type', $event['holiday'] > 0 ? 'Holiday' : 'World event'),
            array('Starts', $event['start_time']),
            array('Ends', $event['end_time']),
            array('Occurrence (minutes)', $event['occurence']),
            array('Length (minutes)', $event['length']),
            array('Event creatures', $creatures === false ? '-' : $creatures),
            array('Event objects', $objects === false ? '-' : $objects),
        ));
    }

    private static function Zones() {
        $zones = self::Rows(DB::World()->select(
            "SELECT `id`, `name_%s` AS `name`, `name_en` AS `name_en`, `mapID`, `zoneID`
             FROM `DBPREFIX_areas`
             WHERE `name_en` <> ''
             ORDER BY `name_en` ASC LIMIT 500", self::Locale()));
        $rows = array();
        foreach($zones as $zone) {
            $rows[] = array(
                self::Cell($zone['name'] ? $zone['name'] : $zone['name_en'], self::Link('zone', $zone['id'])),
                self::Cell($zone['mapID']),
                self::Cell($zone['zoneID'] > 0 ? $zone['zoneID'] : '-'),
            );
        }
        self::ListPage('Zones', count($rows) . ' zones and areas shown (first 500 by name).',
            array('Name', 'Map ID', 'Parent Zone ID'), $rows);
    }

    private static function Zone($id) {
        $zone = DB::World()->selectRow(
            "SELECT `id`, `name_%s` AS `name`, `name_en` AS `name_en`, `mapID`, `zoneID`
             FROM `DBPREFIX_areas` WHERE `id` = %d", self::Locale(), $id);
        if(!$zone) {
            self::NotFound('Zone #' . $id);
            return;
        }
        $quests = self::Rows(DB::World()->select(
            "SELECT `ID`, `LogTitle`, `QuestLevel` FROM `quest_template`
             WHERE `QuestSortID` = %d ORDER BY `QuestLevel` ASC LIMIT 100", $id));
        $rows = array();
        foreach($quests as $quest) {
            $rows[] = array(
                self::Cell($quest['LogTitle'], self::Link('quest', $quest['ID'])),
                self::Cell($quest['QuestLevel'] > 0 ? $quest['QuestLevel'] : '-'),
            );
        }
        self::DetailPage($zone['name'] ? $zone['name'] : $zone['name_en'], array(
            array('Map ID', $zone['mapID']),
            array('Parent Zone ID', $zone['zoneID'] > 0 ? $zone['zoneID'] : '-'),
        ), 'Quests in this zone', array('Quest', 'Level'), $rows);
    }
}
