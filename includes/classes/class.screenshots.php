<?php

/**
 * Local NPC screenshots, shown like the official site: a sticky
 * thumbnail in the Quick Facts infobox ("Screenshots (N)") plus the
 * Screenshots tab in Related, both opening the ScreenshotViewer.
 *
 * The original project never shipped any screenshot data, so
 * lv_screenshots was always empty and every NPC page said
 * "None yet - Submit one!". Screenshots now come from image files
 * dropped into the site folder - no database table needed:
 *
 *   static/uploads/screenshots/npc/<entry>.jpg        one screenshot
 *   static/uploads/screenshots/npc/<entry>-2.jpg      more, in name order
 *   static/uploads/screenshots/npc/<entry>/anything.jpg
 *
 * .jpg, .jpeg, .png and .gif are accepted. The first file found is
 * the sticky infobox image. Difficulty variants of a raid boss
 * (10/25-man, heroic) fall back to the screenshots of their
 * difficulty_entry_* templates, so one image named after the base
 * entry covers every variant - the same fallback the zone lookup
 * uses for spawns.
 */
class WoW_Screenshots {
    public static function GetForNpc($npc) {
        if(!is_array($npc) || empty($npc['entry'])) {
            return array();
        }
        $entries = array((int) $npc['entry']);
        for($i = 1; $i <= 3; ++$i) {
            if(!empty($npc['difficulty_entry_' . $i])) {
                $entries[] = (int) $npc['difficulty_entry_' . $i];
            }
        }
        $dir = WOW_DIRECTORY . DS . 'static' . DS . 'uploads' . DS
            . 'screenshots' . DS . 'npc';
        $files = array();
        $seen = array();
        foreach(array_unique($entries) as $entry) {
            if($entry <= 0) {
                continue;
            }
            // No GLOB_BRACE: it is not reliable on Windows PHP.
            $found = array();
            foreach(array('jpg', 'jpeg', 'png', 'gif') as $ext) {
                $found = array_merge($found,
                    (array) glob($dir . DS . $entry . '.' . $ext),
                    (array) glob($dir . DS . $entry . '-*.' . $ext),
                    (array) glob($dir . DS . $entry . DS . '*.' . $ext),
                    (array) glob($dir . DS . $entry . '.' . strtoupper($ext)),
                    (array) glob($dir . DS . $entry . '-*.' . strtoupper($ext)),
                    (array) glob($dir . DS . $entry . DS . '*.' . strtoupper($ext))
                );
            }
            // The plain <entry>.jpg is the sticky infobox image, so it
            // sorts before <entry>-2.jpg etc. (a plain name sort would
            // put '-' before '.').
            usort($found, function($a, $b) use ($entry) {
                $rank = function($file) use ($entry) {
                    return preg_match('/^' . $entry . '\.[a-z]+$/i', basename($file)) ? 0 : 1;
                };
                $diff = $rank($a) - $rank($b);
                return $diff !== 0 ? $diff : strnatcasecmp($a, $b);
            });
            foreach($found as $file) {
                $real = realpath($file);
                if($real === false || isset($seen[$real]) || !is_file($real)) {
                    continue;
                }
                $seen[$real] = true;
                $files[] = $real;
            }
            // The NPC's own screenshots win; only fall back to a
            // difficulty variant when the entry itself has none.
            if($files) {
                break;
            }
        }
        $screenshots = array();
        foreach($files as $file) {
            $size = @getimagesize($file);
            if(!$size || $size[0] <= 0 || $size[1] <= 0) {
                continue;
            }
            $relative = str_replace(DS, '/', substr($file, strlen(WOW_DIRECTORY) + 1));
            $screenshots[] = array(
                'id' => count($screenshots) + 1,
                'url' => WoW::GetStaticUrl() . substr($relative, strlen('static')),
                'width' => (int) $size[0],
                'height' => (int) $size[1],
                'sticky' => count($screenshots) === 0 ? 1 : 0,
                'date' => (int) @filemtime($file) * 1000,
                'caption' => '',
            );
        }
        return $screenshots;
    }
}
