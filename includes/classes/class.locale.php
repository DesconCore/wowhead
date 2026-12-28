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

Class WoW_Locale {
    private static $locale_name = null;
    private static $locale_id = -1;
    private static $locale_holder = null;
    
    public static function SetLocale($locale_name, $locale_id, $load_locale = true) {
        // Only English and Russian ship with this project: they are the
        // only locales with a PHP string file (includes/locales/), a
        // JavaScript/CSS locale (static/js|css/locale_*.js|css) and
        // data files (data/*-0.js, data/*-8.js). The language menu
        // used to offer French, German and Spanish too; picking one
        // stored it in a year-long cookie, every page then asked for
        // locale_frfr.js / locale_dede.js / locale_eses.js (404, so
        // LANG was undefined and the whole interface broke) and for
        // data/zones-2.js style files that do not exist either.
        // Anything that is not a supported locale - an old cookie, a
        // ?locale=fr link, a stale config default - falls back to
        // English here, and the cookie written below replaces the bad
        // one, so an install already stuck in a broken language heals
        // itself on the next page load.
        $name = self::GetAppropriateLocaleNameForLocale($locale_name);
        if(($name === 'en' && (int) $locale_id === LOCALE_EN)
            || ($name === 'ru' && (int) $locale_id === LOCALE_RU)) {
            self::$locale_name = $name;
            self::$locale_id = (int) $locale_id;
        } else {
            self::$locale_name = 'en';
            self::$locale_id = LOCALE_EN;
        }
        if($load_locale) {
            self::LoadLocale();
        }
        setcookie('wow_locale', self::$locale_name, strtotime('NEXT YEAR'), '/');
        $_COOKIE['wow_locale'] = self::$locale_name;
        setcookie('wow_locale_id', self::$locale_id, strtotime('NEXT YEAR'), '/');
        $_COOKIE['wow_locale_id'] = self::$locale_id;
    }
    
    public static function GetLocale($type = LOCALE_SINGLE) {
        switch($type) {
            default:
            case LOCALE_SINGLE:
                return self::$locale_name;
                break;
            case LOCALE_DOUBLE:
                return self::$locale_id == LOCALE_EN ? 'en-us' : self::$locale_name . '-' . self::$locale_name;
                break;
            case LOCALE_SPLIT:
                return self::$locale_id == LOCALE_EN ? 'enus' : self::$locale_name . self::$locale_name;
                break;
            case LOCALE_PATH:
                return self::$locale_id == LOCALE_EN ? 'en_us' : self::$locale_name . '_' . self::$locale_name;
        }
    }
    
    public static function GetLocaleID() {
        return self::$locale_id;
    }
    
    // AzerothCore *_locale tables store the locale as a string
    // (enUS, deDE, esES, frFR, ruRU, ptBR, ...), not as the old
    // MaNGOS numeric name_loc<N> column suffix.
    public static function GetAzerothCoreLocale() {
        switch(self::$locale_id) {
            case LOCALE_DE: return 'deDE';
            case LOCALE_ES: return 'esES';
            case LOCALE_FR: return 'frFR';
            case LOCALE_RU: return 'ruRU';
            default: return 'enUS';
        }
    }
    
    public static function LoadLocale() {
        if(self::$locale_name == null || self::$locale_id == -1) {
            return false;
        }
        // English first, then the selected locale on top of it: keys
        // a translation is missing (the Russian file has no
        // armor_cloth/leather/mail/plate) fall back to English instead
        // of showing the raw key on the page.
        $WoW_Locale = array();
        @include(WOW_DIRECTORY . '/includes/locales/locale_en.php');
        $english = isset($WoW_Locale) && is_array($WoW_Locale) ? $WoW_Locale : array();
        if(self::$locale_name !== 'en') {
            $WoW_Locale = array();
            if(@include(WOW_DIRECTORY . '/includes/locales/locale_' . self::$locale_name . '.php')
                && isset($WoW_Locale) && is_array($WoW_Locale)) {
                $english = array_merge($english, $WoW_Locale);
            }
        }
        self::$locale_holder = $english;
        return true;
    }
    
    public static function GetString($index, $gender = -1) {
        if(!isset(self::$locale_holder[$index])) {
            return $index;
        }
        $string = self::$locale_holder[$index];
        // Replace $gTEXT_MALE:TEXT_FEMALE; to correct one according with provided gender ID.
        // AoWoW
        if(preg_match('/\$g(.*?):(.*?);/iu', $string, $matches)) {
            if(!is_array($matches) || !isset($matches[0]) || !isset($matches[1]) || !isset($matches[2])) {
                return $string;
            }
            switch($gender) {
                default:
                case GENDER_MALE:
                    $string = str_replace($matches[0], $matches[1], $string);
                    break;
                case GENDER_FEMALE:
                    $string = str_replace($matches[0], $matches[2], $string);
                    break;
            }
        }
        return $string;
    }
    
    public static function GetMenuString() {
        // There is no separate menu string holder; the old code read
        // an undeclared property here.
        return null;
    }
    
    public static function IsLocale($locale_str, $locale_id) {
        switch(strtolower($locale_str)) {
            case 'de':
            case 'dede':
            case 'de-de':
            case 'de_de';
                return $locale_id == LOCALE_DE;
            case 'en':
            case 'enen':
            case 'enus':
            case 'engb':
            case 'en-en':
            case 'en-us':
            case 'en-gb':
            case 'en_en':
            case 'en_us':
            case 'en_gb':
                return $locale_id == LOCALE_EN;
            case 'es':
            case 'eses':
            case 'es-es':
            case 'es_es':
                return $locale_id == LOCALE_ES;
            case 'fr':
            case 'frfr':
            case 'fr-fr':
            case 'fr_fr':
                return $locale_id == LOCALE_FR;
            case 'ru':
            case 'ruru':
            case 'ru-ru':
            case 'ru_ru':
                return $locale_id == LOCALE_RU;
        }
        return false;
    }
    
    public static function GetLocaleIDForLocale($locale_str) {
        switch(strtolower($locale_str)) {
            case 'de':
            case 'dede':
            case 'de-de':
            case 'de_de';
                return LOCALE_DE;
            case 'en':
            case 'enen':
            case 'enus':
            case 'engb':
            case 'en-en':
            case 'en-us':
            case 'en-gb':
            case 'en_en':
            case 'en_us':
            case 'en_gb':
                return LOCALE_EN;
            case 'es':
            case 'eses':
            case 'es-es':
            case 'es_es':
                return LOCALE_ES;
            case 'fr':
            case 'frfr':
            case 'fr-fr':
            case 'fr_fr':
                return LOCALE_FR;
            case 'ru':
            case 'ruru':
            case 'ru-ru':
            case 'ru_ru':
                return LOCALE_RU;
        }
        return false;
    }
    
    private static function GetAppropriateLocaleNameForLocale($locale_str) {
        switch(strtolower($locale_str)) {
            case 'de':
            case 'dede':
            case 'de-de':
            case 'de_de';
                return 'de';
            case 'en':
            case 'enen':
            case 'enus':
            case 'engb':
            case 'en-en':
            case 'en-us':
            case 'en-gb':
            case 'en_en':
            case 'en_us':
            case 'en_gb':
                return 'en';
            case 'es':
            case 'eses':
            case 'es-es':
            case 'es_es':
                return 'es';
            case 'fr':
            case 'frfr':
            case 'fr-fr':
            case 'fr_fr':
                return 'fr';
            case 'ru':
            case 'ruru':
            case 'ru-ru':
            case 'ru_ru':
                return 'ru';
        }
    }
}
?>