# NPC screenshots

Drop image files in this folder and they appear on the NPC page,
like the official site: a thumbnail in the Quick Facts infobox
under "Screenshots (N)", plus the Screenshots tab in Related.
Clicking either opens the full-size viewer.

Name the file after the NPC entry id:

- `39751.jpg` - one screenshot for NPC 39751 (Baltharus the Warborn,
  included as the first example)
- `39751-2.jpg`, `39751-3.jpg` - more screenshots, shown in name order
- `39751/anything.jpg` - or a folder per NPC

`.jpg`, `.jpeg`, `.png` and `.gif` are accepted. The first file
found is the infobox (sticky) image. Difficulty variants of a raid
boss fall back to their `difficulty_entry_*` templates, so one image
named after the base entry covers the 10/25-man and heroic pages too.

No database table and no restart needed - just add the file and
refresh the NPC page.
