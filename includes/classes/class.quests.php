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

Class WoW_Quests extends WoW_Abstract {
    private static $m_quests = array();
    private static $m_quest = array();
    private static $m_quest_category = 0;
    private static $m_quest_type = 0;
    
    public static function InitPage($page_type, $category) {
        if(!in_array($page_type, array('quests', 'quest'))) {
            WoW_Log::WriteError('%s : wrong page type (%s)!', __METHOD__, $page_type);
            return false;
        }
        WoW_Template::SetPageData('breadcrumb', '0,3');
        switch($page_type) {
            case 'quests':
                self::ExtractCategory($page_type, $category, self::$m_quest_type, self::$m_quest_category);
                self::LoadQuests();
                self::HandleQuests();
                break;
            case 'quest':
                self::$m_id = (int) $category;
                if(self::IsPower()) {
                    self::GetPower(); // Hover tooltip, exits
                }
                self::LoadQuest();
                self::HandleQuest();
                break;
        }
    }
    
    private static function LoadQuests() {
        self::$m_quests = DB::World()->select("
        SELECT
        `a`.`ID` AS `entry`,
        `a`.`LogTitle` AS `Title`,
        `a`.`MinLevel`,
        `a`.`QuestLevel`,
        `a`.`RewardChoiceItemID1` AS `RewChoiceItemId1`,
        `a`.`RewardChoiceItemID2` AS `RewChoiceItemId2`,
        `a`.`RewardChoiceItemID3` AS `RewChoiceItemId3`,
        `a`.`RewardChoiceItemID4` AS `RewChoiceItemId4`,
        `a`.`RewardChoiceItemID5` AS `RewChoiceItemId5`,
        `a`.`RewardChoiceItemID6` AS `RewChoiceItemId6`,
        `a`.`RewardChoiceItemQuantity1` AS `RewChoiceItemCount1`,
        `a`.`RewardChoiceItemQuantity2` AS `RewChoiceItemCount2`,
        `a`.`RewardChoiceItemQuantity3` AS `RewChoiceItemCount3`,
        `a`.`RewardChoiceItemQuantity4` AS `RewChoiceItemCount4`,
        `a`.`RewardChoiceItemQuantity5` AS `RewChoiceItemCount5`,
        `a`.`RewardChoiceItemQuantity6` AS `RewChoiceItemCount6`,
        `a`.`RewardItem1` AS `RewItemId1`,
        `a`.`RewardItem2` AS `RewItemId2`,
        `a`.`RewardItem3` AS `RewItemId3`,
        `a`.`RewardItem4` AS `RewItemId4`,
        `a`.`RewardAmount1` AS `RewItemCount1`,
        `a`.`RewardAmount2` AS `RewItemCount2`,
        `a`.`RewardAmount3` AS `RewItemCount3`,
        `a`.`RewardAmount4` AS `RewItemCount4`,
        `a`.`RewardMoney` AS `RewOrReqMoney`,
        `a`.`RewardXPDifficulty` AS `RewXPId`,
        %s
        FROM `quest_template` AS `a`
        %s
        LIMIT 200
        ",
            WoW_Locale::GetLocaleID() != LOCALE_EN ? '`b`.`Title_loc' . WoW_Locale::GetLocaleID() . '` AS `Title_loc`' : 'NULL',
            WoW_Locale::GetLocaleID() != LOCALE_EN ? 'LEFT JOIN `quest_template_locale` AS `b` ON `b`.`ID` = `a`.`ID` AND `b`.`locale` = \'' . WoW_Locale::GetAzerothCoreLocale() . '\'' : null
        );
    }
    
    private static function LoadQuest() {
        self::$m_quest = DB::World()->selectRow("
        SELECT
        `a`.`ID` AS `entry`,
        `a`.`QuestType` AS `Type`,
        `a`.`QuestLevel`,
        `a`.`MinLevel`,
        `a`.`QuestSortID` AS `ZoneOrSort`,
        `a`.`QuestInfoID`,
        `a`.`SuggestedGroupNum` AS `SuggestedPlayers`,
        `a`.`RequiredFactionId1` AS `RepObjectiveFaction`,
        `a`.`RequiredFactionValue1` AS `RepObjectiveValue`,
        `a`.`RewardNextQuest` AS `NextQuestId`,
        `a`.`RewardXPDifficulty` AS `RewXPId`,
        `a`.`RewardMoney` AS `RewOrReqMoney`,
        `a`.`RewardMoneyDifficulty`,
        `a`.`RewardDisplaySpell` AS `RewSpellCast`,
        `a`.`RewardSpell` AS `RewSpell`,
        `a`.`RewardHonor` AS `RewHonorableKills`,
        `a`.`StartItem` AS `SrcItemId`,
        `a`.`Flags` AS `QuestFlags`,
        `a`.`RequiredPlayerKills` AS `PlayersSlain`,
        `a`.`RewardItem1` AS `RewItemId1`,
        `a`.`RewardAmount1` AS `RewItemCount1`,
        `a`.`RewardItem2` AS `RewItemId2`,
        `a`.`RewardAmount2` AS `RewItemCount2`,
        `a`.`RewardItem3` AS `RewItemId3`,
        `a`.`RewardAmount3` AS `RewItemCount3`,
        `a`.`RewardItem4` AS `RewItemId4`,
        `a`.`RewardAmount4` AS `RewItemCount4`,
        `a`.`ItemDrop1` AS `ItemDropId1`,
        `a`.`ItemDropQuantity1` AS `ItemDropCount1`,
        `a`.`ItemDrop2` AS `ItemDropId2`,
        `a`.`ItemDropQuantity2` AS `ItemDropCount2`,
        `a`.`ItemDrop3` AS `ItemDropId3`,
        `a`.`ItemDropQuantity3` AS `ItemDropCount3`,
        `a`.`ItemDrop4` AS `ItemDropId4`,
        `a`.`ItemDropQuantity4` AS `ItemDropCount4`,
        `a`.`RewardChoiceItemID1` AS `RewChoiceItemId1`,
        `a`.`RewardChoiceItemQuantity1` AS `RewChoiceItemCount1`,
        `a`.`RewardChoiceItemID2` AS `RewChoiceItemId2`,
        `a`.`RewardChoiceItemQuantity2` AS `RewChoiceItemCount2`,
        `a`.`RewardChoiceItemID3` AS `RewChoiceItemId3`,
        `a`.`RewardChoiceItemQuantity3` AS `RewChoiceItemCount3`,
        `a`.`RewardChoiceItemID4` AS `RewChoiceItemId4`,
        `a`.`RewardChoiceItemQuantity4` AS `RewChoiceItemCount4`,
        `a`.`RewardChoiceItemID5` AS `RewChoiceItemId5`,
        `a`.`RewardChoiceItemQuantity5` AS `RewChoiceItemCount5`,
        `a`.`RewardChoiceItemID6` AS `RewChoiceItemId6`,
        `a`.`RewardChoiceItemQuantity6` AS `RewChoiceItemCount6`,
        `a`.`RewardTitle` AS `RewTitleId`,
        `a`.`RewardTalents` AS `BonusTalents`,
        `a`.`RewardArenaPoints` AS `RewArenaPoints`,
        `a`.`RewardFactionID1` AS `RewRepFaction1`,
        `a`.`RewardFactionValue1` AS `RewRepValue1`,
        `a`.`RewardFactionOverride1` AS `RewRepValueId1`,
        `a`.`RewardFactionID2` AS `RewRepFaction2`,
        `a`.`RewardFactionValue2` AS `RewRepValue2`,
        `a`.`RewardFactionOverride2` AS `RewRepValueId2`,
        `a`.`RewardFactionID3` AS `RewRepFaction3`,
        `a`.`RewardFactionValue3` AS `RewRepValue3`,
        `a`.`RewardFactionOverride3` AS `RewRepValueId3`,
        `a`.`RewardFactionID4` AS `RewRepFaction4`,
        `a`.`RewardFactionValue4` AS `RewRepValue4`,
        `a`.`RewardFactionOverride4` AS `RewRepValueId4`,
        `a`.`RewardFactionID5` AS `RewRepFaction5`,
        `a`.`RewardFactionValue5` AS `RewRepValue5`,
        `a`.`RewardFactionOverride5` AS `RewRepValueId5`,
        `a`.`TimeAllowed` AS `LimitTime`,
        `a`.`AllowableRaces` AS `RequiredRaces`,
        `a`.`LogTitle` AS `Title`,
        `a`.`LogDescription` AS `Objectives`,
        `a`.`QuestDescription` AS `Details`,
        `a`.`AreaDescription` AS `EndText`,
        `a`.`QuestCompletionLog` AS `CompletedText`,
        `a`.`RequiredNpcOrGo1` AS `ReqCreatureOrGOId1`,
        `a`.`RequiredNpcOrGoCount1` AS `ReqCreatureOrGOCount1`,
        `a`.`RequiredNpcOrGo2` AS `ReqCreatureOrGOId2`,
        `a`.`RequiredNpcOrGoCount2` AS `ReqCreatureOrGOCount2`,
        `a`.`RequiredNpcOrGo3` AS `ReqCreatureOrGOId3`,
        `a`.`RequiredNpcOrGoCount3` AS `ReqCreatureOrGOCount3`,
        `a`.`RequiredNpcOrGo4` AS `ReqCreatureOrGOId4`,
        `a`.`RequiredNpcOrGoCount4` AS `ReqCreatureOrGOCount4`,
        `a`.`RequiredItemId1` AS `ReqItemId1`,
        `a`.`RequiredItemCount1` AS `ReqItemCount1`,
        `a`.`RequiredItemId2` AS `ReqItemId2`,
        `a`.`RequiredItemCount2` AS `ReqItemCount2`,
        `a`.`RequiredItemId3` AS `ReqItemId3`,
        `a`.`RequiredItemCount3` AS `ReqItemCount3`,
        `a`.`RequiredItemId4` AS `ReqItemId4`,
        `a`.`RequiredItemCount4` AS `ReqItemCount4`,
        `a`.`RequiredItemId5` AS `ReqItemId5`,
        `a`.`RequiredItemCount5` AS `ReqItemCount5`,
        `a`.`RequiredItemId6` AS `ReqItemId6`,
        `a`.`RequiredItemCount6` AS `ReqItemCount6`,
        `a`.`ObjectiveText1`,
        `a`.`ObjectiveText2`,
        `a`.`ObjectiveText3`,
        `a`.`ObjectiveText4`,
        `o`.`RewardText` AS `OfferRewardText`,
        `r`.`CompletionText` AS `RequestItemsText`,
        %s
        FROM `quest_template` AS `a`
        LEFT JOIN `quest_offer_reward` AS `o` ON `o`.`ID` = `a`.`ID`
        LEFT JOIN `quest_request_items` AS `r` ON `r`.`ID` = `a`.`ID`
        %s
        WHERE `a`.`ID` = %d LIMIT 1
        ", 
            WoW_Locale::GetLocaleID() != LOCALE_EN ? '
                `b`.`Title`          AS `Title_loc`,
                `b`.`Details`        AS `Details_loc`,
                `b`.`Objectives`     AS `Objectives_loc`,
                `ol`.`RewardText`    AS `OfferRewardText_loc`,
                `rl`.`CompletionText` AS `RequestItemsText_loc`,
                `b`.`EndText`        AS `EndText_loc`,
                `b`.`CompletedText`  AS `CompletedText_loc`,
                `b`.`ObjectiveText1` AS `ObjectiveText1_loc`,
                `b`.`ObjectiveText2` AS `ObjectiveText2_loc`,
                `b`.`ObjectiveText3` AS `ObjectiveText3_loc`,
                `b`.`ObjectiveText4` AS `ObjectiveText4_loc`' : 'NULL',
            WoW_Locale::GetLocaleID() != LOCALE_EN ? 'LEFT JOIN `quest_template_locale` AS `b` ON `b`.`ID` = `a`.`ID` AND `b`.`locale` = \'' . WoW_Locale::GetAzerothCoreLocale() . '\' LEFT JOIN `quest_offer_reward_locale` AS `ol` ON `ol`.`ID` = `a`.`ID` AND `ol`.`locale` = \'' . WoW_Locale::GetAzerothCoreLocale() . '\' LEFT JOIN `quest_request_items_locale` AS `rl` ON `rl`.`ID` = `a`.`ID` AND `rl`.`locale` = \'' . WoW_Locale::GetAzerothCoreLocale() . '\'' : null,
            self::GetID()
        );
    }
    
    private static function HandleQuests() {
        if(!self::$m_quests) {
            return false;
        }
        $quests = array();
        $items = array();
        foreach(self::$m_quests as $quest) {
            // Generate item ids
            for($i = 1; $i < 7; $i++) {
                if($i < 5) {
                    if(!in_array($quest['RewItemId' . $i], $items)) {
                        $items[] = $quest['RewItemId' . $i];
                    }
                }
                if(!in_array($quest['RewChoiceItemId' . $i], $items)) {
                    $items[] = $quest['RewChoiceItemId' . $i];
                }
            }
            if(WoW_Locale::GetLocaleID() != LOCALE_EN && isset($quest['Title_loc']) && $quest['Title_loc'] != null) {
                $quest['Title'] = $quest['Title_loc'];
            }
            $quests[] = $quest;
        }
        $items_info = WoW_Items::GetBasicItemInfo($items);
        self::$m_quests = array(
            'items' => $items_info,
            'quests' => $quests
        );
        unset($quests, $quest, $items, $items_info);
    }
    
    private static function HandleQuest() {
        if(!self::$m_quest) {
            return false;
        }
        $fields_to_locale = array(
            'Title', 'Details', 'Objectives', 'OfferRewardText', 'RequestItemsText',
            'EndText', 'CompletedText', 'ObjectiveText1', 'ObjectiveText2', 'ObjectiveText3', 'ObjectiveText4'
        );
        
        // Try to set localized fields
        foreach($fields_to_locale as $field) {
            if(WoW_Locale::GetLocaleID() != LOCALE_EN) {
                if(isset(self::$m_quest[$field . '_loc']) && self::$m_quest[$field . '_loc'] != null) {
                    self::$m_quest[$field] = self::$m_quest[$field . '_loc'];
                }
            }
            WoW_Utils::GameStringToHTML(self::$m_quest[$field]);
        }
        
        // Zone?
        $zone_data = array();
        if(self::$m_quest['ZoneOrSort'] > 0) {
            // Find zone
            $zone_data = DB::World()->selectRow("
            SELECT
            `a`.`id`,
            `a`.`mapID`,
            `a`.`zoneID`,
            `a`.`name_en` AS `name_original`,
            `a`.`name_%s` AS `name_loc`
            FROM `DBPREFIX_areas` AS `a`
            WHERE `a`.`id` = %d",
                WoW_Locale::GetLocale(),
                self::$m_quest['ZoneOrSort']
            );
            if($zone_data) {
                $zone_data = array(
                    'id' => $zone_data['id'],
                    'name' => WoW_Locale::GetLocaleID() != LOCALE_EN ? $zone_data['name_loc'] : $zone_data['name_original']
                );
            }
        }
        // Find NPC relations (start/end)
        $quest_relation = array(
            'start' => 'creature_queststarter',
            'end'   => 'creature_questender'
        );
        foreach($quest_relation as &$relation) {
            $table = $relation;
            $relation = array(
                'npc' => array(),
                'zone' => array()
            );
            $relation['npc'] = DB::World()->selectRow("
            SELECT
            `a`.`id`,
            `b`.`guid`,
            `b`.`map`,
            `b`.`position_x`,
            `b`.`position_y`,
            `c`.`name`,
            `c`.`faction` AS `faction_A`,
            `c`.`faction` AS `faction_H`,
            %s
            FROM `%s` AS `a`
            LEFT JOIN `creature` AS `b` ON `b`.`id` = `a`.`id`
            LEFT JOIN `creature_template` AS `c` ON `c`.`entry` = `a`.`id`
            %s
            WHERE `a`.`quest` = %d",
                WoW_Locale::GetLocaleID() != LOCALE_EN ? '`d`.`Name` AS `name_loc`' : 'NULL',
                $table,
                WoW_Locale::GetLocaleID() != LOCALE_EN ? 'LEFT JOIN `creature_template_locale` AS `d` ON `d`.`entry` = `a`.`id` AND `d`.`locale` = \'' . WoW_Locale::GetAzerothCoreLocale() . '\'' : null,
                self::$m_quest['entry']
            );
            if(!$relation['npc']) {
                $relation = false;
                continue;
            }
            $relation['zone'] = WoW_Utils::GetNpcAreaInfo($relation['npc']['id'], $relation['npc'], true);
            if(WoW_Locale::GetLocaleID() != LOCALE_EN) {
                if(isset($relation['npc']['name_loc']) && $relation['npc']['name_loc'] != null) {
                    $relation['npc']['name'] = $relation['npc']['name_loc'];
                    unset($relation['npc']['name_loc']);
                }
                if(isset($relation['zone']['zoneName_loc']) && $relation['zone']['zoneName_loc'] != null) {
                    $relation['zone']['zoneName'] = $relation['zone']['zoneName_loc'];
                    unset($relation['zone']['zoneName_loc']);
                }
            }
        }
        if(!$quest_relation['start'] && !$quest_relation['end']) {
            $quest_relation = null;
        }
        // Objectives
        $items_to_add = array();
        self::$m_quest['ObjectivesText'] = '';
        self::$m_quest['ObjectivesTextScript'] = '';
        $obj_item_icon = 1;
        // Kill %d players
        if(self::$m_quest['PlayersSlain'] > 0) {
            self::$m_quest['ObjectivesText'] .= '<tr><th><ul><li><var>&nbsp;</var></li></ul></th><td>' . sprintf(WoW_Locale::GetString('template_quest_obj_players_slain'), self::$m_quest['PlayersSlain']) . '</td></tr>';
        }
        // Provided item
        if(self::$m_quest['SrcItemId'] > 0) {
            $src_item = WoW_Items::GetBasicItemInfo(self::$m_quest['SrcItemId']);
            if(is_array($src_item)) {
                $items_to_add = array_merge($items_to_add, array($src_item));
                self::$m_quest['ObjectivesText'] .= sprintf('<tr><th align="right" id="iconlist-icon%d"></th><td><span class="q%d"><a href="%s/item=%d">%s</a></span> %s</td></tr>', $obj_item_icon, $src_item['quality'], WoW::GetWoWPath(), $src_item['entry'], $src_item['name'], WoW_Locale::GetString('template_quest_item_provided'));
                self::$m_quest['ObjectivesTextScript'] .= '$WH.ge(\'iconlist-icon' . $obj_item_icon . '\').appendChild(g_items.createIcon(' . $src_item['entry'] . ', 0, 1))';
                ++$obj_item_icon;
            }
        }
        // Related items
        $items = array();
        $rewardItems = array();
        $choiceItems = array();
        $rewItemData = array();
        $choiceItemData = array();
        // Find items
        for($i = 1; $i < 7; ++$i) {
            if($i < 5) {
                if(!in_array(self::$m_quest['RewItemId' . $i], $items)) {
                    $items[self::$m_quest['RewItemId' . $i]] = self::$m_quest['RewItemId' . $i];
                    $rewardItems[] = array(
                        'itemId' => self::$m_quest['RewItemId' . $i],
                        'count'  => self::$m_quest['RewItemCount' . $i]
                    );
                }
            }
            if(!in_array(self::$m_quest['RewChoiceItemId' . $i], $items)) {
                $items[self::$m_quest['RewChoiceItemId' . $i]] = self::$m_quest['RewChoiceItemId' . $i];
                $choiceItems[] = array(
                    'itemId' => self::$m_quest['RewChoiceItemId' . $i],
                    'count'  => self::$m_quest['RewChoiceItemCount' . $i]
                );
            }
        }
        // Load basic items info for reward items
        if(is_array($rewardItems)) {
            $ids = array();
            foreach($rewardItems as $it) {
                if(!in_array($it['itemId'], $ids)) {
                    $ids[] = $it['itemId'];
                }
            }
            $rewItemData = WoW_Items::GetBasicItemInfo($ids);
        }
        // Load basic items info for choice reward items
        if(is_array($choiceItems)) {
            $ids = array();
            foreach($choiceItems as $it) {
                if(!in_array($it['itemId'], $ids)) {
                    $ids[] = $it['itemId'];
                }
            }
            $choiceItemData = WoW_Items::GetBasicItemInfo($ids);
        }
        
        self::$m_quest['ReceiveRewardText'] = array('text' => '', 'script' => '');
        self::$m_quest['ChoiceRewardText']  = array('text' => '', 'script' => '');
        
        $rewMoney = self::$m_quest['RewOrReqMoney'] > 0 ? self::$m_quest['RewOrReqMoney'] : 0;
        if($rewMoney > 0) {
            $isRecieve = true;
            $money = WoW_Utils::GetMoneyFormat($rewMoney);
            self::$m_quest['ReceiveRewardText']['text'] .= sprintf('%s%s%s',
                $money['gold'] > 0 ? sprintf('<span class="moneygold">%d</span> ', $money['gold']) : null,
                $money['silver'] > 0 ? sprintf('<span class="moneysilver">%d</span> ', $money['silver']) : null,
                $money['copper'] > 0 ? sprintf('<span class="moneycopper">%d</span> ', $money['copper']) : null
            );
        }
        $item_to_add = array(
            array(
                'field' => 'ReceiveRewardText',
                'var'   => $rewItemData
            ),
            array(
                'field' => 'ChoiceRewardText',
                'var'   => $choiceItemData
            )
        );
        // Generate rewards text
        foreach($item_to_add as $item) {
            if(is_array($item['var']) && sizeof($item['var']) > 0) {
                self::$m_quest[$item['field']]['text'] .= '<table class="icontab icontab-box">';
                $i = 0;
                $item_icon = 1;
                $tr_opened = false;
                $tr_closed = true;
                foreach($item['var'] as $it) {
                    if($i == 2) {
                        self::$m_quest[$item['field']]['text'] .= '</tr>';
                        $i = 0;
                        $tr_closed = true;
                        $tr_opened = false;
                    }
                    if($i == 0) {
                        self::$m_quest[$item['field']]['text'] .= '<tr>';
                        $tr_closed = false;
                        $tr_opened = true;
                    }
                    self::$m_quest[$item['field']]['text'] .= sprintf('<th id="icontab-icon%d"></th><td><span class="q%d"><a href="%s/item=%d">%s</a></span></td>',
                        $item_icon, $it['quality'], WoW::GetWoWPath(), $it['entry'], (WoW_Locale::GetLocaleID() != LOCALE_EN && isset($it['name_loc']) && $it['name_loc'] != null) ? $it['name_loc'] : $it['name']
                    );
                    self::$m_quest[$item['field']]['script'] .= sprintf('$WH.ge(\'icontab-icon%d\').appendChild(g_items.createIcon(%d, 1, 1));', $item_icon, $it['entry']);
                    ++$i;
                    ++$item_icon;
                }
                if($tr_opened && !$tr_closed) {
                    self::$m_quest[$item['field']]['text'] .= '</tr>';
                }
                self::$m_quest[$item['field']]['text'] .= '</table>';
            }
        }
        // Merge items arrays
        if(is_array($rewItemData) && is_array($choiceItemData)) {
            $items_info = array_merge($rewItemData, $choiceItemData); // If any item found
        }
        elseif(is_array($rewItemData)) {
            $items_info = $rewItemData;
        }
        elseif(is_array($choiceItemData)) {
            $items_info = $choiceItemData;
        }
        if(is_array($items_to_add)) {
            $items_info = array_merge($items_info, $items_to_add);
        }
        
        // Find quest in achievement criterias
        $achievements_cr = DB::World()->select("
        SELECT
        `a`.`referredAchievement`,
        `b`.`id`,
        `b`.`factionFlag` AS `side`,
        `b`.`name_en` AS `name_original`,
        `b`.`name_%s` AS `name_loc`,
        `b`.`desc_en` AS `desc_original`,
        `b`.`desc_%s` AS `desc_loc`,
        `b`.`categoryId`,
        `b`.`iconID`,
        `b`.`points`,
        `c`.`icon`,
        `d`.`parentCategory`,
        `d`.`name_en` AS `categoryName_original`,
        `d`.`name_%s` AS `categoryName_loc`
        FROM `DBPREFIX_achievement_criteria` AS `a`
        LEFT JOIN `DBPREFIX_achievement` AS `b` ON `b`.`id` = `a`.`referredAchievement`
        LEFT JOIN `DBPREFIX_spell_icon` AS `c` ON `c`.`id` = `b`.`iconID`
        LEFT JOIN `DBPREFIX_achievement_category` AS `d` ON `d`.`id` = `b`.`categoryId`
        WHERE `a`.`requiredType` = 27 AND `a`.`data` = %d
        ",
            WoW_Locale::GetLocale(),
            WoW_Locale::GetLocale(),
            WoW_Locale::GetLocale(),
            self::GetID()
        );
        $achievements = array();
        if(is_array($achievements_cr)) {
            foreach($achievements_cr as $ach) {
                $ach['name'] = (WoW_Locale::GetLocaleID() != LOCALE_EN && isset($ach['name_loc']) && $ach['name_loc'] != null) ? $ach['name_loc'] : $ach['name_original'];
                $ach['desc'] = (WoW_Locale::GetLocaleID() != LOCALE_EN && isset($ach['desc_loc']) && $ach['desc_loc'] != null) ? $ach['desc_loc'] : $ach['desc_original'];
                $ach['categoryName'] = (WoW_Locale::GetLocaleID() != LOCALE_EN && isset($ach['categoryName_loc']) && $ach['categoryName_loc'] != null) ? $ach['categoryName_loc'] : $ach['categoryName_original'];
                $achievements[] = array(
                    'id' => $ach['id'],
                    'name' => $ach['name'],
                    'desc' => $ach['desc'],
                    'categoryName' => $ach['categoryName'],
                    'categoryId' => $ach['categoryId'],
                    'icon' => $ach['icon'],
                    'points' => $ach['points'],
                    'side' => $ach['side'],
                    'parentCategory' => $ach['parentCategory']
                );
            }
            unset($achievements_cr, $ach);
        }
        
        // Set page title
        WoW_Template::SetPageData('quest_name', self::$m_quest['Title']);
        
        $quest = self::$m_quest;
        self::$m_quest = array(
            'items' => $items_info,
            'quest' => $quest,
            'achievements' => $achievements,
            'zone' => $zone_data,
            'relations' => $quest_relation
        );
        //echo '<pre>';
        //print_r(self::$m_quest);
        //die;
        unset($quest, $items, $items_info);
    }
    
    // Hover tooltip endpoint (power.js asks quest=<id>&power).
    // Only items and achievements had one, so quest links stayed
    // on "Loading..." forever.
    private static function GetPower() {
        self::SetPowerLocale();
        self::LoadQuest();
        header('Content-type: text/javascript');
        if(!self::$m_quest) {
            echo '$WowheadPower.registerQuest(' . self::GetID() . ', 0, {name_enus: "", tooltip_enus: ""});';
            exit;
        }
        $quest = self::$m_quest;
        $name = $quest['Title'];
        if(WoW_Locale::GetLocaleID() != LOCALE_EN && isset($quest['Title_loc']) && $quest['Title_loc'] != null) {
            $name = $quest['Title_loc'];
        }
        foreach(array('Title', 'Objectives', 'Details') as $field) {
            if(WoW_Locale::GetLocaleID() != LOCALE_EN && isset($quest[$field . '_loc']) && $quest[$field . '_loc'] != null) {
                $quest[$field] = $quest[$field . '_loc'];
            }
            $quest[$field] = htmlspecialchars((string) $quest[$field], ENT_QUOTES, 'UTF-8');
            WoW_Utils::GameStringToHTML($quest[$field]);
        }
        $tooltip = '<table><tr><td><b class="q">' . $quest['Title'] . '</b>';
        if($quest['QuestLevel'] > 0) {
            $tooltip .= '<br />Level ' . (int) $quest['QuestLevel'];
            if($quest['MinLevel'] > 0 && $quest['MinLevel'] != $quest['QuestLevel']) {
                $tooltip .= ' (Requires level ' . (int) $quest['MinLevel'] . ')';
            }
        }
        $text = $quest['Objectives'] !== '' ? $quest['Objectives'] : $quest['Details'];
        if($text !== '') {
            $tooltip .= '<br /><br />' . $text;
        }
        $tooltip .= '</td></tr></table>';
        echo '$WowheadPower.registerQuest(' . (int) $quest['entry'] . ', 0, {name_enus: '
            . json_encode((string) $name, JSON_INVALID_UTF8_SUBSTITUTE)
            . ', tooltip_enus: ' . json_encode($tooltip, JSON_INVALID_UTF8_SUBSTITUTE) . '});';
        exit;
    }

    public static function GetQuests() {
        return self::$m_quests;
    }
    
    public static function GetTotalQuestsCount() {
        return DB::World()->selectCell("SELECT COUNT(*) FROM `quest_template`");
    }
    
    public static function GetQuest() {
        return self::$m_quest;
    }
}

?>