<?php

/**
 * Bundled NPC screenshot endpoint.
 *
 * Serves the screenshots embedded as base64 text in
 * WoW_Screenshots::GetBundledScreenshot() (currently Baltharus the
 * Warborn, 39751). The image files cannot travel through the
 * GitHub ZIP download used to update the site, so the bundled copy
 * is what fills the Quick Facts infobox until a real file is
 * dropped into static/uploads/screenshots/npc/ (a real file wins
 * and this endpoint is then not used for that NPC).
 *
 * Usage: screenshot.php?npc=39751
 */

require_once dirname(__FILE__) . '/includes/classes/class.screenshots.php';

$entry = isset($_GET['npc']) ? (int) $_GET['npc'] : 0;
$bundled = WoW_Screenshots::GetBundledScreenshot($entry);
if(!$bundled) {
    header('HTTP/1.1 404 Not Found');
    header('Content-Type: text/plain');
    echo 'No bundled screenshot for this NPC.';
    exit;
}
$image = base64_decode($bundled['data'], true);
if($image === false) {
    header('HTTP/1.1 500 Internal Server Error');
    exit;
}
header('Content-Type: ' . $bundled['mime']);
header('Content-Length: ' . strlen($image));
header('Cache-Control: public, max-age=604800');
echo $image;
