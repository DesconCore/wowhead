<?php

/**
 * MySQL database handler (mysqli only).
 *
 * Rewritten for current PHP:
 * - The old class-name constructor no longer runs on PHP 8, so this uses
 *   __construct() and accepts a port (USBWebServer MySQL is not on 3306).
 * - The removed "mysql" extension is gone; mysqli is the only driver.
 * - mysqli exceptions are turned off, so a wrong password or a missing
 *   table returns false instead of crashing the whole page.
 *
 * The public methods keep the old names and the old sprintf-style
 * placeholders (%d, %s, ...) plus the DBPREFIX table prefix token, so the
 * existing page classes keep working unchanged.
 *
 * The wowhead_* tables live in a separate database (default name:
 * wowhead) on the same MySQL server. When a prefix database name is
 * given, DBPREFIX_<table> tokens are rewritten to the qualified form
 * `wowhead`.`wowhead_<table>`, so queries that mix world tables with
 * wowhead_* tables keep working on the world connection.
 */

define('SINGLE_CELL',   0x01);
define('SINGLE_ROW',    0x02);
define('MULTIPLY_ROW',  0x03);
define('SQL_QUERY',     0x04);
define('OBJECT_QUERY',  0x05);
define('SQL_RAW_QUERY', 0x06);

class WoW_DatabaseHandler
{
    private $link = false;
    private $connected = false;
    private $databaseInfo = array();
    private $db_prefix = null;
    private $prefix_db_name = null;
    private $errmsg = null;
    private $errno = 0;
    private $server_version = null;
    private $queryCount = 0;
    private $queryTimeGeneration = 0.0;

    public function __construct($host, $user, $password, $dbName, $charset = null, $prefix = null, $port = 3306, $prefixDbName = null)
    {
        if (!extension_loaded('mysqli')) {
            $this->errmsg = 'The mysqli PHP extension is not loaded.';
            return;
        }

        // Keep the old "return false on error" behaviour on PHP 8.1+,
        // where mysqli throws exceptions by default.
        mysqli_report(MYSQLI_REPORT_OFF);

        $port = (int) $port;
        if ($port <= 0) {
            $port = 3306;
        }

        $this->link = @mysqli_connect($host, $user, $password, $dbName, $port);
        if (!$this->link) {
            $this->errno = mysqli_connect_errno();
            $this->errmsg = mysqli_connect_error();
            if (class_exists('WoW_Log')) {
                WoW_Log::WriteError(
                    '%s : unable to connect to MySQL (host: "%s", port: %d, db: "%s"). Error: %s. Check DatabaseConfig.php.',
                    __METHOD__,
                    $host,
                    $port,
                    $dbName,
                    $this->errmsg ? $this->errmsg : 'none'
                );
            }
            $this->link = false;
            return;
        }

        $charset = $charset ? $charset : 'utf8mb4';
        @mysqli_set_charset($this->link, $charset);

        $this->db_prefix = $prefix;
        if ($prefixDbName !== null && $prefixDbName !== '' && $prefixDbName !== $dbName
            && preg_match('/^[A-Za-z0-9_]+$/', $prefixDbName)) {
            $this->prefix_db_name = $prefixDbName;
        }
        $this->databaseInfo = array(
            'host'     => $host,
            'port'     => $port,
            'user'     => $user,
            'name'     => $dbName,
            'charset'  => $charset,
            'prefix'   => $prefix,
            'driver'   => 'mysqli',
        );
        $this->connected = true;
        $this->server_version = $this->selectCell('SELECT VERSION()');
    }

    public function TestLink()
    {
        return $this->connected;
    }

    public function GetDatabaseInfo($info)
    {
        return isset($this->databaseInfo[$info]) ? $this->databaseInfo[$info] : false;
    }

    public function GetServerVersion()
    {
        return $this->server_version;
    }

    public function GetLastErrorMessage()
    {
        return $this->errmsg;
    }

    public function GetLastErrorNum()
    {
        return $this->errno;
    }

    public function GetStatistics()
    {
        return array(
            'queryCount' => $this->queryCount,
            'queryTimeGeneration' => $this->queryTimeGeneration,
        );
    }

    public function GetInsertID()
    {
        return $this->link ? mysqli_insert_id($this->link) : 0;
    }

    public function selectCell($query)
    {
        $args = func_get_args();
        return $this->prepare($args, SINGLE_CELL);
    }

    public function selectRow($query)
    {
        $args = func_get_args();
        return $this->prepare($args, SINGLE_ROW);
    }

    public function select($query)
    {
        $args = func_get_args();
        return $this->prepare($args, MULTIPLY_ROW);
    }

    public function selectObject($query)
    {
        $args = func_get_args();
        return $this->prepare($args, OBJECT_QUERY);
    }

    public function query($query)
    {
        $args = func_get_args();
        return $this->prepare($args, SQL_QUERY);
    }

    public function RawQuery($query)
    {
        $args = func_get_args();
        return $this->prepare($args, SQL_RAW_QUERY);
    }

    private function prepare($args, $queryType)
    {
        if (!$this->connected || !$this->link) {
            return false;
        }
        if ($queryType !== SQL_RAW_QUERY) {
            $count = count($args);
            for ($i = 1; $i < $count; $i++) {
                if (is_string($args[$i])) {
                    $args[$i] = mysqli_real_escape_string($this->link, $args[$i]);
                } elseif (is_array($args[$i])) {
                    $args[$i] = $this->convertArray($args[$i]);
                } elseif ($args[$i] === null) {
                    $args[$i] = '';
                } elseif (is_bool($args[$i])) {
                    $args[$i] = $args[$i] ? 1 : 0;
                }
            }
        }
        $sql = count($args) > 1 ? call_user_func_array('sprintf', $args) : $args[0];
        if ($sql === false) {
            return false;
        }
        if (strpos($sql, 'DBPREFIX') !== false) {
            if ($this->db_prefix === null || $this->db_prefix === '') {
                if (class_exists('WoW_Log')) {
                    WoW_Log::WriteError('%s : database prefix is not defined, query skipped (%s).', __METHOD__, $sql);
                }
                return false;
            }
            if ($this->prefix_db_name !== null
                && preg_match('/^[A-Za-z0-9_]+$/', $this->db_prefix)) {
                // Separate wowhead database: `DBPREFIX_spell` and
                // DBPREFIX_spell both become `wowhead`.`wowhead_spell`.
                $qualified = '`' . $this->prefix_db_name . '`.`' . $this->db_prefix . '_$1`';
                $sql = preg_replace('/`DBPREFIX_([A-Za-z0-9_]+)`/', $qualified, $sql);
                $sql = preg_replace('/\bDBPREFIX_([A-Za-z0-9_]+)\b/', $qualified, $sql);
            }
            $sql = str_replace('DBPREFIX', $this->db_prefix, $sql);
        }
        return $this->run($sql, $queryType);
    }

    private function run($sql, $queryType)
    {
        $start = microtime(true);
        $this->queryCount++;
        $result = @mysqli_query($this->link, $sql);
        $this->errno = mysqli_errno($this->link);
        $this->errmsg = mysqli_error($this->link);

        if ($result === false) {
            if (class_exists('WoW_Log')) {
                WoW_Log::WriteLog(
                    '%s : SQL query failed (%s). MySQL error: %s',
                    __METHOD__,
                    $sql,
                    $this->errmsg ? sprintf('"%s" (Error #%d)', $this->errmsg, $this->errno) : 'none'
                );
            }
            return false;
        }

        $output = false;
        switch ($queryType) {
            case SINGLE_CELL:
                $row = is_object($result) ? mysqli_fetch_array($result) : null;
                $output = is_array($row) && isset($row[0]) ? $row[0] : false;
                break;
            case SINGLE_ROW:
                $output = is_object($result) ? mysqli_fetch_assoc($result) : false;
                if ($output === null) {
                    $output = false;
                }
                break;
            case MULTIPLY_ROW:
                $output = array();
                if (is_object($result)) {
                    while ($row = mysqli_fetch_assoc($result)) {
                        $output[] = $row;
                    }
                }
                break;
            case OBJECT_QUERY:
                $output = array();
                if (is_object($result)) {
                    while ($row = mysqli_fetch_object($result)) {
                        $output[] = $row;
                    }
                }
                break;
            case SQL_QUERY:
            case SQL_RAW_QUERY:
                $output = true;
                break;
        }

        if (is_object($result)) {
            mysqli_free_result($result);
        }
        $elapsed = round(microtime(true) - $start, 4);
        $this->queryTimeGeneration += $elapsed;
        if (class_exists('WoW_Log')) {
            WoW_Log::WriteSql('[%s ms]: %s', $elapsed, $sql);
        }
        return $output;
    }

    private function convertArray($source)
    {
        $parts = array();
        foreach ($source as $value) {
            if ($value === null) {
                continue;
            }
            $parts[] = "'" . mysqli_real_escape_string($this->link, (string) $value) . "'";
        }
        return $parts ? implode(', ', $parts) : "''";
    }

    public function __destruct()
    {
        if ($this->link) {
            @mysqli_close($this->link);
            $this->link = false;
        }
        $this->connected = false;
    }
}
