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

Class WoW {
    
    private static $m_filters = array();
    private static $m_action = null;
    private static $m_pageId = null;
    
    public static function SelfTests() {
        // Core checks
        $errorMessage = null;
        // Database revision check
        $database_revision = DB::World()->selectCell("SELECT `revision` FROM `DBPREFIX_db_version` LIMIT 1");
        if($database_revision != DB_VERSION) {
            $errorMessage .= '<li>You have outdated DB (current revision: ' . DB_VERSION . ', your revision: ' . $database_revision . '). Please, update project DB with SQL updates from "sql/updates" folder.</li>';
        }
        // Check static folder
        if(!preg_match('/http\:\/\//', WoWConfig::$Static_Url)) {
            $path_without_prefix = str_replace(WoWConfig::$WoW_Path, null, WoWConfig::$Static_Url);
            if(!@file_exists(WOW_DIRECTORY . WoWConfig::$Static_Url . '/favicon.ico') && !@file_exists(WoWConfig::$Static_Url . '/favicon.ico') && !@file_exists(WOW_DIRECTORY . $path_without_prefix . '/favicon.ico')) {
                $errorMessage .= '<li>Please, check your WoWConfig::$Static_Url parameter, seems that you have wrong value.</li>';
            }
        }
        if($errorMessage != null) {
            die('<em><strong style="color:#ff0000">Some error(s) appeared during core self testing:</strong></em><ul>' . $errorMessage . '</ul>Please, solve this problem(s) and refresh this page again.');
        }
        return true;
    }
    
    public static function InitWoW() {
        if(isset($_GET['error'])) {
            $errorCode = (int) $_GET['error'];
            if(in_array($errorCode, array(403, 404))) {
                if($errorCode == 404) {
                    WoW_Template::SetPageIndex('error');
                }
            }
        }
        self::ParseUrl();
    }
        
    private static function ParseUrl() {
        // Generated links look like /wowhead/index.php?/items=2?filter=...
        // so they work even when Apache mod_rewrite/.htaccess is off.
        // Pretty URLs (/wowhead/items=2) keep working when rewrite is on.
        $uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
        $route = '';
        $params = '';
        $marker = strpos($uri, 'index.php?');
        if($marker !== false) {
            $rest = ltrim(substr($uri, $marker + strlen('index.php?')), '/');
            $split = strcspn($rest, '?&');
            $route = substr($rest, 0, $split);
            if($split < strlen($rest)) {
                $params = substr($rest, $split + 1);
            }
        }
        else {
            $path = parse_url($uri, PHP_URL_PATH);
            $path = rtrim(is_string($path) ? $path : '', '/');
            $segments = explode('/', $path);
            $route = end($segments);
            if($route === 'index.php' || $route === trim(self::GetBasePath(), '/')) {
                $route = '';
            }
            // Query style fallback: /wowhead/?items or /wowhead/?item=123
            if($route === '' && !empty($_SERVER['QUERY_STRING'])) {
                $query = ltrim($_SERVER['QUERY_STRING'], '/');
                $split = strcspn($query, '?&');
                $candidate = substr($query, 0, $split);
                if(preg_match('/^[a-z][a-z0-9-]*(=.*)?$/', $candidate)) {
                    $route = $candidate;
                    if($split < strlen($query)) {
                        $params = substr($query, $split + 1);
                    }
                }
            }
        }
        if($params !== '') {
            // filter/q/class/... arrive after the route, separated by
            // '?' or '&'; expose them as normal $_GET values.
            parse_str(str_replace('?', '&', $params), $parsed_params);
            foreach($parsed_params as $key => $value) {
                if(!isset($_GET[$key])) {
                    $_GET[$key] = $value;
                }
            }
        }
        $sub_info = explode('=', urldecode($route), 2);
        if(isset($sub_info[1])) {
            self::SetPageAction($sub_info[1]); // ID or category filter
        }
        self::SetPageID($sub_info[0] === 'index.php' ? '' : $sub_info[0]);
        // Run appropriate page
        self::RunWoW();
    }
    
    private static function SetPageID($page_id) {
        self::$m_pageId = $page_id;
    }
    
    public static function GetPageID() {
        return self::$m_pageId;
    }
    
    private static function SetPageAction($action) {
        self::$m_action = $action;
    }
    
    public static function GetPageAction() {
        return self::$m_action;
    }
    
    public static function GetRawPageAction() {
        return $_SERVER['REQUEST_URI'];
    }
    
    private static function RunWoW() {
       // echo self::GetPageID();
       // die;
        switch(self::GetPageID()) {
            /** Core section **/
            case 'data':
                self::InitData();
                break;
            /** Database section **/
            case 'achievements':
            case 'achievement':
                self::InitAchievements();
                break;
            case 'classes':
            case 'class':
                self::InitClasses();
                break;
            case 'currencies':
            case 'currency':
                self::InitCurrencies();
                break;
            case 'factions':
            case 'faction':
                self::InitFactions();
                break;
            case 'pets':
            case 'pet':
                self::InitPets();
                break;
            case 'itemsets':
            case 'itemset':
                self::InitItemSets();
                break;
            case 'items':
            case 'item':
                self::InitItems();
                break;
            case 'npcs':
            case 'npc':
                self::InitNPCs();
                break;
            case 'objects':
            case 'object':
                self::InitObjects();
                break;
            case 'skills':
            case 'skill':
                self::InitSkills();
                break;
            case 'quests':
            case 'quest':
                self::InitQuests();
                break;
            case 'races':
            case 'race':
                self::InitRaces();
                break;
            case 'spells':
            case 'spell':
                self::InitSpells();
                break;
            case 'titles':
            case 'title':
                self::InitTitles();
                break;
            case 'events':
            case 'event':
                self::InitWorldEvents();
                break;
            case 'zones':
            case 'zone':
                self::InitZones();
                break;
            /** Tools section **/
            case 'talent':
                self::InitTalentCalc();
                break;
            case 'petcalc':
                self::InitPetCalc();
                break;
            case 'filter':
                self::InitFilters();
                break;
            case 'compare':
            case 'profiler':
            case 'bluetracker':
            case 'maps':
            case 'guide':
            case 'patchnotes':
            /** Utilites **/
            case 'latest-achievements':
            case 'latest-additions':
            case 'latest-comments':
            case 'latest-screenshots':
            case 'latest-videos':
            case 'most-comments':
            case 'unrated-comments':
            case 'missing-screenshots':
            case 'latest-replies':
            case 'latest-topics':
            case 'unanswered-topics':
            case 'latest-blog-comments':
                self::InitUtils();
                break;
            case 'random':
                self::GetRandomPage();
                break;
            /** Community section **/
            case 'forums':
                if(self::GetPageAction() === 'editpost') {
                    self::InitAjaxStub();
                    break;
                }
                self::InitCommunity();
                break;
            case 'blog':
            case 'website-achievements':
            case 'contests':
            case 'xfire':
            case 'irc':
                self::InitCommunity();
                break;
            /** More section **/
            case 'aboutus':
            case 'advertise':
            case 'faq':
            case 'help':
            case 'jobs':
            case 'premium':
            case 'searchplugins':
            case 'logos':
            case 'whats-new':
            case 'client':
            case 'newsfeed':
            case 'searchbox':
            case 'tooltips':
            case 'home':
            case 'search':
                self::InitWebSite();
                break;
            /** Custom sections **/
            case 'error':
                WoW_Template::SetPageIndex('error');
                break;
            /** Ajax endpoints the old JS still calls **/
            case 'comment':
            case 'ajax-achievement-check':
            case 'tc-explored':
            case 'visited-page':
            case 'contactus':
            case 'cookie':
                self::InitAjaxStub();
                break;
            case 'account':
            case 'profile':
                // Only the ajax actions; account=signin and profile
                // links keep falling through to the normal page.
                if(in_array(self::GetPageAction(), array('weightscales', 'status', 'resync'), true)) {
                    self::InitAjaxStub();
                }
                break;
            default:
                break;
        }
        if(WoW_Template::GetPageIndex() == null) {
            self::InitWebSite();
        }
        WoW_Template::SetPageData('page_url', self::GetPageID());
    }
    
    private static function InitAchievements() {
        self::AssignTemplatePageIndex(array('achievements', 'achievement'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Achievements::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitClasses() {
        self::AssignTemplatePageIndex(array('classes', 'class'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Database::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitCurrencies() {
        self::AssignTemplatePageIndex(array('currencies', 'currency'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Database::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitFactions() {
        self::AssignTemplatePageIndex(array('factions', 'faction'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Database::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    public static function InitFilters($parsePost = true) {
        if($_POST && $parsePost) {
            $filter_filters = null;
            foreach($_POST as $filterKey => $filterValue) {
                if((!is_string($filterValue) || $filterValue == null || empty($filterValue)) && (!is_array($filterValue) || !$filterValue)) {
                    continue;
                }
                if(is_array($filterValue) && count($filterValue) > 0) {
                    $filter_filters .= $filterKey . '=';
                    $max = count($filterValue);
                    $current = 1;
                    foreach($filterValue as $val) {
                        if($val === null) {
                            continue;
                        }
                        $filter_filters .= $val;
                        if($current < $max) {
                            $filter_filters .= ':';
                        }
                    }
                    $filter_filters .= ';';
                }
                elseif($filterValue !== null) {
                    $filter_filters .= $filterKey . '=' . $filterValue . ';';
                }
            }
            $filter_filters = str_replace(array(':;', '=;'), ';', $filter_filters);
            WoW::RedirectTo(self::GetPageAction() . '?filter=' . $filter_filters);
        }
        /*
            COMMON FILTERS:
                [na] => Name
                [si] => Side (1 - Alliance, -1 - Alliance only, 2 - Horde, -2 - Horde only, 3 - both)
                [cr] => CommonFilterID
                [crs] => FirstFilterValID
                [crv] => SecondFilterValID
            ITEM FILTERS:
                [sl] => SlotID
                [qu] => QualityID
                [minle] => MinItemLevel
                [maxle] => MaxItemLevel
                [minrl] => MinRequiredLevel
                [maxrl] => MaxRequiredLevel
                [ub] => UseableClassID
                [gt] => GetTypes
            ACHIEVEMENTS FILTERS:
                [minpt] => Min Points
                [maxpt] => Max Points
            QUESTS FILTERS:
                [minle] => MinQuestLevel
                [maxle] => MaxQuestLevel
            SPELLS FILTERS:
                [me] => MechanicID
                [dt] => DispellTypeID
                [sc] => SpellSchoolID
                [ra] => RaceID
            NPCS FILTERS:
                [ra] => ReactionAlliance
                [rh] => ReactionHorde
                [fa] => FamilyID
                [cl] => ClassificationID
            ITEMSET FILTERS:
                [ta] => ItemsetTag
                [ty] => ItemInventoryTypeID
        */
        //WoW_Template::SetPageIndex('filters');
        if(!isset($_GET['filter'])) {
            return false;
        }
        // Try to explode
        $filter_items = explode(';', $_GET['filter']);
        if(!$filter_items) {
            return false;
        }
        $filter = array();
        $advanced_filters = array();
        $nextId = 0;
        foreach($filter_items as $item) {
            $current = explode('=', $item);
            if(!$current || !isset($current[1])) {
                continue;
            }
            $each = explode(':', $current[1]);
            if($each) {
                $temp = array(
                    'key' => $current[0],
                    'values' => array()
                );
                if(in_array($current[0], array('cr', 'crv', 'crs'))) {
                    $advanced_filters[$current[0]] = array(
                        'key' => $current[0],
                        'values' => array()
                    );
                }
                foreach($each as $value) {
                    if($value !== null) {
                        $temp['values'][] = $value;
                    }
                    if(in_array($current[0], array('cr', 'crv', 'crs')) && !empty($value)) {
                        $advanced_filters[$current[0]]['values'][] = $value;
                    }
                }
            }
            else {
                $temp = array(
                    'key' => $current[0],
                    'values' => $current[1]
                );
                if(in_array($current[0], array('cr', 'crv', 'crs'))) {
                    $advanced_filters[$current[0]] = array(
                        'key' => $current[0],
                        'values' => array($current[1])
                    );
                }
            }
            ++$nextId;
            $filter[] = $temp;
        }
        WoW_Template::SetPageData('advanced_filters', $advanced_filters);
        self::$m_filters = $filter;
        unset($filter, $item);
    }
    
    private static function InitPets() {
        self::AssignTemplatePageIndex(array('pets', 'pet'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Database::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitItemSets() {
        self::AssignTemplatePageIndex(array('itemsets', 'itemset'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Database::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitItems() {
        self::AssignTemplatePageIndex(array('items', 'item'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Items::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitNPCs() {
        self::AssignTemplatePageIndex(array('npcs', 'npc'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_NPCs::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitObjects() {
        self::AssignTemplatePageIndex(array('objects', 'object'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Database::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitSkills() {
        self::AssignTemplatePageIndex(array('skills', 'skill'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Database::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitQuests() {
        self::AssignTemplatePageIndex(array('quests', 'quest'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Quests::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitRaces() {
        self::AssignTemplatePageIndex(array('races', 'race'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Database::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitSpells() {
        self::AssignTemplatePageIndex(array('spells', 'spell'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Database::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitTitles() {
        self::AssignTemplatePageIndex(array('titles', 'title'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Database::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitWorldEvents() {
        self::AssignTemplatePageIndex(array('events', 'event'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Database::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitZones() {
        self::AssignTemplatePageIndex(array('zones', 'zone'));
        WoW_Template::SetPageData('activeTab', 0);
        WoW_Database::InitPage(WoW_Template::GetPageIndex(), self::GetPageAction());
    }
    
    private static function InitTalentCalc() {
        WoW_Template::SetPageIndex('talent');
        WoW_Template::SetPageData('activeTab', 1);
        WoW_Template::SetPageData('disable_breadcrumb', true);
    }
    
    private static function InitPetCalc() {
        WoW_Template::SetPageIndex('petcalc');
    }
    
    private static function InitCommunity() {
        WoW_Template::SetPageIndex('home'); // [PH]
    }
    
    private static function InitUtils() {
        WoW_Template::SetPageIndex('home'); // [PH]
    }
    
    private static function InitWebSite() {
        if(WoW_Template::GetPageIndex() == null) {
            // Prevent re-assigning PageIndex
            WoW_Template::SetPageIndex('home');
        }
        switch(self::GetPageID()) {
            case 'search':
                WoW_Template::SetPageIndex('search');
                WoW_Search::InitPage('search', 0);
                break;
        }
    }
    
    // The original site had user accounts, comments and website
    // achievements behind these endpoints; this install does not.
    // Without a route they returned the home page HTML, so the JS
    // waiting on them spun forever (comment rating spinner), threw
    // on eval, or alerted a page of HTML. Answer each caller in the
    // shape it expects, honestly reporting "not available" where
    // the caller has an error path for it.
    private static function InitAjaxStub() {
        $page = self::GetPageID();
        $action = self::GetPageAction();
        if($page === 'comment' && $action === 'rating') {
            header('Content-type: application/json');
            echo '{"success":false,"up":0,"down":0}';
        }
        elseif($page === 'comment' && $action === 'rate') {
            // 0 = ok, 1 = banned, 3 = too many votes, else generic error
            echo '2';
        }
        elseif($page === 'profile' && $action === 'status') {
            // [processes, status, refresh, count, errcode, nresyncs];
            // status 0 hides the queue box and stops polling.
            echo '[0,0,0,0,0,0]';
        }
        elseif($page === 'account' && $action === 'weightscales') {
            // Save expects a positive id; 0 shows the save-error alert.
            echo '0';
        }
        elseif($page === 'contactus') {
            echo 'unsupported';
        }
        elseif($page === 'cookie') {
            echo '1';
        }
        // comment delete/detach/edit, forums editpost, profile resync,
        // ajax-achievement-check, tc-explored and visited-page have
        // no visible result to report: an empty answer is enough for
        // their callbacks to finish instead of hanging.
        exit;
    }

    private static function InitData() {
        WoW_Template::SetPageIndex('data');
        $js_contents = null;
        switch(self::GetPageAction()) {
            case 'spell-scaling':
            case 'item-scaling':
            case 'realms.weight-presets':
            case 'user':
                $js_contents = file_get_contents('data/' . self::GetPageAction() . '.js');
                break;
            // Locale-depended files
            case 'weight-presets.zones':
            case 'zones':
            case 'glyphs':
                $js_contents = file_get_contents('data/' . self::GetPageAction() . '-' . WoW_Locale::GetLocaleID() . '.js');
                break;
            case 'talents':
                $class_id = (isset($_GET['class'])) ? (int) $_GET['class'] : 6;
                $js_contents = file_get_contents('data/talents-' . $class_id . '-' . WoW_Locale::GetLocaleID() . '.js');
                break;
        }
        WoW_Template::SetPageData('js-data', $js_contents); // Must be freed after using!
    }
    
    private static function AssignTemplatePageIndex($g_types) {
        WoW_Template::SetPageIndex(strpos(self::GetPageID(), $g_types[0]) !== false ? $g_types[0] : $g_types[1]);
    }
    
    // Folder the site actually runs in, detected from the request so a
    // stale or empty WoWConfig::$WoW_Path cannot break every link.
    // The config value is only a fallback (e.g. command line).
    private static function GetBasePath() {
        if(!empty($_SERVER['SCRIPT_NAME'])) {
            $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
            return $dir === '/' ? '' : rtrim($dir, '/');
        }
        return rtrim(WoWConfig::$WoW_Path, '/');
    }

    // Prefix for every generated link. Links become
    // /wowhead/index.php?/items, /wowhead/index.php?/item=123, ...
    // which Apache serves without mod_rewrite or .htaccess.
    public static function GetWoWPath() {
        return self::GetBasePath() . '/index.php?';
    }
    
    // Icon endpoint (icon.php in the site folder). The icon files are
    // not in this repository; icon.php serves them from the local
    // static folder or the sibling Armory install. See icon.php.
    public static function GetIconUrl() {
        return self::GetBasePath() . '/icon.php';
    }

    public static function GetStaticUrl() {
        if(strpos(WoWConfig::$Static_Url, 'http:') !== false) {
            return WoWConfig::$Static_Url;
        }
        $static = WoWConfig::$Static_Url;
        $configured_base = rtrim(WoWConfig::$WoW_Path, '/');
        if($configured_base !== '' && strpos($static, $configured_base . '/') === 0) {
            // Keep CSS/JS/images working if the folder was renamed or
            // WoW_Path in the config is stale.
            $static = self::GetBasePath() . substr($static, strlen($configured_base));
        }
        return sprintf('http://%s%s', $_SERVER['SERVER_NAME'], $static);
    }
    
    public static function GetUrl() {
        // Callers append 'data=user' or '/search' directly to this.
        return sprintf('http://%s%s/index.php?/', $_SERVER['SERVER_NAME'], self::GetBasePath());
    }

    public static function GetDomain() {
        return sprintf('%s%s/', $_SERVER['SERVER_NAME'], self::GetBasePath());
    }

    public static function GetCurrentPageUrl() {
        return sprintf('%sindex.php?/%s', WoW::GetDomain(), WoW_Template::GetPageData('page_url'));
    }
    
    public static function GetSiteTitle() {
        return WoWConfig::$SiteTitle;
    }
    
    public static function GetFilters() {
        if(!is_array(self::$m_filters) || !self::$m_filters) {
            self::InitFilters(false);
        }
        return self::$m_filters;
    }
    
    public static function IsRegisteredPage() {
        switch(WoW_Template::GetPageIndex()) {
            case 'achievements':
            case 'achievement':
            case 'classes':
            case 'class':
            case 'currencies':
            case 'currency':
            case 'factions':
            case 'faction':
            case 'pets':
            case 'pet':
            case 'itemsets':
            case 'itemset':
            case 'items':
            case 'item':
            case 'npcs':
            case 'npc':
            case 'objects':
            case 'object':
            case 'skills':
            case 'skill':
            case 'quests':
            case 'quest':
            case 'races':
            case 'race':
            case 'spells':
            case 'spell':
            case 'titles':
            case 'title':
            case 'events':
            case 'event':
            case 'zones':
            case 'zone':
            case 'talent':
            case 'petcalc':
            case 'filters':
            case 'compare':
            case 'profiler':
            case 'bluetracker':
            case 'maps':
            case 'guide':
            case 'patchnotes':
            case 'latest-achievements':
            case 'latest-additions':
            case 'latest-comments':
            case 'latest-screenshots':
            case 'latest-videos':
            case 'most-comments':
            case 'unrated-comments':
            case 'missing-screenshots':
            case 'random':
            case 'latest-replies':
            case 'latest-topics':
            case 'unanswered-topics':
            case 'latest-blog-comments':
            case 'blog':
            case 'forums':
            case 'website-achievements':
            case 'contests':
            case 'xfire':
            case 'irc':
            case 'aboutus':
            case 'advertise':
            case 'faq':
            case 'help':
            case 'jobs':
            case 'premium':
            case 'searchplugins':
            case 'logos':
            case 'whats-new':
            case 'client':
            case 'newsfeed':
            case 'searchbox':
            case 'tooltips':
            case 'search':
                return true;
            default:
                return false;
        }
    }
    
    public static function GetFilterValueByKey($key) {
        foreach(self::$m_filters as $filter) {
            if($filter['key'] == $key) {
                return $filter['values'];
            }
        }
        return false;
    }
    
    public static function BuildAdvancedFiltersInfo(&$criterias, &$extraCols) {
        $advanced_filters = WoW_Template::GetPageData('advanced_filters');
        $criterias = null;
        $extraCols = null;
        if($advanced_filters && is_array($advanced_filters)) {
            if(isset($advanced_filters['cr'])) {
                $criterias = '[';
                $extraCols = $criterias;
                foreach($advanced_filters['cr']['values'] as $val) {
                    $criterias .= $val . ',';
                    $extraCols .= $val . ',';
                }
                $extraCols .= ']';
                $extraCols = str_replace(',]', ']', $extraCols);
                $criterias .= ']';
                if(isset($advanced_filters['crv'])) {
                    $criterias .= ', [';
                    foreach($advanced_filters['crv']['values'] as $val) {
                        $criterias .= $val . ',';
                    }
                    $criterias .= ']';
                    if(isset($advanced_filters['crs'])) {
                        $criterias .= ', [';
                        foreach($advanced_filters['crs']['values'] as $val) {
                            $criterias .= $val . ',';
                        }
                        $criterias .= ']';
                    }
                    else {
                        $criterias = null;
                    }
                }
                else {
                    $criterias = null;
                }
            }
            else {
                $criterias = null;
            }
            $criterias = str_replace(',]', ']', $criterias);
        }
    }
    
    public static function RedirectTo($page = '') {
        header('Location: ' . WoW::GetWoWPath() . '/' . $page);
        exit;
    }
    
    public static function GetRandomPage($redirect = true) {
        $available_categories = array(
            array(
                'page' => 'item',
                'table' => 'item_template'
            ),
            array(
                'page' => 'npc',
                'table' => 'creature_template'
            ),
            array(
                'page' => 'quest',
                'table' => 'quest_template',
                'entry' => 'ID'
            ),
            /*
            array(
                'page' => 'achievement',
                'table' => 'DBPREFIX_achievement'
            ),
            array(
                'page' => 'spell',
                'table' => 'DBPREFIX_spell'
            ),
            array(
                'page' => 'class',
                'table' => 'DBPREFIX_classes'
            ),
            array(
                'page' => 'race',
                'table' => 'DBPREFIX_races'
            ),
            array(
                'page' => 'faction',
                'table' => 'DBPREFIX_faction'
            ),
            array(
                'page' => 'pet',
                'table' => 'DBPREFIX_pets'
            ),
            array(
                'page' => 'itemset',
                'table' => 'DBPREFIX_itemset'
            ),
            array(
                'page' => 'object',
                'table' => 'gameobject_template'
            ),
            array(
                'page' => 'skill',
                'table' => 'DBPREFIX_skills'
            ),
            array(
                'page' => 'title',
                'table' => 'DBPREFIX_titles'
            ),
            arrray(
                'page' => 'zone',
                'table' => 'DBPREFIX_zones'
            )
            */
        );
        $page = $available_categories[rand(0, (count($available_categories) - 1))];
        if(!isset($page['entry'])) {
            if(preg_match('/DBPREFIX/', $page['table'])) {
                $entry = 'id';
            }
            else {
                $entry = 'entry';
            }
        }
        else {
            $entry = $page['entry'];
        }
        $random_id = DB::World()->selectCell("SELECT `%s` FROM `%s` WHERE `%s` > 0 ORDER BY RAND() LIMIT 1", $entry, $page['table'], $entry);
        self::RedirectTo($page['page'] . '=' . $random_id);
    }
}
?>