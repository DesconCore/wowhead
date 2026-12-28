<?php
/**
 * WowheadParser for WotLK / AzerothCore.
 *
 * Reads Wrath of the Lich King pages from Wowhead
 * (https://www.wowhead.com/wotlk/...) and writes reviewable SQL files
 * for AzerothCore (acore_world) and for this site's own wowhead
 * database (item sets). It never connects to a database and never
 * applies the SQL itself: review the generated file, back up, then
 * import it yourself.
 *
 * This is a fresh implementation for 3.3.5. The old AshamaneProject
 * WowheadParser targeted retail-era TrinityCore pages and tables
 * (npc_trainer, quest_template.id, item_wod, blackmarket_template),
 * none of which exist in AzerothCore.
 *
 * Usage:
 *   php WowheadParser.php npc 36597
 *   php WowheadParser.php npc 36597,36853 --out=icc.sql
 *   php WowheadParser.php item 49623
 *   php WowheadParser.php object 207472
 *   php WowheadParser.php quest 24545
 *   php WowheadParser.php item-set 884
 *
 * Run with --help for all options.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "WowheadParser is a command line tool.\n";
    exit(1);
}

class WowheadParserException extends Exception {}

/**
 * Minimal JavaScript literal parser.
 *
 * Wowhead embeds its listview rows as JavaScript literals, not strict
 * JSON: keys may be unquoted and strings may use single quotes. This
 * parser handles objects, arrays, strings, numbers, true/false/null
 * and undefined, with trailing commas.
 */
class JsLiteralParser
{
    private $text;
    private $pos;
    private $len;

    public function __construct($text, $pos = 0)
    {
        $this->text = $text;
        $this->pos = $pos;
        $this->len = strlen($text);
    }

    public function parseValue()
    {
        $this->skipSpace();
        if ($this->pos >= $this->len) {
            throw new WowheadParserException('Unexpected end of JavaScript literal');
        }
        $ch = $this->text[$this->pos];
        if ($ch === '{') {
            return $this->parseObject();
        }
        if ($ch === '[') {
            return $this->parseArray();
        }
        if ($ch === '"' || $ch === "'") {
            return $this->parseString();
        }
        if (preg_match('/\G(true|false|null|undefined)\b/', $this->text, $m, 0, $this->pos)) {
            $this->pos += strlen($m[1]);
            if ($m[1] === 'true') {
                return true;
            }
            if ($m[1] === 'false') {
                return false;
            }
            return null;
        }
        if (preg_match('/\G-?(?:0[xX][0-9a-fA-F]+|\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)/', $this->text, $m, 0, $this->pos)) {
            $this->pos += strlen($m[0]);
            if (preg_match('/^0[xX]/', $m[0])) {
                return hexdec($m[0]);
            }
            return strpos($m[0], '.') !== false || stripos($m[0], 'e') !== false
                ? (float) $m[0] : (int) $m[0];
        }
        throw new WowheadParserException('Cannot parse JavaScript literal at byte ' . $this->pos);
    }

    private function parseObject()
    {
        $result = array();
        $this->pos++; // {
        $this->skipSpace();
        if ($this->peek() === '}') {
            $this->pos++;
            return $result;
        }
        while (true) {
            $this->skipSpace();
            $ch = $this->peek();
            if ($ch === '"' || $ch === "'") {
                $key = $this->parseString();
            } elseif (preg_match('/\G[A-Za-z_$][A-Za-z0-9_$]*/', $this->text, $m, 0, $this->pos)) {
                $key = $m[0];
                $this->pos += strlen($key);
            } elseif (preg_match('/\G-?\d+/', $this->text, $m, 0, $this->pos)) {
                $key = $m[0];
                $this->pos += strlen($key);
            } else {
                throw new WowheadParserException('Bad object key at byte ' . $this->pos);
            }
            $this->skipSpace();
            if ($this->peek() !== ':') {
                throw new WowheadParserException('Expected ":" at byte ' . $this->pos);
            }
            $this->pos++;
            $result[$key] = $this->parseValue();
            $this->skipSpace();
            $ch = $this->peek();
            if ($ch === ',') {
                $this->pos++;
                $this->skipSpace();
                if ($this->peek() === '}') {
                    $this->pos++;
                    return $result;
                }
                continue;
            }
            if ($ch === '}') {
                $this->pos++;
                return $result;
            }
            throw new WowheadParserException('Expected "," or "}" at byte ' . $this->pos);
        }
    }

    private function parseArray()
    {
        $result = array();
        $this->pos++; // [
        $this->skipSpace();
        if ($this->peek() === ']') {
            $this->pos++;
            return $result;
        }
        while (true) {
            $result[] = $this->parseValue();
            $this->skipSpace();
            $ch = $this->peek();
            if ($ch === ',') {
                $this->pos++;
                $this->skipSpace();
                if ($this->peek() === ']') {
                    $this->pos++;
                    return $result;
                }
                continue;
            }
            if ($ch === ']') {
                $this->pos++;
                return $result;
            }
            throw new WowheadParserException('Expected "," or "]" at byte ' . $this->pos);
        }
    }

    private function parseString()
    {
        $quote = $this->text[$this->pos];
        $this->pos++;
        $out = '';
        while ($this->pos < $this->len) {
            $ch = $this->text[$this->pos++];
            if ($ch === $quote) {
                return $out;
            }
            if ($ch !== '\\') {
                $out .= $ch;
                continue;
            }
            if ($this->pos >= $this->len) {
                break;
            }
            $esc = $this->text[$this->pos++];
            switch ($esc) {
                case 'n': $out .= "\n"; break;
                case 'r': $out .= "\r"; break;
                case 't': $out .= "\t"; break;
                case 'b': $out .= "\010"; break;
                case 'f': $out .= "\014"; break;
                case 'v': $out .= "\013"; break;
                case '0': $out .= "\0"; break;
                case 'x':
                    $hex = substr($this->text, $this->pos, 2);
                    if (preg_match('/^[0-9a-fA-F]{2}$/', $hex)) {
                        $out .= chr(hexdec($hex));
                        $this->pos += 2;
                    } else {
                        $out .= 'x';
                    }
                    break;
                case 'u':
                    $hex = substr($this->text, $this->pos, 4);
                    if (preg_match('/^[0-9a-fA-F]{4}$/', $hex)) {
                        $out .= self::utf8Encode(hexdec($hex));
                        $this->pos += 4;
                    } else {
                        $out .= 'u';
                    }
                    break;
                default:
                    $out .= $esc;
            }
        }
        throw new WowheadParserException('Unterminated string in JavaScript literal');
    }

    private static function utf8Encode($code)
    {
        if ($code < 0x80) {
            return chr($code);
        }
        if ($code < 0x800) {
            return chr(0xC0 | ($code >> 6)) . chr(0x80 | ($code & 0x3F));
        }
        return chr(0xE0 | ($code >> 12)) . chr(0x80 | (($code >> 6) & 0x3F)) . chr(0x80 | ($code & 0x3F));
    }

    private function peek()
    {
        return $this->pos < $this->len ? $this->text[$this->pos] : '';
    }

    private function skipSpace()
    {
        while ($this->pos < $this->len) {
            $ch = $this->text[$this->pos];
            if ($ch === ' ' || $ch === "\t" || $ch === "\n" || $ch === "\r") {
                $this->pos++;
                continue;
            }
            if ($ch === '/' && $this->pos + 1 < $this->len && $this->text[$this->pos + 1] === '/') {
                $nl = strpos($this->text, "\n", $this->pos);
                $this->pos = $nl === false ? $this->len : $nl + 1;
                continue;
            }
            if ($ch === '/' && $this->pos + 1 < $this->len && $this->text[$this->pos + 1] === '*') {
                $end = strpos($this->text, '*/', $this->pos + 2);
                $this->pos = $end === false ? $this->len : $end + 2;
                continue;
            }
            break;
        }
    }
}

class WowheadParserWotlk
{
    const VERSION = '1.0.0';

    private $options;
    private $warnings = array();
    private $summary = array();

    public function __construct($options)
    {
        $this->options = $options;
    }

    public static function defaultOptions()
    {
        return array(
            'type' => null,
            'ids' => array(),
            'out' => null,
            'locale' => 'en',
            'delay' => 1500,
            'timeout' => 30,
            'inputDir' => null,
            'cacheDir' => null,
            'refresh' => false,
            'replaceLoot' => false,
            'lootEntry' => null,
            'lootMode' => 1,
            'splitModes' => false,
            'trainerId' => null,
            'templateUpdates' => false,
            'screenshotsDir' => null,
            'json' => null,
            'dryRun' => false,
        );
    }

    public function run()
    {
        $type = $this->options['type'];
        $ids = $this->options['ids'];
        $isItemSet = $type === 'item-set';
        $targetDb = $isItemSet ? 'wowhead' : 'acore_world';

        $sections = array();
        $first = true;
        foreach ($ids as $id) {
            if (!$first && !$this->options['inputDir']) {
                usleep(max(500, (int) $this->options['delay']) * 1000);
            }
            $first = false;
            $html = $this->loadPage($type, $id);
            $page = $this->parsePage($type, $id, $html);
            $sections[] = $this->buildSql($type, $id, $page);
            if ($this->options['screenshotsDir'] && $type === 'npc') {
                $this->downloadScreenshot($id, $page);
            }
        }

        $sql = $this->header($type, $ids, $targetDb) . implode("\n", $sections);
        if ($this->warnings) {
            $sql .= "\n-- Warnings:\n";
            foreach (array_unique($this->warnings) as $warning) {
                $sql .= '--   ' . $warning . "\n";
            }
        }

        if ($this->options['json']) {
            $json = json_encode(array(
                'type' => $type,
                'ids' => $ids,
                'targetDatabase' => $targetDb,
                'pages' => $this->summary,
                'warnings' => array_values(array_unique($this->warnings)),
            ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            file_put_contents($this->options['json'], $json . "\n");
            echo 'Wrote ' . $this->options['json'] . "\n";
        }

        if ($this->options['dryRun']) {
            echo $sql;
            return;
        }
        $out = $this->options['out'];
        if (!$out) {
            $out = 'wowhead-wotlk-' . $type . '-' . implode('-', array_slice($ids, 0, 3))
                . (count($ids) > 3 ? '-etc' : '') . '.sql';
        }
        if (file_put_contents($out, $sql) === false) {
            throw new WowheadParserException('Cannot write ' . $out);
        }
        echo 'Wrote ' . $out . ' (' . strlen($sql) . " bytes) for database " . $targetDb . "\n";
        echo "Review it before importing. Nothing was applied to any database.\n";
        foreach (array_unique($this->warnings) as $warning) {
            echo 'Warning: ' . $warning . "\n";
        }
    }

    private function header($type, $ids, $targetDb)
    {
        $lines = array(
            '-- Generated by WowheadParser for WotLK / AzerothCore ' . self::VERSION,
            '-- Source: Wowhead Wrath of the Lich King pages (www.wowhead.com/wotlk/)',
            '-- Type: ' . $type . '  IDs: ' . implode(', ', $ids),
            '-- Target database: ' . $targetDb,
            '-- Generated: ' . date('Y-m-d H:i:s'),
            '--',
            '-- REVIEW BEFORE IMPORTING. Back up ' . $targetDb . ' first.',
            '-- By default loot/vendor/quest rows only delete the exact',
            '-- pairs generated below, so unrelated rows are kept.',
            '',
        );
        return implode("\n", $lines) . "\n";
    }

    public function pageUrl($type, $id)
    {
        $host = $this->options['locale'] === 'ru' ? 'ru.wowhead.com' : 'www.wowhead.com';
        return 'https://' . $host . '/wotlk/' . $type . '=' . $id;
    }

    private function loadPage($type, $id)
    {
        if ($this->options['inputDir']) {
            foreach (array($type . '-' . $id . '.html', $id . '.html') as $name) {
                $path = rtrim($this->options['inputDir'], '/\\') . DIRECTORY_SEPARATOR . $name;
                if (is_file($path)) {
                    return file_get_contents($path);
                }
            }
            throw new WowheadParserException('Saved page not found for ' . $type . ' ' . $id
                . ' in ' . $this->options['inputDir']);
        }

        $cacheFile = null;
        if ($this->options['cacheDir']) {
            if (!is_dir($this->options['cacheDir'])) {
                mkdir($this->options['cacheDir'], 0777, true);
            }
            $cacheFile = rtrim($this->options['cacheDir'], '/\\') . DIRECTORY_SEPARATOR
                . $type . '-' . $id . '-' . $this->options['locale'] . '.html';
            if (!$this->options['refresh'] && is_file($cacheFile)) {
                return file_get_contents($cacheFile);
            }
        }

        $url = $this->pageUrl($type, $id);
        echo 'Fetching ' . $url . "\n";
        $html = $this->fetch($url);
        if ($cacheFile) {
            file_put_contents($cacheFile, $html);
        }
        return $html;
    }

    private function fetch($url)
    {
        $context = stream_context_create(array(
            'http' => array(
                'method' => 'GET',
                'timeout' => max(5, (int) $this->options['timeout']),
                'follow_location' => 1,
                'max_redirects' => 5,
                'ignore_errors' => true,
                'header' => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) WowheadParser-WotLK/" . self::VERSION . "\r\n"
                    . "Accept: text/html\r\n",
            ),
            'ssl' => array('verify_peer' => true, 'verify_peer_name' => true),
        ));
        $body = @file_get_contents($url, false, $context);
        $status = 0;
        if (isset($http_response_header[0])
            && preg_match('#^HTTP/\S+\s+(\d+)#', $http_response_header[0], $m)) {
            $status = (int) $m[1];
        }
        if ($body === false || $body === '' || $status >= 400) {
            throw new WowheadParserException('Could not fetch ' . $url
                . ($status ? ' (HTTP ' . $status . ')' : '')
                . '. Check the ID, your connection, or save the page HTML'
                . ' and use --input-dir.');
        }
        return $body;
    }

    /**
     * Extract everything we need from one page. Public so the tests
     * can feed it saved HTML fixtures.
     */
    public function parsePage($type, $id, $html)
    {
        $listviews = self::extractListviews($html);
        $entity = self::extractEntity($type, $id, $html);
        $name = '';
        if (!empty($entity['name'])) {
            $name = $entity['name'];
        } elseif (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $html, $m)) {
            $name = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
        } elseif (preg_match('/<title>(.*?)<\/title>/is', $html, $m)) {
            $name = trim(preg_replace('/\s*-\s*.*$/', '',
                html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8')));
        }

        $screenshots = array();
        if (preg_match_all('#https?://wow\.zamimg\.com/uploads/screenshots/[^"\'\s<>]+#i', $html, $m)) {
            foreach ($m[0] as $shot) {
                $shot = html_entity_decode($shot, ENT_QUOTES, 'UTF-8');
                // Thumbnails live under .../screenshots/thumb/; the
                // full picture is the same name one folder up.
                $full = str_replace('/screenshots/thumb/', '/screenshots/', $shot);
                if (!in_array($full, $screenshots, true)) {
                    $screenshots[] = $full;
                }
            }
        }

        $page = array(
            'id' => $id,
            'name' => $name,
            'entity' => $entity,
            'listviews' => $listviews,
            'screenshots' => $screenshots,
            'bonuses' => $type === 'item-set' ? self::extractSetBonuses($html) : array(),
            'itemLinks' => self::extractItemLinks($html),
        );
        $counts = array();
        foreach ($listviews as $lvId => $lv) {
            $counts[$lvId] = count($lv['data']);
        }
        $this->summary[] = array(
            'id' => $id,
            'name' => $name,
            'url' => $this->pageUrl($type, $id),
            'listviews' => $counts,
            'screenshots' => count($screenshots),
        );
        if (!$listviews && !$entity) {
            $this->warnings[] = $type . ' ' . $id
                . ': no embedded listview data found; the page layout may have changed.';
        }
        return $page;
    }

    public static function extractListviews($html)
    {
        $found = array();

        // Current shape: g_listviews.drops.data = [ ... ];
        if (preg_match_all('/g_listviews\.([A-Za-z0-9_-]+)\.data\s*=\s*/', $html, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[1] as $i => $cap) {
                $rows = self::parseLiteralAt($html, $m[0][$i][1] + strlen($m[0][$i][0]));
                if (is_array($rows)) {
                    self::addListview($found, $cap[0], null, $rows);
                }
            }
        }
        // g_listviews.drops = {template: 'item', data: [ ... ]};
        if (preg_match_all('/g_listviews(?:\.([A-Za-z0-9_-]+)|\[\s*[\'"]([^\'"]+)[\'"]\s*\])\s*=\s*/',
                $html, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as $i => $whole) {
                $lvId = !empty($m[1][$i][0]) ? $m[1][$i][0] : $m[2][$i][0];
                $obj = self::parseLiteralAt($html, $whole[1] + strlen($whole[0]));
                if (is_array($obj) && isset($obj['data']) && is_array($obj['data'])) {
                    self::addListview($found, $lvId,
                        isset($obj['template']) ? $obj['template'] : null, $obj['data']);
                }
            }
        }
        // Classic shape: new Listview({template: 'item', id: 'drops', ..., data: [ ... ]});
        if (preg_match_all('/new\s+(?:WH\.)?Listview\s*\(\s*/', $html, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as $whole) {
                $obj = self::parseLiteralAt($html, $whole[1] + strlen($whole[0]));
                if (is_array($obj) && !empty($obj['id'])
                    && isset($obj['data']) && is_array($obj['data'])) {
                    self::addListview($found, $obj['id'],
                        isset($obj['template']) ? $obj['template'] : null, $obj['data']);
                }
            }
        }
        return $found;
    }

    private static function addListview(&$found, $id, $template, $rows)
    {
        $rows = array_values(array_filter($rows, 'is_array'));
        if (!isset($found[$id]) || count($rows) > count($found[$id]['data'])) {
            $found[$id] = array('template' => $template, 'data' => $rows);
        }
    }

    private static function parseLiteralAt($html, $pos)
    {
        try {
            $parser = new JsLiteralParser($html, $pos);
            return $parser->parseValue();
        } catch (Exception $e) {
            return null;
        }
    }

    public static function extractEntity($type, $id, $html)
    {
        $globals = array(
            'npc' => 'g_npcs',
            'item' => 'g_items',
            'quest' => 'g_quests',
            'object' => 'g_objects',
            'item-set' => 'g_itemsets',
        );
        if (!isset($globals[$type])) {
            return array();
        }
        $global = $globals[$type];
        $patterns = array(
            '/\$\.extend\(\s*' . $global . '\[\s*' . $id . '\s*\]\s*,\s*/',
            '/' . $global . '\[\s*' . $id . '\s*\]\s*=\s*/',
        );
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $html, $m, PREG_OFFSET_CAPTURE)) {
                $obj = self::parseLiteralAt($html, $m[0][1] + strlen($m[0][0]));
                if (is_array($obj)) {
                    return $obj;
                }
            }
        }
        return array();
    }

    public static function extractSetBonuses($html)
    {
        $text = html_entity_decode(strip_tags(
            preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $html)),
            ENT_QUOTES, 'UTF-8');
        $bonuses = array();
        if (preg_match_all('/(\d+)\s+pieces:\s*([^\r\n]+)/i', $text, $m)) {
            foreach ($m[1] as $i => $pieces) {
                $bonus = trim(preg_replace('/\s+/', ' ', $m[2][$i]));
                $bonus = preg_replace('/\s*(Summary|Related|Comments|Screenshots).*$/i', '', $bonus);
                if ($bonus !== '') {
                    $bonuses[] = array('pieces' => (int) $pieces, 'text' => trim($bonus));
                }
            }
        }
        return $bonuses;
    }

    public static function extractItemLinks($html)
    {
        $ids = array();
        if (preg_match_all('#/wotlk/item=(\d+)#', $html, $m)) {
            foreach ($m[1] as $itemId) {
                $itemId = (int) $itemId;
                if (!in_array($itemId, $ids, true)) {
                    $ids[] = $itemId;
                }
            }
        }
        return $ids;
    }

    /* ---------------- SQL building ---------------- */

    public function buildSql($type, $id, $page)
    {
        $name = $page['name'] !== '' ? $page['name'] : ucfirst($type) . ' ' . $id;
        $sql = '-- ' . $type . ' ' . $id . ': ' . self::commentText($name) . "\n"
            . '-- ' . $this->pageUrl($type, $id) . "\n";
        switch ($type) {
            case 'npc':
                $sql .= $this->npcSql($id, $page, $name);
                break;
            case 'item':
                $sql .= $this->itemSql($id, $page, $name);
                break;
            case 'object':
                $sql .= $this->objectSql($id, $page, $name);
                break;
            case 'quest':
                $sql .= $this->questSql($id, $page, $name);
                break;
            case 'item-set':
                $sql .= $this->itemSetSql($id, $page, $name);
                break;
        }
        if ($page['screenshots']) {
            $sql .= '-- Screenshots found: ' . count($page['screenshots'])
                . ' (first: ' . $page['screenshots'][0] . ")\n";
        }
        return $sql . "\n";
    }

    private function npcSql($id, $page, $name)
    {
        $sql = '';
        $lootEntry = $this->options['lootEntry'] ? (int) $this->options['lootEntry'] : $id;
        if ($lootEntry !== $id) {
            $sql .= '-- Loot rows use Entry ' . $lootEntry . ' (--loot-entry).' . "\n";
        } else {
            $sql .= '-- Loot rows use Entry = NPC entry. If creature_template.lootid'
                . ' differs for this NPC, re-run with --loot-entry=<lootid>.' . "\n";
        }
        if ($this->options['templateUpdates']) {
            $sql .= $this->creatureTemplateUpdate($id, $page);
        }
        $sql .= $this->lootSql('creature_loot_template', $lootEntry,
            $this->rows($page, array('drops')), $name, true);
        $sql .= $this->lootSql('skinning_loot_template', $lootEntry,
            $this->rows($page, array('skinning')), $name, true);
        $sql .= $this->lootSql('pickpocketing_loot_template', $lootEntry,
            $this->rows($page, array('pickpocketing')), $name, true);
        if ($this->rows($page, array('drop-currency'))) {
            $sql .= "-- Currency drops are listed on Wowhead but not generated:"
                . " currency ids are not item entries.\n";
        }
        $sql .= $this->vendorSql($id, $this->rows($page, array('sells')), null, $name);
        $sql .= $this->questRelationSql('creature_queststarter', $id,
            $this->rowIds($this->rows($page, array('starts'))));
        $sql .= $this->questRelationSql('creature_questender', $id,
            $this->rowIds($this->rows($page, array('ends'))));
        $teaches = $this->rows($page, array('teaches', 'teaches-recipe', 'teaches-ability'));
        if ($teaches) {
            if ($this->options['trainerId']) {
                $sql .= $this->trainerSql((int) $this->options['trainerId'], $teaches, $name);
            } else {
                $this->warnings[] = 'npc ' . $id . ' teaches ' . count($teaches)
                    . ' spells; re-run with --trainer-id=<TrainerId from creature_default_trainer>'
                    . ' to generate trainer_spell rows.';
                $sql .= '-- Teaches ' . count($teaches)
                    . " spells (no trainer_spell rows: pass --trainer-id).\n";
            }
        }
        return $sql === '' ? "-- No SQL rows found for this NPC.\n" : $sql;
    }

    private function creatureTemplateUpdate($id, $page)
    {
        $e = $page['entity'];
        if (!$e) {
            return '';
        }
        $sets = array();
        if (!empty($e['name'])) {
            $sets[] = '`name` = ' . self::sqlString($e['name']);
        }
        if (isset($e['tag'])) {
            $sets[] = '`subname` = ' . self::sqlString($e['tag']);
        }
        $min = isset($e['minlevel']) ? (int) $e['minlevel'] : 0;
        $max = isset($e['maxlevel']) ? (int) $e['maxlevel'] : 0;
        if ($min === 9999 || $max === 9999 || !empty($e['boss'])) {
            // Wowhead marks raid bosses with level ?? (9999).
            $sets[] = '`minlevel` = 83';
            $sets[] = '`maxlevel` = 83';
            $sets[] = '`rank` = 3';
        } else {
            if ($min > 0) {
                $sets[] = '`minlevel` = ' . $min;
            }
            if ($max > 0) {
                $sets[] = '`maxlevel` = ' . $max;
            }
            if (isset($e['classification'])) {
                $sets[] = '`rank` = ' . (int) $e['classification'];
            }
        }
        if (isset($e['type'])) {
            $sets[] = '`type` = ' . (int) $e['type'];
        }
        if (isset($e['family'])) {
            $sets[] = '`family` = ' . (int) $e['family'];
        }
        if (!$sets) {
            return '';
        }
        return '-- Optional template update (--template-updates): check it does not'
            . " overwrite custom data.\n"
            . 'UPDATE `creature_template` SET ' . implode(', ', $sets)
            . ' WHERE `entry` = ' . $id . ";\n";
    }

    private function itemSql($id, $page, $name)
    {
        $sql = '';
        // Dropped / skinned / pickpocketed by NPCs: one loot row per NPC.
        $sources = array(
            'creature_loot_template' => array('dropped-by', 'drops'),
            'skinning_loot_template' => array('skinned-from', 'skinning'),
            'pickpocketing_loot_template' => array('pickpocketed-from', 'pickpocketing'),
        );
        foreach ($sources as $table => $lvIds) {
            foreach ($this->rows($page, $lvIds) as $row) {
                if (empty($row['id'])) {
                    continue;
                }
                $lootRow = $row;
                $lootRow['id'] = $id;
                $sql .= $this->lootSql($table, (int) $row['id'], array($lootRow),
                    isset($row['name']) ? $row['name'] : $name, false);
            }
        }
        // Contained in / gathered from objects.
        foreach ($this->rows($page, array('contained-in', 'contained-in-object',
                'mined-from', 'gathered-from', 'herbalism', 'mining')) as $row) {
            if (empty($row['id'])) {
                continue;
            }
            $lootRow = $row;
            $lootRow['id'] = $id;
            $sql .= $this->lootSql('gameobject_loot_template', (int) $row['id'],
                array($lootRow), isset($row['name']) ? $row['name'] : $name, false);
        }
        // Sold by NPCs.
        foreach ($this->rows($page, array('sold-by', 'sells')) as $row) {
            if (empty($row['id'])) {
                continue;
            }
            $sql .= $this->vendorSql((int) $row['id'], array($row), $id,
                isset($row['name']) ? $row['name'] : $name);
        }
        $questRewards = $this->rows($page, array('reward-from-q', 'reward-from-quest', 'quest-reward'));
        if ($questRewards) {
            $sql .= '-- Reward from quests: ' . implode(', ', $this->rowIds($questRewards))
                . " (quest_template rewards are not changed automatically).\n";
        }
        return $sql === '' ? "-- No SQL rows found for this item.\n" : $sql;
    }

    private function objectSql($id, $page, $name)
    {
        $lootEntry = $this->options['lootEntry'] ? (int) $this->options['lootEntry'] : $id;
        $sql = '-- Loot rows use Entry = object entry. If gameobject_template.data1'
            . ' differs, re-run with --loot-entry=<data1>.' . "\n";
        $sql .= $this->lootSql('gameobject_loot_template', $lootEntry,
            $this->rowsMerged($page, array('contains', 'herbalism', 'mining')), $name, true);
        $sql .= $this->questRelationSql('gameobject_queststarter', $id,
            $this->rowIds($this->rows($page, array('starts'))));
        $sql .= $this->questRelationSql('gameobject_questender', $id,
            $this->rowIds($this->rows($page, array('ends'))));
        return $sql;
    }

    private function questSql($id, $page, $name)
    {
        $sql = '';
        foreach (array('starts' => 'starter', 'ends' => 'ender') as $lvId => $kind) {
            foreach ($this->rows($page, array($lvId)) as $row) {
                if (empty($row['id'])) {
                    continue;
                }
                $template = isset($page['listviews'][$lvId]['template'])
                    ? $page['listviews'][$lvId]['template'] : null;
                if ($template === 'object') {
                    $table = 'gameobject_quest' . $kind;
                } elseif ($template === 'item') {
                    $sql .= '-- Quest ' . $kind . ' item ' . (int) $row['id']
                        . " (no item_queststarter table in AzerothCore; not generated).\n";
                    continue;
                } else {
                    $table = 'creature_quest' . $kind;
                }
                $sql .= $this->questRelationSql($table, (int) $row['id'], array($id));
            }
        }
        return $sql === '' ? "-- No starter/ender rows found for this quest.\n" : $sql;
    }

    private function itemSetSql($id, $page, $name)
    {
        $pieces = $this->rowIds($this->rows($page, array('pieces', 'items', 'item-set-pieces')));
        if (!$pieces) {
            // Fall back to item links on the page, in page order.
            $pieces = $page['itemLinks'];
        }
        $bonusLines = array();
        foreach ($page['bonuses'] as $bonus) {
            $bonusLines[] = $bonus['pieces'] . ' pieces: ' . $bonus['text'];
        }
        $localeColumn = $this->options['locale'] === 'ru' ? 'name_ru' : 'name_en';
        $sql = "-- Item set data for this site's wowhead database (not acore_world).\n"
            . "CREATE TABLE IF NOT EXISTS `wowhead_itemset` (\n"
            . "  `id` int unsigned NOT NULL,\n"
            . "  `name_en` varchar(255) DEFAULT NULL,\n"
            . "  `name_ru` varchar(255) DEFAULT NULL,\n"
            . "  `pieces` text,\n"
            . "  `bonuses` text,\n"
            . "  PRIMARY KEY (`id`)\n"
            . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;\n"
            . 'INSERT INTO `wowhead_itemset` (`id`, `' . $localeColumn . '`, `pieces`, `bonuses`) VALUES ('
            . $id . ', ' . self::sqlString($name) . ', '
            . self::sqlString(implode(',', $pieces)) . ', '
            . self::sqlString(implode("\n", $bonusLines)) . ")\n"
            . 'ON DUPLICATE KEY UPDATE `' . $localeColumn . '` = VALUES(`' . $localeColumn
            . '`), `pieces` = VALUES(`pieces`), `bonuses` = VALUES(`bonuses`);' . "\n";
        if (!$pieces) {
            $this->warnings[] = 'item-set ' . $id . ': no piece item IDs found on the page.';
        }
        if (!$bonusLines) {
            $this->warnings[] = 'item-set ' . $id . ': no set bonus text found on the page.';
        }
        return $sql;
    }

    private function rows($page, $lvIds)
    {
        foreach ($lvIds as $lvId) {
            if (!empty($page['listviews'][$lvId]['data'])) {
                return $page['listviews'][$lvId]['data'];
            }
        }
        return array();
    }

    private function rowsMerged($page, $lvIds)
    {
        $rows = array();
        foreach ($lvIds as $lvId) {
            if (!empty($page['listviews'][$lvId]['data'])) {
                $rows = array_merge($rows, $page['listviews'][$lvId]['data']);
            }
        }
        return $rows;
    }

    private function rowIds($rows)
    {
        $ids = array();
        foreach ($rows as $row) {
            if (!empty($row['id'])) {
                $ids[] = (int) $row['id'];
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Loot rows for one Entry. $rows are Wowhead item rows (id = item).
     * AzerothCore columns verified against azerothcore-wotlk SQL:
     * Entry, Item, Reference, Chance, QuestRequired, LootMode,
     * GroupId, MinCount, MaxCount, Comment.
     */
    private function lootSql($table, $entry, $rows, $ownerName, $wholeTable)
    {
        $values = array();
        $itemIds = array();
        foreach ($rows as $row) {
            if (empty($row['id'])) {
                continue;
            }
            foreach ($this->lootChances($row) as $chance) {
                $itemId = (int) $row['id'];
                $itemIds[] = $itemId;
                $stack = isset($row['stack']) && is_array($row['stack']) ? $row['stack'] : array(1, 1);
                $min = isset($stack[0]) ? max(1, (int) $stack[0]) : 1;
                $max = isset($stack[1]) ? max($min, (int) $stack[1]) : $min;
                $questRequired = (!empty($row['classs']) && (int) $row['classs'] === 12)
                    || !empty($row['questRequired']) ? 1 : 0;
                $itemName = isset($row['name']) ? $row['name'] : 'Item ' . $itemId;
                $comment = self::commentText($ownerName . ' - ' . $itemName);
                $key = $itemId . ':' . $chance['lootMode'];
                // Keep the highest chance if the page repeats an item.
                if (!isset($values[$key]) || $chance['percent'] > $values[$key]['percent']) {
                    $values[$key] = array(
                        'percent' => $chance['percent'],
                        'sql' => '(' . $entry . ', ' . $itemId . ', 0, '
                            . self::formatChance($chance['percent']) . ', ' . $questRequired
                            . ', ' . $chance['lootMode'] . ', 0, ' . $min . ', ' . $max
                            . ', ' . self::sqlString($comment) . ')',
                    );
                }
            }
        }
        if (!$values) {
            return '';
        }
        $sql = '';
        if ($wholeTable && $this->options['replaceLoot']) {
            $sql .= '-- --replace-loot: the whole loot table for Entry ' . $entry
                . " is deleted first.\n"
                . 'DELETE FROM `' . $table . '` WHERE `Entry` = ' . $entry . ";\n";
        } else {
            $sql .= 'DELETE FROM `' . $table . '` WHERE `Entry` = ' . $entry
                . ' AND `Item` IN (' . implode(', ', array_unique($itemIds)) . ");\n";
        }
        $sql .= 'INSERT INTO `' . $table
            . '` (`Entry`, `Item`, `Reference`, `Chance`, `QuestRequired`, `LootMode`,'
            . ' `GroupId`, `MinCount`, `MaxCount`, `Comment`) VALUES' . "\n"
            . implode(",\n", array_map(function ($v) { return $v['sql']; }, $values)) . ";\n";
        return $sql;
    }

    /**
     * Drop chances from a Wowhead loot row. Returns a list of
     * array('percent' => float, 'lootMode' => int).
     */
    private function lootChances($row)
    {
        $defaultMode = max(1, (int) $this->options['lootMode']);
        if (isset($row['percent']) && is_numeric($row['percent'])) {
            return array(array('percent' => (float) $row['percent'], 'lootMode' => $defaultMode));
        }
        if (isset($row['count'], $row['outof']) && (float) $row['outof'] > 0) {
            return array(array(
                'percent' => (float) $row['count'] * 100.0 / (float) $row['outof'],
                'lootMode' => $defaultMode,
            ));
        }
        if (!empty($row['modes']) && is_array($row['modes'])) {
            $modes = $row['modes'];
            if (!$this->options['splitModes']) {
                $pick = null;
                if (isset($modes['mode']) && isset($modes[$modes['mode']])) {
                    $pick = $modes[$modes['mode']];
                } else {
                    foreach ($modes as $modeData) {
                        if (is_array($modeData) && isset($modeData['count'], $modeData['outof'])) {
                            $pick = $modeData;
                            break;
                        }
                    }
                }
                if ($pick && (float) $pick['outof'] > 0) {
                    return array(array(
                        'percent' => (float) $pick['count'] * 100.0 / (float) $pick['outof'],
                        'lootMode' => $defaultMode,
                    ));
                }
            } else {
                $out = array();
                foreach ($modes as $modeKey => $modeData) {
                    if (!is_array($modeData) || !isset($modeData['count'], $modeData['outof'])
                        || (float) $modeData['outof'] <= 0) {
                        continue;
                    }
                    $mode = (int) $modeKey;
                    if (!in_array($mode, array(1, 2, 4, 8, 16, 32), true)) {
                        $this->warnings[] = 'Unknown Wowhead loot mode ' . $modeKey
                            . ' mapped to LootMode ' . $defaultMode . '.';
                        $mode = $defaultMode;
                    }
                    $out[] = array(
                        'percent' => (float) $modeData['count'] * 100.0 / (float) $modeData['outof'],
                        'lootMode' => $mode,
                    );
                }
                if ($out) {
                    return $out;
                }
            }
        }
        // Listed as a drop but with no usable count: Chance 0 in
        // AzerothCore means "quest/group chance", so warn loudly.
        $this->warnings[] = 'Loot item ' . (isset($row['id']) ? $row['id'] : '?')
            . ' has no count/outof on Wowhead; generated with Chance 0 - check it.';
        return array(array('percent' => 0.0, 'lootMode' => $defaultMode));
    }

    private static function formatChance($percent)
    {
        $percent = max(0.0, min(100.0, (float) $percent));
        $text = rtrim(rtrim(sprintf('%.4F', $percent), '0'), '.');
        return $text === '' || $text === '-0' ? '0' : $text;
    }

    /**
     * npc_vendor rows. With $onlyItem set, $rows are NPC rows from an
     * item page; otherwise they are item rows from an NPC page.
     * Columns: entry, slot, item, maxcount, incrtime, ExtendedCost.
     */
    private function vendorSql($npcEntry, $rows, $onlyItem, $ownerName)
    {
        $values = array();
        $pairs = array();
        foreach ($rows as $row) {
            $itemId = $onlyItem ? (int) $onlyItem : (isset($row['id']) ? (int) $row['id'] : 0);
            if (!$itemId) {
                continue;
            }
            if (self::hasExtendedCost($row)) {
                $this->warnings[] = 'Vendor item ' . $itemId . ' on NPC ' . $npcEntry
                    . ' costs items/currency on Wowhead; skipped because the'
                    . ' ExtendedCost id cannot be derived from the page.';
                continue;
            }
            $avail = isset($row['avail']) ? (int) $row['avail'] : -1;
            $maxCount = $avail > 0 ? $avail : 0;
            $incrTime = $avail > 0 ? 3600 : 0;
            $pairs[] = $itemId;
            $values[] = '(' . $npcEntry . ', 0, ' . $itemId . ', ' . $maxCount
                . ', ' . $incrTime . ', 0)';
        }
        if (!$values) {
            return '';
        }
        return 'DELETE FROM `npc_vendor` WHERE `entry` = ' . $npcEntry
            . ' AND `item` IN (' . implode(', ', array_unique($pairs)) . ')'
            . " AND `ExtendedCost` = 0;\n"
            . 'INSERT INTO `npc_vendor` (`entry`, `slot`, `item`, `maxcount`,'
            . ' `incrtime`, `ExtendedCost`) VALUES' . "\n"
            . implode(",\n", $values) . ";\n";
    }

    private static function hasExtendedCost($row)
    {
        if (!isset($row['cost']) || !is_array($row['cost'])) {
            return false;
        }
        // Wowhead cost shape: [money, [[currencyId, count], ...],
        // [[itemId, count], ...]] - anything beyond money needs an
        // ItemExtendedCost id this page does not give.
        foreach (array(1, 2) as $index) {
            if (!empty($row['cost'][$index]) && is_array($row['cost'][$index])) {
                return true;
            }
        }
        return false;
    }

    private function questRelationSql($table, $id, $questIds)
    {
        $questIds = array_values(array_unique(array_filter(array_map('intval', $questIds))));
        if (!$questIds) {
            return '';
        }
        $values = array();
        foreach ($questIds as $questId) {
            $values[] = '(' . $id . ', ' . $questId . ')';
        }
        return 'DELETE FROM `' . $table . '` WHERE `id` = ' . $id
            . ' AND `quest` IN (' . implode(', ', $questIds) . ");\n"
            . 'INSERT INTO `' . $table . '` (`id`, `quest`) VALUES' . "\n"
            . implode(",\n", $values) . ";\n";
    }

    private function trainerSql($trainerId, $rows, $ownerName)
    {
        $values = array();
        $spellIds = array();
        foreach ($rows as $row) {
            if (empty($row['id'])) {
                continue;
            }
            $spellId = (int) $row['id'];
            $spellIds[] = $spellId;
            $cost = isset($row['trainingcost']) ? (int) $row['trainingcost'] : 0;
            $reqSkill = isset($row['skill'][0]) && !empty($row['learnedat'])
                ? (int) $row['skill'][0] : 0;
            $reqRank = isset($row['learnedat']) ? (int) $row['learnedat'] : 0;
            $reqLevel = isset($row['level']) ? (int) $row['level'] : 0;
            $values[] = '(' . $trainerId . ', ' . $spellId . ', ' . $cost . ', '
                . $reqSkill . ', ' . $reqRank . ', 0, 0, 0, ' . $reqLevel . ')';
        }
        if (!$values) {
            return '';
        }
        return '-- Trainer rows for ' . self::commentText($ownerName)
            . ' (TrainerId ' . $trainerId . " from --trainer-id).\n"
            . 'DELETE FROM `trainer_spell` WHERE `TrainerId` = ' . $trainerId
            . ' AND `SpellId` IN (' . implode(', ', array_unique($spellIds)) . ");\n"
            . 'INSERT INTO `trainer_spell` (`TrainerId`, `SpellId`, `MoneyCost`,'
            . ' `ReqSkillLine`, `ReqSkillRank`, `ReqAbility1`, `ReqAbility2`,'
            . ' `ReqAbility3`, `ReqLevel`) VALUES' . "\n"
            . implode(",\n", $values) . ";\n";
    }

    private function downloadScreenshot($id, $page)
    {
        if (!$page['screenshots']) {
            $this->warnings[] = 'npc ' . $id . ': no screenshot on the Wowhead page.';
            return;
        }
        $dir = $this->options['screenshotsDir'];
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $url = $page['screenshots'][0];
        try {
            $binary = $this->fetch($url);
        } catch (Exception $e) {
            $this->warnings[] = 'npc ' . $id . ': screenshot download failed: ' . $e->getMessage();
            return;
        }
        $ext = null;
        if (substr($binary, 0, 3) === "\xFF\xD8\xFF") {
            $ext = 'jpg';
        } elseif (substr($binary, 0, 8) === "\x89PNG\r\n\x1A\n") {
            $ext = 'png';
        } elseif (substr($binary, 0, 6) === 'GIF87a' || substr($binary, 0, 6) === 'GIF89a') {
            $ext = 'gif';
        }
        if (!$ext) {
            $this->warnings[] = 'npc ' . $id . ': screenshot URL did not return an image.';
            return;
        }
        $path = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $id . '.' . $ext;
        file_put_contents($path, $binary);
        echo 'Saved screenshot ' . $path . "\n";
    }

    public static function sqlString($value)
    {
        $value = str_replace(
            array("\\", "\0", "\n", "\r", "'", '"', "\032"),
            array("\\\\", "\\0", "\\n", "\\r", "\\'", '\\"', "\\Z"),
            (string) $value);
        return "'" . $value . "'";
    }

    private static function commentText($value)
    {
        return trim(preg_replace('/\s+/', ' ', str_replace(array("\r", "\n"), ' ', (string) $value)));
    }
}

/* ---------------- command line ---------------- */

function wowheadParserHelp()
{
    echo <<<HELP
WowheadParser for WotLK / AzerothCore

Reads Wowhead Wrath of the Lich King pages and writes reviewable SQL.
It never connects to a database.

Usage:
  php WowheadParser.php <type> <id[,id...]|from-to> [options]

Types:
  npc        Drops, skinning, pickpocketing, vendor items, quest
             starter/ender, trainer spells (with --trainer-id)
  item       Dropped/skinned/pickpocketed by, contained in, sold by
  object     Contains/herbalism/mining loot, quest starter/ender
  quest      Starter/ender NPCs and objects
  item-set   Set name, pieces and bonuses for the wowhead database

Examples:
  php WowheadParser.php npc 36597
  php WowheadParser.php npc 36597,36853 --out=icc.sql
  php WowheadParser.php item 49623
  php WowheadParser.php item-set 884
  php WowheadParser.php npc 17968 --screenshots-dir=../../static/uploads/screenshots/npc

Options:
  --out=FILE            Output SQL file (default: wowhead-wotlk-<type>-<ids>.sql)
  --locale=en|ru        Wowhead locale (default en)
  --delay=MS            Pause between page fetches (default 1500, min 500)
  --timeout=SECONDS     Fetch timeout (default 30)
  --input-dir=DIR       Read saved pages (npc-36597.html) instead of fetching
  --cache-dir=DIR       Cache fetched pages in DIR and reuse them
  --refresh             Ignore the cache and fetch again
  --replace-loot        Delete the whole loot table Entry before inserting
                        (default: only the generated Entry+Item pairs)
  --loot-entry=N        Loot Entry to use (creature lootid / object data1)
  --loot-mode=N         LootMode for generated rows (default 1)
  --split-modes         One loot row per Wowhead difficulty mode
  --trainer-id=N        TrainerId for trainer_spell rows (npc type)
  --template-updates    Also emit an UPDATE for creature_template fields
  --screenshots-dir=DIR Download the first NPC screenshot as <entry>.jpg
  --json=FILE           Also write a JSON summary of what was parsed
  --dry-run             Print the SQL instead of writing a file
  --help                This help

Safety: review the SQL, back up acore_world (or wowhead for
item-set), then import. Loot chances come from Wowhead user data
(count/outof) and can differ from the stock AzerothCore tables.

HELP;
}

function wowheadParserParseArgs($argv)
{
    $options = WowheadParserWotlk::defaultOptions();
    $positional = array();
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--help' || $arg === '-h') {
            wowheadParserHelp();
            exit(0);
        }
        if (strpos($arg, '--') === 0) {
            $parts = explode('=', substr($arg, 2), 2);
            $key = $parts[0];
            $value = isset($parts[1]) ? $parts[1] : true;
            if ($value === true && in_array($key, array('out', 'locale', 'delay',
                    'timeout', 'input-dir', 'cache-dir', 'loot-entry', 'loot-mode',
                    'trainer-id', 'screenshots-dir', 'json'), true)) {
                throw new WowheadParserException('Option --' . $key . ' needs a value, e.g. --' . $key . '=...');
            }
            switch ($key) {
                case 'out': $options['out'] = $value; break;
                case 'locale': $options['locale'] = $value; break;
                case 'delay': $options['delay'] = (int) $value; break;
                case 'timeout': $options['timeout'] = (int) $value; break;
                case 'input-dir': $options['inputDir'] = $value; break;
                case 'cache-dir': $options['cacheDir'] = $value; break;
                case 'refresh': $options['refresh'] = true; break;
                case 'replace-loot': $options['replaceLoot'] = true; break;
                case 'loot-entry': $options['lootEntry'] = (int) $value; break;
                case 'loot-mode': $options['lootMode'] = (int) $value; break;
                case 'split-modes': $options['splitModes'] = true; break;
                case 'trainer-id': $options['trainerId'] = (int) $value; break;
                case 'template-updates': $options['templateUpdates'] = true; break;
                case 'screenshots-dir': $options['screenshotsDir'] = $value; break;
                case 'json': $options['json'] = $value; break;
                case 'dry-run': $options['dryRun'] = true; break;
                default:
                    throw new WowheadParserException('Unknown option --' . $key . ' (see --help)');
            }
        } else {
            $positional[] = $arg;
        }
    }
    if (count($positional) < 2) {
        wowheadParserHelp();
        throw new WowheadParserException('Give a type and at least one ID.');
    }
    $type = strtolower($positional[0]);
    if ($type === 'itemset') {
        $type = 'item-set';
    }
    if (!in_array($type, array('npc', 'item', 'object', 'quest', 'item-set'), true)) {
        throw new WowheadParserException('Unknown type "' . $positional[0]
            . '". Use npc, item, object, quest or item-set.');
    }
    $options['type'] = $type;

    $ids = array();
    foreach (explode(',', $positional[1]) as $part) {
        $part = trim($part);
        if (preg_match('/^(\d+)-(\d+)$/', $part, $m)) {
            $from = (int) $m[1];
            $to = (int) $m[2];
            if ($from < 1 || $to < $from || $to - $from > 499) {
                throw new WowheadParserException('ID range must be ascending and at most 500 IDs.');
            }
            for ($i = $from; $i <= $to; $i++) {
                $ids[] = $i;
            }
        } elseif (preg_match('/^\d+$/', $part) && (int) $part > 0) {
            $ids[] = (int) $part;
        } else {
            throw new WowheadParserException('Bad ID "' . $part . '".');
        }
    }
    $ids = array_values(array_unique($ids));
    if (count($ids) > 500) {
        throw new WowheadParserException('At most 500 IDs per run.');
    }
    if (($options['lootEntry'] || $options['trainerId']) && count($ids) > 1) {
        throw new WowheadParserException('--loot-entry and --trainer-id take a single ID per run.');
    }
    if (!in_array($options['locale'], array('en', 'ru'), true)) {
        throw new WowheadParserException('--locale must be en or ru.');
    }
    $options['ids'] = $ids;
    return $options;
}

if (isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    try {
        $parser = new WowheadParserWotlk(wowheadParserParseArgs($argv));
        $parser->run();
    } catch (Exception $e) {
        fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
        exit(1);
    }
}
