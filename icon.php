<?php

/**
 * Item/spell/achievement icon endpoint.
 *
 * The original icons.7z download is dead and the icon files are not in
 * this repository, so every icon used to 404 (empty black boxes in the
 * item list). This endpoint serves, in order:
 *
 *   1. static/images/wow/icons/<size>/<name>.* when the files exist
 *      locally (the original layout, if they are ever restored);
 *   2. the sibling Armory install's wow-icons/_images/<size>/ files
 *      (WoWConfig::$ArmoryIconsPath, default ../Armory/wow-icons/_images),
 *      which already carries every 3.3.5 icon;
 *   3. a placeholder, so a missing icon never breaks the page layout.
 *
 * Usage: icon.php?size=medium&name=inv_misc_bag_01
 */

$size = isset($_GET['size']) ? strtolower($_GET['size']) : 'medium';
$name = isset($_GET['name']) ? strtolower($_GET['name']) : '';
$name = preg_replace('/\.(gif|jpg|jpeg|png)$/', '', $name);

$sizes = array(
    // size    => array(local folder, Armory folder)
    'tiny'     => array('tiny', '21x21'),
    'small'    => array('small', '21x21'),
    'medium'   => array('medium', '43x43'),
    'large'    => array('large', '64x64'),
    'blizzard' => array('blizzard', '64x64'),
);
if(!isset($sizes[$size])) {
    $size = 'medium';
}

// Icon names are plain identifiers; anything else is the placeholder.
if(!preg_match('/^[a-z0-9][a-z0-9_\-]*$/', $name)) {
    wowhead_icon_placeholder();
}

$root = dirname(__FILE__);

// 1. Local icons, original layout.
$file = wowhead_icon_find($root . '/static/images/wow/icons/' . $sizes[$size][0], $name);
if($file !== null) {
    wowhead_icon_send($file);
}

// 2. Sibling Armory icons.
$configFile = $root . '/includes/configs/WoWConfig.php';
if(is_file($configFile)) {
    include_once $configFile;
}
$candidates = array();
if(class_exists('WoWConfig') && property_exists('WoWConfig', 'ArmoryIconsPath')
    && is_string(WoWConfig::$ArmoryIconsPath) && WoWConfig::$ArmoryIconsPath !== '') {
    $candidates[] = WoWConfig::$ArmoryIconsPath;
}
$candidates[] = '../Armory/wow-icons/_images';
$candidates[] = '../armory/wow-icons/_images';
$candidates[] = '../WoW-Armory/wow-icons/_images';

foreach($candidates as $candidate) {
    $dir = $candidate;
    if($dir[0] !== '/' && !preg_match('/^[a-zA-Z]:[\\\\\/]/', $dir)) {
        $dir = $root . '/' . $dir;
    }
    $file = wowhead_icon_find($dir . '/' . $sizes[$size][1], $name);
    if($file !== null) {
        wowhead_icon_send($file);
    }
}

// 3. Nothing found: placeholder instead of a broken image.
wowhead_icon_placeholder();

/**
 * Find <name>.(png|jpg|gif) in a folder, case-insensitively.
 * Armory files are mixed case (INV_Misc_Bag_01.png) while the site
 * asks for lower case (inv_misc_bag_01), which only matches by luck
 * on Windows.
 */
function wowhead_icon_find($dir, $name) {
    if(!is_dir($dir)) {
        return null;
    }
    foreach(array('png', 'jpg', 'gif') as $ext) {
        $path = $dir . '/' . $name . '.' . $ext;
        if(is_file($path)) {
            return $path;
        }
    }
    $entries = scandir($dir);
    if($entries === false) {
        return null;
    }
    foreach($entries as $entry) {
        if(strtolower(pathinfo($entry, PATHINFO_FILENAME)) === $name
            && in_array(strtolower(pathinfo($entry, PATHINFO_EXTENSION)), array('png', 'jpg', 'jpeg', 'gif'), true)) {
            return $dir . '/' . $entry;
        }
    }
    return null;
}

function wowhead_icon_send($file) {
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $types = array(
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
    );
    header('Content-Type: ' . (isset($types[$ext]) ? $types[$ext] : 'application/octet-stream'));
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: public, max-age=604800');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', filemtime($file)) . ' GMT');
    readfile($file);
    exit;
}

function wowhead_icon_placeholder() {
    header('Content-Type: image/svg+xml');
    header('Cache-Control: public, max-age=86400');
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64">'
        . '<rect width="64" height="64" fill="#1a1a1a"/>'
        . '<text x="32" y="44" font-family="sans-serif" font-size="36" fill="#888" text-anchor="middle">?</text>'
        . '</svg>';
    exit;
}
