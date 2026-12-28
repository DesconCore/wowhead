<?php
/**
 * Offline tests for WowheadParser, using saved HTML fixtures.
 * Run: php tests/run-tests.php
 */

require dirname(__DIR__) . '/WowheadParser.php';

$failures = 0;
function check($label, $condition)
{
    global $failures;
    echo ($condition ? 'OK   ' : 'FAIL ') . $label . "\n";
    if (!$condition) {
        $failures++;
    }
}
function contains($haystack, $needle)
{
    return strpos($haystack, $needle) !== false;
}

$fixtures = __DIR__ . '/fixtures';

$options = WowheadParserWotlk::defaultOptions();
$options['trainerId'] = 999;
$options['templateUpdates'] = true;
$parser = new WowheadParserWotlk($options);

$html = file_get_contents($fixtures . '/npc-36597.html');
$page = $parser->parsePage('npc', 36597, $html);
check('npc name parsed', $page['name'] === 'The Lich King');
check('drops listview parsed', isset($page['listviews']['drops'])
    && count($page['listviews']['drops']['data']) === 3);
check('sells listview parsed (classic shape)', isset($page['listviews']['sells'])
    && count($page['listviews']['sells']['data']) === 2);
check('screenshot thumb upgraded to full', count($page['screenshots']) === 1
    && contains($page['screenshots'][0], '/uploads/screenshots/123456-'));

$sql = $parser->buildSql('npc', 36597, $page);
check('loot chance from count/outof', contains($sql, '(36597, 50730, 0, 1.2, 0, 1, 0, 1, 1,'));
check('loot chance from modes', contains($sql, '(36597, 49623, 0, 0, 0, 1, 0, 1, 1,'));
check('quest item flagged QuestRequired', contains($sql, '(36597, 24597, 0, 100, 1, 1, 0, 1, 1,'));
check('safe delete only generated pairs', contains($sql,
    'DELETE FROM `creature_loot_template` WHERE `Entry` = 36597 AND `Item` IN (50730, 49623, 24597);'));
check('vendor money row generated', contains($sql, '(36597, 0, 3775, 0, 0, 0)'));
check('vendor extended-cost row skipped', !contains($sql, '(36597, 0, 40752,'));
check('quest starter generated', contains($sql,
    'INSERT INTO `creature_queststarter` (`id`, `quest`)'));
check('quest ender generated', contains($sql, '(36597, 24748)'));
check('trainer row uses TrainerId', contains($sql, '(999, 750, 10000, 293, 1, 0, 0, 0, 40)'));
check('boss template update', contains($sql, '`minlevel` = 83')
    && contains($sql, '`rank` = 3'));

$html = file_get_contents($fixtures . '/item-49623.html');
$page = $parser->parsePage('item', 49623, $html);
$sql = $parser->buildSql('item', 49623, $page);
check('item dropped-by loot row', contains($sql, '(36597, 49623, 0, 5, 0, 1, 0, 1, 1,'));
check('item sold-by vendor row', contains($sql, '(35494, 0, 49623, 0, 0, 0)'));

$html = file_get_contents($fixtures . '/item-set-884.html');
$page = $parser->parsePage('item-set', 884, $html);
$sql = $parser->buildSql('item-set', 884, $page);
check('item set table created', contains($sql, 'CREATE TABLE IF NOT EXISTS `wowhead_itemset`'));
check('item set pieces from links', contains($sql, "'11111,22222'"));
check('item set bonus parsed', contains($sql, '2 pieces: Increases attack power by 10.'));

check('sql string escaping', WowheadParserWotlk::sqlString("Invincible's")
    === "'Invincible\\'s'");
check('url is wotlk section', $parser->pageUrl('npc', 36597)
    === 'https://www.wowhead.com/wotlk/npc=36597');
check('item-set url uses hyphen', $parser->pageUrl('item-set', 884)
    === 'https://www.wowhead.com/wotlk/item-set=884');

echo $failures === 0 ? "\nAll tests passed.\n" : "\n" . $failures . " test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
