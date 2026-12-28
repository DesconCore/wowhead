<?php

/**
 * Database access points.
 *
 * AzerothCore has three databases: world, auth (realms/accounts) and
 * characters. The imported wowhead_* tables live in a fourth, separate
 * database (default name: wowhead) on the same MySQL server, so the
 * dump never mixes with core data. Page queries mix world tables with
 * wowhead_* tables in a single query, so they keep running on the
 * world connection and the handler addresses the wowhead tables as
 * `wowhead`.`wowhead_<table>` (see WoW_DatabaseHandler).
 *
 * Connections are opened lazily, only when a page asks for them, and a
 * failed connection returns a disconnected handler instead of null, so
 * pages degrade instead of crashing.
 */

if (!defined('DB_WOWHEAD')) {
    define('DB_WOWHEAD', 3);
}

class DB
{
    private static $objects = array();
    private static $configs = array();
    private static $connected = array();

    public static function LoadConfigs()
    {
        self::$configs[DB_WORLD] = (object) DatabaseConfig::$world;
        self::$configs[DB_REALM] = (object) DatabaseConfig::$realm;
        if (isset(DatabaseConfig::$characters)) {
            self::$configs[DB_CHARACTERS] = (object) DatabaseConfig::$characters;
        }
        if (isset(DatabaseConfig::$wowhead)) {
            self::$configs[DB_WOWHEAD] = (object) DatabaseConfig::$wowhead;
            // The wowhead_* tables are addressed through the world
            // connection, qualified with this database name.
            if (!empty(DatabaseConfig::$wowhead['db_name'])) {
                self::$configs[DB_WORLD]->prefix_db_name = DatabaseConfig::$wowhead['db_name'];
            }
        }
        return true;
    }

    public static function ConnectToAllDBs()
    {
        self::ConnectToDB(DB_WORLD);
        self::ConnectToDB(DB_REALM);
        return true;
    }

    public static function ConnectToDB($databaseType, $realmId = 1, $add = true, $return = false)
    {
        if (self::IsConnected($databaseType)) {
            return $return ? self::$objects[$databaseType] : true;
        }
        if (!isset(self::$configs[$databaseType])) {
            return false;
        }
        $config = self::$configs[$databaseType];
        $port = isset($config->port) ? (int) $config->port : 3306;
        $db = new WoW_DatabaseHandler(
            $config->host,
            $config->user,
            $config->password,
            $config->db_name,
            isset($config->charset) ? $config->charset : null,
            isset($config->db_prefix) ? $config->db_prefix : null,
            $port,
            isset($config->prefix_db_name) ? $config->prefix_db_name : null
        );
        if (!$db->TestLink() && class_exists('WoW_Log')) {
            WoW_Log::WriteError('%s : unable to connect to database "%s".', __METHOD__, $config->db_name);
        }
        if ($add) {
            // Keep the handler even when disconnected: its query methods
            // return false, so pages degrade instead of crashing on null.
            self::$objects[$databaseType] = $db;
            self::$connected[$databaseType] = $db->TestLink();
        }
        if (!$db->TestLink()) {
            return $return ? $db : false;
        }
        return $return ? $db : true;
    }

    public static function CloseConnection($databaseType, $realmId = 1)
    {
        unset(self::$connected[$databaseType], self::$objects[$databaseType]);
        return true;
    }

    public static function IsConnected($databaseType)
    {
        return !empty(self::$connected[$databaseType]);
    }

    private static function GetDB($databaseType)
    {
        if (!isset(self::$objects[$databaseType])) {
            self::ConnectToDB($databaseType);
        }
        return isset(self::$objects[$databaseType]) ? self::$objects[$databaseType] : null;
    }

    public static function World()
    {
        return self::GetDB(DB_WORLD);
    }

    public static function Realm()
    {
        return self::GetDB(DB_REALM);
    }

    public static function Characters()
    {
        return self::GetDB(DB_CHARACTERS);
    }

    /**
     * Direct connection to the separate wowhead database. Normal page
     * queries do not need it (they run on World() with qualified
     * wowhead_* table names); it is here for tools and checks.
     */
    public static function Wowhead()
    {
        return self::GetDB(DB_WOWHEAD);
    }
}
