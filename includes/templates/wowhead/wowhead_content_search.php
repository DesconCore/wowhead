<?php
/**
 * Search results, rendered server-side from the world database.
 * The old template shipped hard-coded sample data ("Initiate ...")
 * from the original Wowhead site and never showed real results
 * beyond items.
 */
$results = WoW_Search::GetResults();
$query = WoW_Template::GetPageData('search_query');

function wowhead_search_section($title, $rows, $page, $extraKey = null) {
    if(empty($rows) || !is_array($rows)) {
        return;
    }
    echo '<h2>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . ' (' . count($rows) . ')</h2>';
    echo '<table class="grid">';
    foreach($rows as $row) {
        $id = isset($row['entry']) ? $row['entry'] : $row['id'];
        echo '<tr><td>';
        if(!empty($row['icon'])) {
            echo '<img src="' . htmlspecialchars(WoW::GetIconUrl() . '?size=small&name=' . urlencode(strtolower($row['icon'])), ENT_QUOTES, 'UTF-8')
                . '" width="18" height="18" alt="" style="vertical-align: middle" /> ';
        }
        $name = htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8');
        if(isset($row['quality'])) {
            $name = '<span class="q' . (int) $row['quality'] . '">' . $name . '</span>';
        }
        echo '<a href="' . WoW::GetWoWPath() . '/' . $page . '=' . (int) $id . '">' . $name . '</a>';
        echo '</td>';
        if($extraKey !== null) {
            echo '<td>' . htmlspecialchars(isset($row[$extraKey]) ? (string) $row[$extraKey] : '', ENT_QUOTES, 'UTF-8') . '</td>';
        }
        echo '</tr>';
    }
    echo '</table><div class="pad"></div>';
}
?>
<div class="text">
<h1><?php echo WoW_Locale::GetString('template_search_header'); ?> <i><?php echo htmlspecialchars($query, ENT_QUOTES, 'UTF-8'); ?></i></h1>

<?php
wowhead_search_section('Items', isset($results['items']) ? $results['items'] : array(), 'item', 'level');
wowhead_search_section('NPCs', isset($results['npcs']) ? $results['npcs'] : array(), 'npc', 'maxlevel');
wowhead_search_section('Quests', isset($results['quests']) ? $results['quests'] : array(), 'quest', 'level');
wowhead_search_section('Objects', isset($results['objects']) ? $results['objects'] : array(), 'object');
wowhead_search_section('Spells', isset($results['spells']) ? $results['spells'] : array(), 'spell', 'level');
wowhead_search_section('Skills', isset($results['skills']) ? $results['skills'] : array(), 'skill');
wowhead_search_section('Zones', isset($results['zones']) ? $results['zones'] : array(), 'zone');

$found = 0;
foreach(array('items', 'npcs', 'quests', 'objects', 'spells', 'skills', 'zones') as $key) {
    if(!empty($results[$key]) && is_array($results[$key])) {
        $found += count($results[$key]);
    }
}
if($found === 0) {
    echo '<p>No results found.</p>';
}
?>
</div>
