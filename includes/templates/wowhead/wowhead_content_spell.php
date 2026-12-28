<?php
/**
 * Spell page, official Wowhead style: Quick Facts infobox on the
 * right, spell tooltip box with icon, Spell Details table and
 * Related sections. Data is prepared by WoW_Database::Spell().
 * Falls back to the shared section renderer for "not found".
 */
$section = WoW_Database::GetData();
if(empty($section['spell_page'])) {
    WoW_Template::LoadTemplate('content_database_section');
    return;
}
$spell = $section['spell_page'];
$esc = function($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$iconUrl = !empty($spell['icon'])
    ? WoW::GetIconUrl() . '?size=medium&name=' . urlencode(strtolower($spell['icon']))
    : null;
?>
<table class="infobox">
<tr><th id="infobox-quick-facts">Quick Facts</th></tr>
<tr><td><div class="infobox-spacer"></div><ul>
<li>Spell ID: <?php echo (int) $spell['id']; ?></li>
<?php if(!empty($spell['icon'])) { ?><li>Icon: <?php echo $esc(strtolower($spell['icon'])); ?></li><?php } ?>
<li>School: <?php echo $esc($spell['school']); ?></li>
<?php if($spell['level'] > 0) { ?><li>Level: <?php echo (int) $spell['level']; ?></li><?php } ?>
<?php if(!empty($spell['rank'])) { ?><li><?php echo $esc($spell['rank']); ?></li><?php } ?>
</ul></td></tr>
<tr><th id="infobox-screenshots">Screenshots</th></tr>
<tr><td><div class="infobox-spacer"></div>None yet - Submit one!</td></tr>
<tr><th id="infobox-videos">Videos</th></tr>
<tr><td><div class="infobox-spacer"></div>None yet - Suggest one!</td></tr>
</table>

<div class="text">

<h1><?php echo $esc($spell['name']); ?></h1>

<table class="grid" style="width: auto; min-width: 420px">
<tr><td>
<?php if($iconUrl) { ?>
<img src="<?php echo $esc($iconUrl); ?>" width="36" height="36" alt="" style="float: left; margin-right: 8px" />
<?php } ?>
<b class="q"><?php echo $esc($spell['name']); ?></b>
<?php if(!empty($spell['rank'])) { ?>
<span style="float: right"><?php echo $esc($spell['rank']); ?></span>
<?php } ?>
<?php if($spell['cost'] !== 'None' || !empty($spell['cast']) || !empty($spell['cooldown'])) { ?>
<br />
<?php
$line = array();
if($spell['cost'] !== 'None') { $line[] = $spell['cost']; }
if(!empty($spell['cast'])) { $line[] = $spell['cast']; }
if(!empty($spell['cooldown'])) { $line[] = $spell['cooldown']; }
echo $esc(implode(' - ', $line));
?>
<?php } ?>
<?php if(!empty($spell['description'])) { ?>
<br /><span class="q2"><?php echo nl2br($esc($spell['description'])); ?></span>
<?php } ?>
</td></tr>
</table>
<div class="pad"></div>

<h2>Spell Details</h2>
<table class="grid">
<?php foreach($spell['details'] as $detail) { ?>
<tr>
<td><b><?php echo $esc($detail[0]); ?></b></td>
<td><?php echo $esc($detail[1]); ?></td>
</tr>
<?php } ?>
</table>

<?php if(!empty($spell['related'])) { ?>
<h2>Related</h2>
<?php foreach($spell['related'] as $related) { ?>
<h3><?php echo $esc($related['title']); ?></h3>
<table class="grid">
<tr>
<?php foreach($related['columns'] as $column) { ?>
<th><?php echo $esc($column); ?></th>
<?php } ?>
</tr>
<?php foreach($related['rows'] as $row) { ?>
<tr>
<?php foreach($row as $cell) { ?>
<td><?php
    $text = $esc($cell['text']);
    if(isset($cell['quality']) && $cell['quality'] !== null) {
        $text = '<span class="q' . (int) $cell['quality'] . '">' . $text . '</span>';
    }
    if(!empty($cell['link'])) {
        $text = '<a href="' . $esc($cell['link']) . '">' . $text . '</a>';
    }
    if(!empty($cell['icon'])) {
        $text = '<img src="' . $esc(WoW::GetIconUrl() . '?size=small&name=' . urlencode(strtolower($cell['icon'])))
            . '" width="18" height="18" alt="" style="vertical-align: middle" /> ' . $text;
    }
    echo $text;
?></td>
<?php } ?>
</tr>
<?php } ?>
</table>
<div class="pad"></div>
<?php } ?>
<?php } ?>

</div>
