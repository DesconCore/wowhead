<?php

/**
 * Copyright (C) 2010-2011 Shadez <https://github.com/Shadez>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
 **/

Class WoW_Search extends WoW_Abstract {
    private static $m_results = array();
    private static $m_query = '';
    
    public static function InitPage($page_type, $category) {
        if($page_type != 'search') {
            WoW_Log::WriteError('%s : wrong page type (%s)!', __METHOD__, $page_type);
            return false;
        }
        if(!isset($_GET['q'])) {
            WoW::RedirectTo();
        }
        if($_GET['q'] == null) {
            WoW::RedirectTo();
        }
        WoW_Template::SetPageData('search_query', $_GET['q']);
        self::$m_query = $_GET['q'];
        if(isset($_GET['opensearch']) || isset($_GET['json'])) {
            self::LiveSearch();
        }
        WoW_Template::SetPageData('disable_breadcrumb', true);
        WoW_Template::SetPageData('activeTab', 0);
        // Do search
        self::PerformSearch();
    }
    
    // Live-search suggestions (global.js asks search?q=...&opensearch
    // while typing). This used to return a hard-coded sample answer
    // for "ragnaros", so the term never matched and no suggestion
    // ever appeared. Answer with the real results, in the shape
    // global.js expects: [query, [names], [], [], [], [], [],
    // [[type, id, icon, extra], ...]] with the same type ids as
    // g_types (1 npc, 2 object, 3 item, 5 quest, 6 spell, 7 zone,
    // 15 skill).
    private static function LiveSearch() {
        self::PerformSearch();
        $names = array();
        $data = array();
        $add = function($type, $id, $name, $icon = null, $extra = null) use (&$names, &$data) {
            if(count($names) >= 10) {
                return;
            }
            $names[] = (string) $name;
            $row = array($type, (int) $id);
            if($icon !== null || $extra !== null) {
                $row[] = $icon;
            }
            if($extra !== null) {
                $row[] = $extra;
            }
            $data[] = $row;
        };
        $onlyType = isset($_GET['type']) ? (int) $_GET['type'] : 0;
        $want = function($type) use ($onlyType) {
            return $onlyType === 0 || $onlyType === $type;
        };
        if($want(3) && !empty(self::$m_results['items'])) {
            foreach(self::$m_results['items'] as $row) {
                $add(3, $row['entry'], $row['name'],
                    isset($row['icon']) ? $row['icon'] : null,
                    isset($row['quality']) ? (int) $row['quality'] : null);
            }
        }
        if($want(1) && !empty(self::$m_results['npcs'])) {
            foreach(self::$m_results['npcs'] as $row) {
                $add(1, $row['id'], $row['name']);
            }
        }
        if($want(5) && !empty(self::$m_results['quests'])) {
            foreach(self::$m_results['quests'] as $row) {
                $add(5, $row['id'], $row['name']);
            }
        }
        if($want(6) && !empty(self::$m_results['spells'])) {
            foreach(self::$m_results['spells'] as $row) {
                $add(6, $row['id'], $row['name'],
                    isset($row['icon']) ? $row['icon'] : null,
                    !empty($row['rank']) ? $row['rank'] : null);
            }
        }
        if($want(2) && !empty(self::$m_results['objects'])) {
            foreach(self::$m_results['objects'] as $row) {
                $add(2, $row['id'], $row['name']);
            }
        }
        if($want(15) && !empty(self::$m_results['skills'])) {
            foreach(self::$m_results['skills'] as $row) {
                $add(15, $row['id'], $row['name']);
            }
        }
        if($want(7) && !empty(self::$m_results['zones'])) {
            foreach(self::$m_results['zones'] as $row) {
                $add(7, $row['id'], $row['name']);
            }
        }
        header('Content-type: text/javascript');
        echo json_encode(array(self::$m_query, $names, array(), array(),
            array(), array(), array(), $data), JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    private static function PerformSearch() {
        self::PerformItemsSearch();
        self::PerformNPCsSearch();
        self::PerformQuestsSearch();
        self::PerformObjectsSearch();
        self::PerformSkillsSearch();
        self::PerformSpellsSearch();
        self::PerformZonesSearch();
    }
    
    private static function PerformItemsSearch() {
        if(!isset(self::$m_results['items'])) {
            self::$m_results['items'] = array();
        }
        // Find item IDs
        if(WoW_Locale::GetLocaleID() != LOCALE_EN) {
            $items = DB::World()->select("
            SELECT
            `a`.`ID` AS `entry`
            FROM `item_template_locale` AS `a`
            WHERE `a`.`locale` = '%s' AND `a`.`Name` LIKE '%s' LIMIT 200",
                WoW_Locale::GetAzerothCoreLocale(),
                self::LikePattern()
            );
        }
        else {
            $items = DB::World()->select("
            SELECT
            `a`.`entry`
            FROM `item_template` AS `a`
            WHERE `a`.`name` LIKE '%s' LIMIT 200",
                self::LikePattern()
            );
        }
        if(!$items) {
            return;
        }
        $item_id = array();
        foreach($items as $item) {
            // Generate IDs array
            $item_id[] = $item['entry'];
        }
        // Request items
        self::$m_results['items'] = WoW_Items::GetExtendedItemInfo($item_id);
    }
    

    private static function LikePattern() {
        return '%' . addcslashes(self::$m_query, '%_\\') . '%';
    }

    private static function SimpleSearch($key, $query) {
        $rows = DB::World()->select($query, self::LikePattern());
        self::$m_results[$key] = is_array($rows) ? $rows : array();
    }

    private static function PerformNPCsSearch() {
        self::SimpleSearch('npcs',
            "SELECT `entry` AS `id`, `name`, `minlevel`, `maxlevel` FROM `creature_template` WHERE `name` LIKE '%s' ORDER BY `name` ASC LIMIT 50");
    }
    
    private static function PerformObjectsSearch() {
        self::SimpleSearch('objects',
            "SELECT `entry` AS `id`, `name`, `type` FROM `gameobject_template` WHERE `name` LIKE '%s' ORDER BY `name` ASC LIMIT 50");
    }
    
    private static function PerformSpellsSearch() {
        self::SimpleSearch('spells',
            "SELECT `a`.`id`, `a`.`SpellName_en` AS `name`, `a`.`Rank_1` AS `rank`, `a`.`spellLevel` AS `level`, `b`.`icon` FROM `DBPREFIX_spell` AS `a` LEFT JOIN `DBPREFIX_spell_icon` AS `b` ON `b`.`id` = `a`.`SpellIconID` WHERE `a`.`SpellName_en` LIKE '%s' ORDER BY `a`.`spellLevel` ASC LIMIT 50");
    }
    
    private static function PerformSkillsSearch() {
        self::SimpleSearch('skills',
            "SELECT `id`, `name_en` AS `name` FROM `DBPREFIX_skills` WHERE `name_en` LIKE '%s' ORDER BY `name_en` ASC LIMIT 50");
    }
    
    private static function PerformQuestsSearch() {
        self::SimpleSearch('quests',
            "SELECT `ID` AS `id`, `LogTitle` AS `name`, `QuestLevel` AS `level` FROM `quest_template` WHERE `LogTitle` LIKE '%s' ORDER BY `QuestLevel` ASC LIMIT 50");
    }
    
    private static function PerformZonesSearch() {
        self::SimpleSearch('zones',
            "SELECT `id`, `name_en` AS `name` FROM `DBPREFIX_areas` WHERE `name_en` LIKE '%s' ORDER BY `name_en` ASC LIMIT 50");
    }

    public static function GetResults($type = null) {
        if(!$type) {
            return self::$m_results;
        }
        return isset(self::$m_results[$type]) ? self::$m_results[$type] : false;
    }
}
?>