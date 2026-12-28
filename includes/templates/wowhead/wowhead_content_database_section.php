<?php
/**
 * Shared server-side renderer for the database sections built by
 * WoW_Database (item sets, classes, races, currencies, factions,
 * hunter pets, objects, skills, spells, titles, events, zones).
 */
$section = WoW_Database::GetData();

function wowhead_section_cell($cell) {
    $text = htmlspecialchars((string) $cell['text'], ENT_QUOTES, 'UTF-8');
    if(isset($cell['quality']) && $cell['quality'] !== null) {
        $text = '<span class="q' . (int) $cell['quality'] . '">' . $text . '</span>';
    }
    if(!empty($cell['link'])) {
        $text = '<a href="' . htmlspecialchars($cell['link'], ENT_QUOTES, 'UTF-8') . '">' . $text . '</a>';
    }
    if(!empty($cell['icon'])) {
        $icon = '<img src="' . htmlspecialchars(WoW::GetIconUrl() . '?size=small&name=' . urlencode(strtolower($cell['icon'])), ENT_QUOTES, 'UTF-8')
            . '" width="18" height="18" alt="" style="vertical-align: middle" /> ';
        $text = $icon . $text;
    }
    return $text;
}
?>
<div class="text">

<h1><?php echo htmlspecialchars(isset($section['title']) ? $section['title'] : '', ENT_QUOTES, 'UTF-8'); ?></h1>

<?php if(!empty($section['note'])) { ?>
<p><?php echo htmlspecialchars($section['note'], ENT_QUOTES, 'UTF-8'); ?></p>
<?php } ?>

<?php if(!empty($section['info'])) { ?>
<table class="grid">
<?php foreach($section['info'] as $info) { ?>
<tr>
<td><b><?php echo htmlspecialchars($info[0], ENT_QUOTES, 'UTF-8'); ?></b></td>
<td><?php
    if(isset($info[2]) && $info[2]) {
        echo '<a href="' . htmlspecialchars($info[2], ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars((string) $info[1], ENT_QUOTES, 'UTF-8') . '</a>';
    } else {
        echo htmlspecialchars((string) $info[1], ENT_QUOTES, 'UTF-8');
    }
?></td>
</tr>
<?php } ?>
</table>
<div class="pad"></div>
<?php } ?>

<?php if(!empty($section['related_title'])) { ?>
<h2><?php echo htmlspecialchars($section['related_title'], ENT_QUOTES, 'UTF-8'); ?></h2>
<?php } ?>

<?php if(!empty($section['rows'])) { ?>
<table class="grid">
<tr>
<?php foreach($section['columns'] as $column) { ?>
<th><?php echo htmlspecialchars($column, ENT_QUOTES, 'UTF-8'); ?></th>
<?php } ?>
</tr>
<?php foreach($section['rows'] as $row) { ?>
<tr>
<?php foreach($row as $cell) { ?>
<td><?php echo wowhead_section_cell($cell); ?></td>
<?php } ?>
</tr>
<?php } ?>
</table>
<?php } elseif(empty($section['info'])) { ?>
<p>No results found.</p>
<?php } ?>

</div>
