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
 * the sticky infobox image.
 *
 * Difficulty variants and script-summoned clones share the base
 * NPC's screenshots: the whole difficulty_entry_* family is searched
 * (transitively - Baltharus is 39751 -> 39920 -> 39922), then
 * same-name templates (the Baltharus clone 39899 is not linked by
 * difficulty_entry_* at all).
 *
 * Screenshots are also bundled in this file as base64 text
 * (Baltharus the Warborn 39751, Archimonde 17968) and served by screenshot.php.
 * The image file itself cannot travel through the GitHub ZIP
 * download the site is updated with (binary uploads are refused),
 * so without the bundled copy the infobox stayed on "None yet"
 * even though the screenshot system was installed. A real file in
 * the folder above always wins over the bundled copy.
 */
class WoW_Screenshots {
    public static function GetForNpc($npc) {
        if(!is_array($npc) || empty($npc['entry'])) {
            return array();
        }
        $entries = self::RelatedEntries($npc);
        $dir = WOW_DIRECTORY . DS . 'static' . DS . 'uploads' . DS
            . 'screenshots' . DS . 'npc';
        $files = array();
        foreach($entries as $entry) {
            $files = self::FindFiles($dir, $entry);
            // The NPC's own screenshots win; only fall back to a
            // related entry when this one has none.
            if($files) {
                break;
            }
        }
        if(!$files) {
            // No file anywhere: a bundled screenshot (served as text
            // through screenshot.php) still fills the infobox.
            foreach($entries as $entry) {
                $bundled = self::GetBundledScreenshot($entry);
                if($bundled) {
                    return array(array(
                        'id' => 1,
                        'url' => 'screenshot.php?npc=' . $entry,
                        'width' => $bundled['width'],
                        'height' => $bundled['height'],
                        'sticky' => 1,
                        'date' => 0,
                        'caption' => '',
                    ));
                }
            }
            return array();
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

    /**
     * Own entry first, then the whole difficulty family, then
     * same-name templates (clones), de-duplicated.
     */
    private static function RelatedEntries($npc) {
        $entries = array((int) $npc['entry']);
        for($i = 1; $i <= 3; ++$i) {
            if(!empty($npc['difficulty_entry_' . $i])) {
                $entries[] = (int) $npc['difficulty_entry_' . $i];
            }
        }
        if(class_exists('WoW_Utils') && method_exists('WoW_Utils', 'GetDifficultyFamily')) {
            $family = WoW_Utils::GetDifficultyFamily((int) $npc['entry']);
            sort($family);
            $entries = array_merge($entries, $family);
        }
        if(!empty($npc['name']) && class_exists('DB')) {
            $base = preg_replace('/\s*\(\d+\)\s*$/', '', (string) $npc['name']);
            $names = array($base, $base . ' (1)', $base . ' (2)', $base . ' (3)');
            $rows = DB::World()->select(
                "SELECT `entry` FROM `creature_template` WHERE `name` IN (%s) ORDER BY `entry` ASC",
                $names);
            if(is_array($rows)) {
                foreach($rows as $row) {
                    $entries[] = (int) $row['entry'];
                }
            }
        }
        $related = array();
        foreach($entries as $entry) {
            if($entry > 0 && !in_array($entry, $related, true)) {
                $related[] = $entry;
            }
        }
        return $related;
    }

    private static function FindFiles($dir, $entry) {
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
        $files = array();
        $seen = array();
        foreach($found as $file) {
            $real = realpath($file);
            if($real === false || isset($seen[$real]) || !is_file($real)) {
                continue;
            }
            $seen[$real] = true;
            $files[] = $real;
        }
        return $files;
    }

    /**
     * Screenshots bundled as base64 text, keyed by creature entry.
     * Served by screenshot.php?npc=<entry>. Keep these small
     * (infobox-sized); real files in static/uploads/screenshots/npc/
     * override them.
     */
    public static function GetBundledScreenshot($entry) {
        $bundled = array(
            // Archimonde (Hyjal Summit), 192x288.
            17968 => array(
                'width' => 192,
                'height' => 288,
                'mime' => 'image/jpeg',
                'data' => ''
                . '/9j/4AAQSkZJRgABAQAAAQABAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcg'
                . 'SlBFRyB2NjIpLCBxdWFsaXR5ID0gOTUK/9sAQwAGBAQFBAQGBQUFBgYGBwkOCQkICAkSDQ0KDhUS'
                . 'FhYVEhQUFxohHBcYHxkUFB0nHR8iIyUlJRYcKSwoJCshJCUk/9sAQwEGBgYJCAkRCQkRJBgUGCQk'
                . 'JCQkJCQkJCQkJCQkJCQkJCQkJCQkJCQkJCQkJCQkJCQkJCQkJCQkJCQkJCQkJCQk/8AAEQgBIADA'
                . 'AwEiAAIRAQMRAf/EABwAAAIDAQEBAQAAAAAAAAAAAAQFAgMGAQcACP/EAD4QAAIBAwMBBwIDBQgB'
                . 'BAMAAAECAwAEEQUSITEGEyJBUWFxFDJCgZFSobHB0QcVFiNicuHwMyRDRFNUY8L/xAAbAQABBQEB'
                . 'AAAAAAAAAAAAAAADAAECBAUGB//EAC4RAAICAQQBBAECBQUAAAAAAAECAAMRBBIhMUEFEyJRYRRC'
                . 'MpGhscFScYHR8P/aAAwDAQACEQMRAD8A/PjK6LmQoT6EdKKsLm1JVZ43LEYMhzihi7IxG2MlvMeV'
                . 'Xy42EZAwRjjrVR13DEb8maGb6KKzjMHiVCCAOFJ9fc1RJC+2e5mQELyVJx5cD9a4il7SCEkFgdze'
                . 'woTUrl7hZX52tKMDP7I/5rPRPlIb/liUG1ZNzOoDPFnkdD61bbWoM6xd02Rgtk9a+cy3MXfbcgKF'
                . '59uT+VG27b1kvJVyGUlR5A9B8+tHZiqQdhyMCJ71GhurlHQbS7EEfhNDXU8m2JJCGXqGHUjFO54I'
                . 'ptMeSMjJAJ9QRSgql3sVwV2/kKJW2OTHTgTkNsJESVQUQkjg+QHWrZblCyrtPJHPkR61CRjFBhGP'
                . 'duSq8+VfKe7Chge8yCuegFIkluYzDPMNt5Z05WBgDwCeMgVWTMYzJscQJknccAn0qqee63LJvwOh'
                . '55Arly7BUR5Qyt5Z4X8qdUbg8SCp8oLcbZCm7IGecdAKvcd+TH35KKMsxPFVzyQv4VdVGBwBmpac'
                . 'scjssiK6jj4980VnwITEJifvLdkZQYuArt5Y8s1K3ubeJlix3gJwQ6g8exzRK6ext5HSWLYDt2K2'
                . 'A4+fWh7WwmSRZe7MiZ2jd+H2oLMGHMEVVhGyCaNm2yt3TrhUx4wPig44rsAMUjeOI7lGefirpdQu'
                . 'rWS3cqS6ZUZOdw+P1q03Znt2Zwqu4zgHr61DTUq7EWdSaZAxCdA1KYmWIyFjtMig5PQ/aaY6iyNd'
                . 'FlABIBbH7XnWfsYWW+SOCYkOQHOMYJHT91OrpEjmIjOVwMZ6+/76L6YijWHb9H/Ea8/UlGaKhbGK'
                . 'AViKIikrpyJWEbQyYFEJLS6J80SH2rk8CguyoMscQiKzHCieVW8Esik7gQvBAGTTJLdmiU92SfIs'
                . 'MUAIShUB256+L7jTWPZHhpWeQ8Hg5yce9c89hHUvZPUZWaW1tDPKzB1EYDH1PUgUsgeN3dpiAoDN'
                . 't9yRX0khmBcMSfwxnJH5+VDpZ3FxJ3kjAY9CP4UFVA/ikGrxyZPdJKwt1YAbuBjGc0xuz9PZ29jG'
                . 'YsqpdyDjOfIn4qiKz7qdZ5WWNcjGTk/kKDupmlkk7lvAzHxNwMVE/I4HUapSe5dLcKJpQrokezGB'
                . 'zzUXW1lRQgCgLznrnFVW5LyBMrlcYYKAKrntTLK5z4Q2QR51NFzxCFILcSM8wjwRtwqg9AfWuEog'
                . 'VWZjlefbmoCN3lP3N5/FXoFblgGwAPnmjgY5EZgAJUshdmXe5549qITTDdY2nJAyR1PxVcsJUl14'
                . 'Q45oiCeVgYnRSydWzikxJHxMkFBEHNlLFdiO5iEB4G1hzRdlHHDdhWbMchxtXy9c+1USyy3O2WRi'
                . '+wY564Hr+tSlUpJHsO1iMbv++1MwLDBiNZ7hf1m+RlWJFQAqePuFQS7Mc4gDSKmSQF54x50AzPDF'
                . 'hPwjkn19KsUMAHYc4xgDg5pjWoHEEUx1DRJbqpkXxFvuDjp70TbRHEjKEJjXvUycDHn/AAoaWTGI'
                . 'n2d0vXaPXpiiQEihZ2TCsoIKt0J8/gjNBYnGI7IQIba5uCs0aSQMhXccZXI53Z+QaYz57+QnH3Hp'
                . '80Ba9/c28ypKqDwsAwxuGcAfoacSWzzgzBSCScj3GM/xo3pty03kWHGZVtPiB4o6xsUn8T3EUY8g'
                . 'TzVmkaJc6tdCGJcKOXkP2oPU1rpLTQ9GiCxhZ5VHLdea6awEjCnEaoc5IzElxpYtbdXgvbBmI6IX'
                . 'kYfJKhR+WaRSWtxcXUcTXmTI6phV6ZOPOmus9obaNWwuB6ZrLP2jWK5SaJcOjh1OehBzWTboAclm'
                . 'JM0k1OMAKAJn1tjcSYiR3wc4GTn9KbSw3tztiNsI18ooR+8mn8FhFptttXPIyxJq62gEcImkRmMu'
                . 'SuDjGPWuds1gJyBNyr00BcMe5mpbOS2CJMqq7/gQ/wATVU8iAlUlJ2jkRYGfzp5qtoZ4hIw2Rk7d'
                . '+/BB/nSqz0yGJyB42B6sMAflRamDLuMFZpArbQIGsMk5DBTGvTc3n/Wr47NfEjMpU+Z64/lTBmhh'
                . 'zlO9k8vaqGvJFJ8CKf8AbmikEwR0yeZWNJgeQv8AVCIHyVc4otNEsCjAS3TE+eAB+mKFN/Ox6lf9'
                . 'qV99bMhDLJIfyqJVvBhq66l7WVv2cMQbuJ9+c8OpUilb6fNBLiSNhgEknpx0Ga1+iRanq92IIUj9'
                . 'XdjgKPetpadjrQSD+8LxnA6rHFgfqc/wo1NeobkDIgbqdOR3ieVRWFzeW8k0VnPNbWoD3EiISqLn'
                . 'AJPkKCCBAJe6OGIwxJ6+9fq/Q9H0jSuy81pZ6cDYy8XDFNxO7gluOc+9eIdsP7PP8Pah31kxWwlc'
                . 'mEy8hSPw58x5ijW0mpN/85nCnc21OZhpY1SCMPh5N2wgccVCSNmS3KgHZnORTKbRZZ5yqOJZT12D'
                . 'y9/QU1s9FjhhAlIcgYZuqj296AtgC5zDJQ4OGmSkjaZZJFjdULYztwPijbJYYpC+ciJSSpGfw9f1'
                . '8q1UlvGibZbgxRj7VI5x8eVLL5dMWKTbG0shGAzHofiom3cMSdlPx4MTd2l3IgRhuHPiGPge9XXt'
                . 'k0doqySjfgARKc5GeT7CrdLs7uS7+oihBTBG2RfCnoQTxWgbTbWSJ7eGVj3i4lkVBkn5PQe1SVck'
                . 'eZWWtiMmINOSaZmywAeAIuT18v8AvxW10bTZLyV4hcxiJRl2H2oMDkn8qU2vZ61iVBLdu6R/sqAc'
                . 'emaOkvo7a3+ltkEMOc7Qclj6k+dWqfTmewWWcDOZWNdePlyYx13W4bKzGnaQDHADmSUjxTH1+Kx1'
                . 'zqs7k75GI+aJu7jcp8VJZ3GSP31uM0iBiUXc/eElmJ+aBcrnINWXLcGgy1BJ5k8T1G/smWLc3AJH'
                . '6ZoiDtDFZWyQG1RlDlHIHLj+BqtopZYTwBtGcKxIqF9YfTmE3C7YmxIG2k4PyK8+2q42vO41lYFe'
                . '7xO6paabqVuGtpvp3TxJGzeA+ox5fkT8VlnZraSVXUq2ehGOK012IpFEzp3/AIeO7mww564I5+Ko'
                . 'aRdSsFgmjjb/AOs9Wj/P+VG01zVjB5H9pg/qCHyTM4hYAhRl25J9BQQYfUbdzMxPPNNNTsbrTY3B'
                . 'RinnIozk/wAqQwX0dtv7yMlj9vPA/rWzSwcZUxW2qcYMcnuwyosu73VSaCe4iSdQ8jMp6gDB+K+g'
                . '1G3Q5RB3owyPnGD1yf5VsH07Su1mnxX0kSxXJ8MkkACncOu4dD89fejV6feeDzGfUArxCtE7YafZ'
                . 'WcNnZ2vctjOCuSx8yT60xs+0ZvtQh72JpEBzsRfvPpWVtuzNxp7NMsyXEMSny2uPfHp8Voez+rx6'
                . 'PcLLGitKV645X2rVo9zZtfiVWw+TPR31vX+zNrFc6ffLfpN4rjTnikZdhHI5TapA9DS3V7m2n0CW'
                . '8uIWS1kyI4nOWRyOOPLoefap3/aO41SxjtWuVtVKZdyPCB6nkf8ARWCv9YmeaWOXUUvrWJv8oRps'
                . 'RzjyH86Dan6ellJ3Z+4ClDuyIFqFwkOFhjwJOUhAx+bGll1qy2w2qQ0g9PtX4oXVtYy77WHeNwze'
                . 'g9BWauL1nJCnishKi0vF8Rhd6ozyEs24+ZNQsb5Xuh3kaSooJ2MMgnypO8mTljTTT7fYneMMM3l6'
                . 'CrtWmDnErvaRzHy3ks+DI+fQeQ/KptfSKMZ4FL4zgc1MsCprXrrVBhRiU3ct3GqX+6MYPH8KHmuO'
                . 'tKRcmFiM8GrTdb161MtB4k55iwwaXzPVksuaDmk4qJMeVTNmhG61ezVSwyeOtDMeevsj2drtcgk9'
                . 'au1y4jeyt4pB+EspIyAaJ7R23dZC9AnPyTSztOxtbOCcFPCnR+lefUjeQZ32qY1q6nrEURahEo3p'
                . 'LJFIp2t4sKT8ikl3dd9O8dvJ4upVGyvHmaJinmngnnVwGcYKkYDevQfuqi1jis4Z3aJVadCq7R0P'
                . '6VqVVhSSZyVah2wY00zUmmQq6mUkZLkkA48v0pL2m7Pxws99ax91EhxJGT0PqCeufSrdLm7h2Td4'
                . 'FXPdsDg8Y6+4NAa/eyXYjiTEcKEErn73x1/770SqtltynUpvWwcFTEu55WwAQR5in3Z7W5NIkaJy'
                . 'TFJyV/nSZO8IOxOF6lRjHzV6uAwIALY2sD0xWorEHcIXecYmzuO0TkQGBl2J5/tA9ajY3sNikk0q'
                . '75WGVQnhB6msy88dmBDG4ZupOeAaJsHmuZRHbpJM7HooyTWpXbuQMRIAknAmiu+1qGGF7qJS5Xcq'
                . 'lCUK+R69aQalqTCMrFJhm8RYdMHyrZWH9mN5r8cT6in0ewbVKtghf9o4zWx0f+yTQNPCNcI95Igw'
                . 'GnOR+g4qqdNbY2T1+ZNrlUY/tPBWS6viEt4JpmPXYhP8KYWvYrWZk7ya2a1jP4puCfgda/R40bT7'
                . 'SPbFEkajyUACs12jCEFVUfpVpdEAcsYD3z4njf8AhmG2PO6Zx5t0/SuSW8sP4citjdW6KSSBSS9e'
                . 'Nc4ouwJ1Ilie4mFwF4ZSKn3gZcqQaqugDkihN5j5Umhl8GNJztzVKTFDjPFdeTeM/wAKoY0+7MUu'
                . 'eYDnNUO+41W7GupGz8YpZixINzXQpx0o2GwZyOKcWPZ2S4KqqFmY4AA5NIKTHnpepP8AUSRRE5aS'
                . 'QE/ApH22dms2WNSwj27sDOB1z+6mUT97fPJnwxrgfNLNSuCS7Z4YM36YH9a8/oXawP1O61bb6iD5'
                . 'mBttRk4QMCvJACjj5o83STMigO6sA+5mJ2H2rlxpESWn1gG1sgBQcDmh1MaRbwdvHUZ/jW6Ar/IT'
                . 'lnU1nmduJxEFhBVHfJyASQD/AN4q2DQbrgzSxRo3i2v9/wAkY/jQaXBWcyQKzzucLtGXY+iivRuy'
                . 'f9m2oanbLd68PpEblbdhzj/UOpPyasJRY3FYkB7YO6wzMaZ2XsiDI73N0HOMxDavxnn+NEXXYAEN'
                . 'JZJcW3+mbDL+Tdf4161Fpem6TEoiiEkiDAkkwSPgdF/IVnddvpHbarZLHAArQp9NdflY3/EFZqay'
                . 'NqLMPpHYGwF0JdQnebbxsU7V/rXpWiWenadGFtbSGED9lcGszc201oElUFz5gVKPX5F8JQgDjNaV'
                . 'aKsqM2Z6Cl+i9P3VJ9VAH9TWITXHZc76rl1qT9oH4oucQU0uoa6FyAePOvPu0WuXN1ftH3hSNR4c'
                . 'dKvutXJJBNZ3UJ2mfJHTzobNHWcfUnZdjOSQeuaBmlLtz0NVuNpqDtQXMmJCfpQbDgii5GyKFPBo'
                . 'Rk4JuaN+KkwEill4I6iuTDDGvoeVf4qIin0MRlwx/SmthYNI3C1VZ2xYqMV6h2W0SCytknuI1aZu'
                . 'VDD7B/WjqIzHET6F2LubnbJIvdRn8Tjk/Ara2GkWekp/lLufGC7df+Kue7Cjg0FPe9ealgtAM8U2'
                . 'UZFk8h6vzSW7ieZREgyznZnyAzmtJtZLZkGNoHSs9qa3NhDvQhXdQyY5Iz5157p23Nid7qgQsE1i'
                . 'K1tbEWtwC8m7cU6AY9f6VlxKb27gsYMKssioMDgZOOlR1K4nd2Qh/cnqaq7OMf7+tJX8KRP3hz7D'
                . 'NdFpqRkLOcvsJyTPduy3ZTRezUYltraNrojBuHALn8/L8qbXuqIBguM+mawf+JnYAB8j1BoW41tn'
                . '4D8muqUoowomMck5M0Gra2qIdrZPtS3R9PutWuhcyI21T4T5VLs7osmtzLNOCLZTnB/H/wAVupJL'
                . 'XSrbCqi7RwAOlLGeTEDiLk0RZQFeiIexlsx3bAc+1Za57XTJqmIyxQjGBWk03tYWTDAg0gQY7Zl1'
                . 'z2GgkU7YgKRXfYfuZSdrba2cHaVW4NWtqcdxkFRTEiRnm1z2ZiTomfmkd5owEmyOPJ+K9SureGZj'
                . 'x+lK7q0t7cF8DNDIEcGeZX+gMsYLLhvas9c2jwnGDxXomt3KeIDFZG8McpPrQmHiEB8zOucGhmPJ'
                . 'pzPp+5S2DSqe3aNqCwkoLKM81Oyj3ybfU1wjIxXYblLMMzcsftX1qIwOTHAycTW9nobQXIeeaJe7'
                . '5CMwBY/HpWyXUVI8LA/BrxZ5Wlk3scsx5pzpdzcQAGOV1OfI0I67Z+2EOl3nuenPfk+dDSXZbzpb'
                . 'FI5tIndsu3Wu94a09NYtyB1Ez76zU2xo/lmdGdQfBtII9TilfbCcRRWS45UYbHmKYrLDcSIEkR+8'
                . 'kC+E56n+lJO0t1E2pP35AiVWGfTivNKVxaOJ6Jqn+JGe5ltUtyHLgAqwyDS20UxPM5G0hNv606tl'
                . 'uLqMoUAt/wALOPEfelWphbaZolPJAzzXU6HPuDM5nV4CGGWmossapknAxWn7P6Q+oOr3OQmft9aR'
                . 'aBo7SFJpCADyM1uLZ0tUAWt9fszIM1Ed/BptsIo8LtGOKQX+qS6hJ3asfEcECgb+/wAp93J4r7Sp'
                . 'VD5PWpb+cRgI0t9HgV4HkxuyQc+eRTB9HCjdCce1LL6/7tUKsMqwNM7bVY2jGXOankRQdmlt25Jz'
                . 'TGz1DMfJ5pXeXIkc89aVLevBMysxwaCTzF3Neb8k5Bpdqtw7R+Hmg7W7Eh5NW3MgdNopbowEy+pJ'
                . 'JJu61nblGQ5881s76MIjeZNZi8jGCTTEeYQQA3eEAbril90yvk4GavYF5celDXWAOlQaOICyZbil'
                . '9ywlmyPtXhf60ZdThIyq/c/HwKBALdBVK9+cCWKl8mfRIS3HNO9OjYsikHOaCs7cjkj8q1WiafjE'
                . 'zrz+EetZ1ry3Wsb4xHGvotcxXRg5IOea7g102gr2UKJh6tt1rGY6wgt+zOu2k8shl7pt+2NeR71o'
                . '7f6ftBqTTzSZZtzpCOiY5wc9WrP6faxlhfXpd/FsiIbAaTyRm6qCMYNLNR1C6W/llS1js5Vb7E3F'
                . 'lPyxJJrk7Kd7nHDdZnTJbsX8HxPQrK3MqK4DDdkd3t61i+0id3rk6AYDbSBj2FW6N271XTLyCeZ0'
                . 'uVRwwLDBOPLI9R60PrM0d1fW86Ozh4QW3dQQTxWtprQAKgOh3+fMzLq85sz2eo602+fCheg6U++p'
                . 'Yxg58qyekTAYU04kudiYBrRB4lMiSubsySKufOjYLzujjPOKQCYyT5Bp9o9l9TIDIeKhmKXSTSzJ'
                . 'wCc0ZbfUFB4WzTu302BEyFGTTHToIlTayKdpxyKnFM1IblcF1YY9qCu5d+TjBrd3cNu6Y2L+lZXU'
                . '7JELbQB8VExoustSK8MeelNI7zcvXmspeF7aQEdKIs9SwOTTBoscxxfXY29ecVnb+4UK3PWrL66Z'
                . 'gWU0hu5nOSc05PGJMCWiRVUt5npS+5lLttHmcVxpXxjmjdE076+dnfPdoOvqaYg447iyPMSGEzzE'
                . 'kHA4GaPtNNaRgEjJPritD/h6JX3Lk+2aKisZVGAUiX0Xkn86y202odv4ZcF9Kj+KLrbSI4cGdiW/'
                . 'YUZNNrdm2YC7PwgA5KjzPzUktEUAElhnOOgq/knJ5o9HpVhcNb1A3eoKFIr7kVXAAAwBUsV3FdxX'
                . 'QgYmPPN2uJLhGthkxy/cM8ZHQ/vq6e4Op6elxduz3NuRA7t1KgYXPuAMVVaxlO+cLnKbFOenqanp'
                . '8kEm6OZikV2NjsP/AG3HQn2zXK6kYbdidHQfjjMXgBWIyCvT2NW7thUc4Axg9RV7QJp/1Ftewq9y'
                . 'hGzexCuvqMHmp/SxtFG4iMZZA5TeWGC2AR6Z61Cu0KwaJ6yy4llrcdwQSePKmH13ex/wpPdWktuy'
                . 'gbjEwyGI/UflRtumbdSvXzrVSwOuR1KDoVODCrJy9xz0rX6RMEIHSsRbsUfI4Oa0Wn3RABJqQMHN'
                . 'zBeYAGa6mpbJnGcBuaR29y8ieEHNXNBNlWII3U++OBmOzqO7zpbf3Ac5ql4Z4Tzkj1oO4mcE7hxU'
                . 'd2YxEW6o6uCKVxyFW20de+LpS4Z3j1zTZijCNBKMHoaC1O1WMggZxTBFH0+4dRS+/uAyHNOGkxFk'
                . '6NJtWNcs5wAK1mmWK2NokQHixlj6ms/2exNqSBhnYrN8VrQvFXNOuflK17ftka4Rmp4rhFWxK2ZH'
                . 'FfYqW2uhaeNI4ru2pYruKUaYGey7rJSTwZztpFua1uHi6h/FzTu4mYA486VXMfjDkcjoa5fU2qX2'
                . 'idLpqW2bjCYNUWSNILu3S5jj+wSE5UegI5x7UbZOLu8dpQAZRtGBgDA8IA9OAKU28Klvz5p5pVqS'
                . 'wPVtwVMep6f99qo2bR1D7Wzgwq8aOWGId0ywMPvI5U5+7Hp5Utst0NxJay43KSOOlDX11eR6k87K'
                . 'YgfCE6psHAH6VZdbIZobyAExzL0/ZboRVrSNsO0ngyvqV3rkDqGGLEg+aa2o7t9rjaVODnypNE8z'
                . 'SAOAuQQufWml9ayi9tWWQ9zeJGx/MYb94NWH1aq2JWXTMRkzW6dJJHbR3Js7gW7HAmKELn5rQWsL'
                . '6mAttEWA/ESFUfmaQ2uqCOc5mYI3gii3naqDoAOnyelb/stDay/T3Ujs8IUm4wGzGPLOOQPccVkX'
                . 'er2Vg8S8vp6HzA7ns/MluxEttJIoGYw2CD6ZIArKzadqN09wkOl3Egh4bAGc+gBrex2MduhEvfCa'
                . 'C0H08IZiW7xiTx5jGOtYntE8cLLDJMrkjJVJPsby5B8J9v4VXp9WvY4OP5SbaGruZWcLuZcEMpwy'
                . 'twVPoRS9wveDB5o7XpReWZmDH6uHAeTp3sefP/UpPXrik1tBPDLJdT5MEKhmPqScAfma269arLlu'
                . '5Qs0hDYXqNlcLBis7e3JLup8jRTai0RKy5GOCaW3brLch0OVYZzVsOp5BgCjDgiNuyS7tQlYg+GP'
                . '+YrX4rLdjk/9RdHzCqP3mtXitXTD4SheflIEVzFTwK+xVkCAkcV3FdxXdvtSjSOK7ipba6BTxTC6'
                . 'hpoWZjbuWT/UMfoT1FKru1mVfEhx6jzr0GG61m5eS1j1CeKGMkCLOUHtih59AumlMM0cHeEZZkIA'
                . 'IPqB5+9ee1XksE7M7l6gF3dCedjdHKAeARWm0mQmACFSZwwKYGfIj+dduew2pzTjb3CLnqX6flW2'
                . '0jR7XSIUWGMFgMF2+5jWxToHsILjAmdbrETIU5iLSuyM1xGy6goWIjhTy3/FZbtDato93JpyTCRI'
                . 'yCMDpkg/rwK9ZlkCIXPQDJryjWYZ71m1LZI5mk7w4Q4XPQE+3pRtZWlePswNNjMCPEC+p7p48nLK'
                . 'wJGfQ8051LWS8NvAqoRbqyxODyyMcgH2HTFZu/huLS6ZJo3ikXAaNx4l+aI0uEXEm3cFY/aW6E1Q'
                . 'ZARuhg5HE3Gk3tkTA0dqY5QuXlkclnPpwQAPivRtD1WeEW14kTLIg3ROTgsvQ4znC+/n5Vg+zWm2'
                . 'sNu739tM9wvit0ABiY/6vUe1aHR1ub6dbi9cKode8LD7RkEflxj2rD1QBJ/E0qhxNl2v7U3GoSSR'
                . 'ypIsEYwyR8FsAZPhwSB5j0ry3tDf214pLYRThdyAE49uB/OnXaS8uLS+lu4XOGlMiEfi98VlO0Nt'
                . 'B9MuoRTRoZPvtQeY2PUj29qWlrAxIW8AgRPqV2ttMbaK7W7jIwrdGI9G9Go29uorbQLaGGYSlQJp'
                . '28i54VPkCstcxyZM20hf2iMZqM+ovNEsTBUVcnCjq3mfmtkU5xKQsxmNBeYh7uQBhgjmiuyeoWGn'
                . 'DUpby0W5RYO77s+QLgEj3waUWbpOqiRwu4dT0/XyoqHTZo2uk7t9zxHwYyTyCMY6g460n4BWOp5B'
                . 'jvs0gtdWu7YNuULwfUA8H9DWoxmsX2fkZddtWbIM1rgg+e0Y/wD5rbgcV1Hp9nuUgzA1ybLSJDbX'
                . 'dvtUsV3FXpTkcV9ipYruKWIpHFfYqW2u4p8RswowxaZavK+DIxz+dLNLdp5prhyTuwBn0qrtBfl2'
                . 'S2VifU1fpSBYC/7R/dXnnoVROqUn8/2nber2YpYL1Dyc1InAqvND3d4sYKAnd57SPD+vArurWWtd'
                . 'zHicnWC5wsC13WbeLbZvdC37xHYyHOARwF49zz8VXoOj3932dve0amW8Ww2wWNtjIkmY4DlfQcnn'
                . '2FZftvNO623+SqxKzZeM7kJ4wN368cVb2P7WXtnqen2/ev8AT/URmVFbG9QelcjrrGvJsX/wH/c3'
                . '9MorAVpmNViu7S+mF+GM6uVmDdck8/vo2GzdrSKS3xu3fcPM+n6V6b267VabFc9pNJ+hs5W1Iko7'
                . 'IO8j3KOjeXIryvTNTbS7owTJ/lg7ZEPnimosaxM4xJWIEbGZsOy/ba+7PMFnt0uYPOKVNyEefx+V'
                . 'b207T6f2iQwaDp7Wt6y+JS+YNuOchuntzSjQux9v2k08XdvJp/dohmkKMTMFxnGzOM++Ky8lnPMB'
                . 'Lb95FasWVFjz9wPAOPOqNtdVrHHBEsIz1j7E38najsasJbU1vri5QDfECsYDDqB7Vi+0va/S7iVh'
                . 'pelxRK3Ksf8AMYfmaI0bstd9o5Li1MRn1G2QSNGPukHmM/tDg0bL/Z8YGAktL8ADJEqLECfMFs9K'
                . 'hWlNbcnmTY2OOBPOLiSfUkknfIUDoaXxWxkkhBK7pJAibunJxk+1bjV7Wz0iKdnMTyupRUQghBWQ'
                . 'BEkizHBCDaB6Vp1vkcSm6YPM01x/Z/dWc9/v1C2VdOYb45Dh3BAPhA/OmPaY2ehwQaPBExlwLm1u'
                . 'd3jCOOVB9M+Rrnaew1HU9ZWWxdEe4tEkld5BtOFpF2mM91Y2U8uDPbL9PJsOcY6VVUmwqWMIRtBw'
                . 'IX9TbR67pkAkjM0EW+WQZwzEHKDn0wR81sUZWGRWC0K1mimub64tysvdqIDjOOgLAeoFanuJrbTh'
                . 'fwzPOzKBiSZeDkjkZ8+Olaui9Q/TfA8j/Mo6vSe/8xwY2xXcUk0XtCb+c208YWQZwy5w2PLHkaeg'
                . 'CumovS5dyTDtqas4aVyKxU7CA3lkcVIA4561PbXce1FxzByGKjK6wxtI5CqoJJ9BVuKTdqrkw6d3'
                . 'KnDTHb+XU0O6z20LfUki7mAgGqTmXVMA8gZp/pqkWy1k1cyagZWP3Dg/Fa63cRWseBuZuFHqa5D0'
                . 'RQNRk+BOk9UcmnH2YLrGqfQII4yDcSfYpBP5/lS/TGtL6Jpb27tFt0Cys8wOVAPLdMcnpQuu3R0/'
                . 'W7YXKPLFNCwyn7Xnx6AYofQtO0ztJcSWlpP3UEA76a4vnxED0GQOWPoKN6pqLPdO44A/pBaGlPbG'
                . 'OSZG+azH1zi6gbTbobYwkZVdw6EZ5J9TSiw0+3t76C5hneeGN1JYIeW9BTufs1Y3Fyr3Gty6wU8I'
                . 'gsoCgA8gC3QfApiHGmIlsYljWP8A+PbsPB/ub19fOsv3QBheZoe2Ty0strzT7u/ulvNLt5nuAQWl'
                . 'J3RqB14880g7WGyl0WwddMWK4jZkEwG0ypngH1I9ad3E0n0Fve2aC2AlKMVGT0pdqWl32saYustd'
                . 'G4S0k2Twk+JAT9w9RTVEBg3QjvyMRd2S1SfSruK5gZk7s8qT1HmD+VehaNFcwwX01lN3UcniVBzk'
                . 'GvMXhazlD4JQjPh9PWtR2e7VLZNt71Rjgqxxn5qWqqLDcsVDhTho8g1+67J2My6bI0Oo3HM84PKL'
                . '5KP51jNX7UavqUjfVajczDOcPIcVp9UNpqCvMjoueeGBzWVvLOysl7+5lB3HCRryzVHTouckcyVr'
                . 'E8A8RI8c1xuZiI4urOxwKhbCNkcwyCQIQDuX7s+VdvJDeyBWTag+yIHp7muNbtbNE8YXefEQw4x6'
                . 'mtHHGJTM1t7BLpkNt9clwZpbfiMsGBXy60G9tbRInevIzOocBgf3kVTeazNq08b3tyneqgRGA8BA'
                . '8j6GrdZuWue5kiHdlIwmwkHI9VI6iqQVhgGGJB6nTpNvezCeN7u1YYw1se8UH1KZDLRNwbWG3miX'
                . 'XmmnxuKNaGESEdASCcn3IrNfWyo2dxDDzHBFSk1ae4IFzI0q+p5YfBNT9tj5jb1+oVaahcXsrW9v'
                . 'GlvOjq53yku2D+EnqceVeiWGoW9+hMTruXh0z4kPoRXmz2K3ipNC0eYznk4Dj0+far11WSPUAYre'
                . 'OBzwkkanOffHJFaOj1p07HjIMpanSC0d4M9NxXdtZKy7Tahagi/s32L1cEEEeoP9aeaXr1tqjlI1'
                . 'dJBztbk49eK36PUKbcAHmZFujtr5I4jHFY7tTc99qHdA+GFcfmeT/Ktbe3C2lrLO3SNS3zXnskz3'
                . 'ErzSElnJYmgep24UIPMfSJk7o3jse/06ynDYAZu8Pn5YFN5dRh0q38SmS4C4WFPwDyBPQe5NZeDV'
                . 'Li3QWse19uQhDefmQf3ZoG9t9SSB7q5dO8PhiiDeFAfP3NcxobH07FvJ6nQamtblAPiS1m91CC1l'
                . 'uJpIHnu2KNKjbiifsL6CrbO1+js4kPChd744PPUn+FB6ZZqyL9SGkCnKrn7m/pU9S1DvCYI2ygPi'
                . 'YfjP9B5U7ku3PJ8ySAKOI1Pad47c2tlGlpEeCYx42H+puppd/eEjEKhIz6edLVYsRTaztFVhuyGI'
                . 'BJ/ZHkPk1A1qvUf3CeI+triT+43sCC8hbezlvBAP5mkH15N39LDHP9OGATOQbiQ8ZPt54ojWdUkh'
                . 'EWj2CjrmYjksfSmvdDQ44oriWGS8Cd5uQbu5GOgz1bn4HvQwNvOO5Incf9osuLf6ZY8xJIYZwQG+'
                . '3HUj4r67kt+0l40tnbNHOzcwFg2f9h649qUalrDXswWLIVRhVBzj1+SaL0XSrq5O4oYlXxF28IUe'
                . 'pJ6UVlwNx7jrzwI7h7LQSW0gdnSZOqkcj2pSmhTfVbYrYz46Njwr7k9APmtnput2cCL9TN/eqAbQ'
                . 'hTaq+4kbnHsMg0v1mdtStyv95xIgPhhlXu0X2CqNp+c1US+wNgwhrTHEzuorYxWZt5Gjl1LI2Nap'
                . 'tjUehY/d+lCXNs9xGzQKxLRgqvmcdRX2paPdRJ3yjv1J4kQ7gfzFBW+qz2T4lDbc5Kn19fY1dQZG'
                . 'QcwD/mAlyp8wRV8V7Oi5ZgR6EUykWw1ZluHk7mRzgyAAjP8AqA6/Ix8Uv1nSp9KmRJZI5Y5F3RyR'
                . '52sPzAIqYIPBgSpHU41/HMm10Ib9qqWUdQ2aGNR3EHw9amB9SOZ2RnTOSxUnpnjNX20N24DRMV+P'
                . 'Krre2knjzJjPkcc0fYzyadIDPbNJD5sg6VYSkfv4g2s/0ydta3UsRjvHuJYz9w+/8x5g0XZ6uujz'
                . '2y2SXLvG21w6YLJnlTWn0TVdDuNgFxCGPGyQ7WH5GjtZgttNX62Sz+rsG4k2Dxw58x6r/CjHTKmL'
                . 'Kz1Ii0sNjDuCdpdRWfRoWgbwXDAH1wOcfris0EAjxjnrWpuNM0/W9LjfSbkTCLxKN3Pww8jWceJo'
                . 'mKOpVlOCPQ0tXYbGD+JWSr2xtiue1spWgn+rhVYkwsbHgkVG2WNg1zIzzs54Zvxn2HkKAj05e9E0'
                . '8axKw3rDnkL5bvSvtRu3RVQONr+a+Y/pWeEzxNPd5l95qmEZIzweGK+fsPag4yWG5z+VDR+I5J6V'
                . 'apLOEUZJqe0CR3fcZ2WJG7xh4V6D1NNInVA0juAIsszHzf8A4pVGCqAjjZ4VHq3/ABV17Cwht7Zm'
                . '2xlt0j0NhmPnEOttOniibUlDPLJzn28/3U0vb/s9rcjzTXclu5G1gHA/Lmkadob2SeS3tI91kq7A'
                . 'pXoo/FmlOo2rBoykJYFSz4FQFe45biP7m0cTV2ukdmY3DjUb1DjwMjRkbvjzp3b6Foc6qU7R3eD1'
                . 'W4hDqT+RrynYMjFF2FrcXMgS3dwRySCfCPWlZQSM7pNNQB+2er/4QgeIy2up6dNIvKrIrRM3tk5A'
                . 'qlux+oT3O57OKyhYf+S4ulAPuNpOa8/jub63P+TeTEg43Bjg/FFNreqtGU+tfcevHNV/09gPDQnv'
                . 'qfE18/Ze0tN4l12C3z9xto3bI+TjNJNR0/s1EcTalf3IUcbmVefXz4rNzi4uP/PcTDJ5JYnH5UDq'
                . 'GmyWWxpeQ4yjjowo9dJB5aDa4EcLH4l7NWvIaU56/wCbuz+gobXNes9RtI7aCEju23I/PH61nQAK'
                . 'Pt7ZlgPfhRHKMoc9KP7YHJMB7hPED3bm2ryaYWdj0Zxk+lfWNmiEkkMc04togOcZNaOn0/G4ytZZ'
                . '4llraADcw+BRyoB0FRi5GBRESjNXcCViYO2n2dxxNboc+Y4NWW2m3tgd+kanLEP/AKZTlD7f9FFG'
                . 'EkZArsLNGag1KnxJCwiEWmr3mnyrcar2fQj/APLs1H6nH8DXdUuNM1zM+nTqbjHiiYbWb8vM0wsb'
                . '6S3O5DkHqp6GmkVhp926XyWsSzDPjC4OenOOtD9kkbc8SZcHuePLHtuA0hdmOS249fehdQYM6AAc'
                . 'Cm9/JFcz3F1Gu2Enw548I6frSCSczyFiMDPFZuBuOJdzxzJRjaOaKs0zLvHPOBQRLMwUedNLeLub'
                . 'cAfe/C1Foswg3EcIaUjKRDCD9pq7puu2zoRfqXBPKnyFDxtA96kM7f5EAJb3PnSy9mSe4eRFCqT4'
                . 'R6CobQeDESRyI4ve0qvE1vZQLDGfCWxyVrmjXJkkkLHJxz8UgJp5o6dzptxO3G7IB/KnZQBxEpJP'
                . 'MXNEzOcDhm8I86fQsml2LW8ZHfSDMzDrjyUfzqGktp11ar38rWtzGDskYZWjz2O1a5DXNnPb6igx'
                . 'xEcPz/podlg6biGSs9iC6QHu7lLeCIzXMhwqAdPn2rcnsj2eWMae2ogatt37/wAG/wDYrM6Tfjs3'
                . 'aOncPBqU5MbSSL/416eGiTMhh5yy+bZ5J/aqnaXLfE4EsoFxzEetxzWFy9rcxNDcocYxw3uPah47'
                . 'qO5tjZ3H2N9v/wCs+o9qdX2pHX7M2MkD3d5AMQzIOSPfFBt2OureIXGp30FgoI8G7LkH4o6OMYfg'
                . 'wLLz8epmZrKSOZoTww5HvR+4vZRcdPCfajbi40+0t2FuJbuXlRLKMAUDpjd/ayxtw2SatK5OGIlZ'
                . 'lxxJwMF9KZWz7uM0niJRiDwRR1vJtNbKN9TPP5juLAxijIVz5Uut3yAaYW75NFWDPEPhAI5FfSW/'
                . 'mKlADgGi4493WnMQgdvlWCHz6VqLONYrdUHl1+aTLbjeD5jkU1tJeMGkF8x8zxbWLsHbZwnwry5H'
                . 'maW4xwK4h3k5JLMaJS3Yjoc+lYfCjE0e5y1TvLlV/CvJo36koZbg8BfBGPehwpt4wBjvHOPiiZLA'
                . 'yRohYYUdPfzpBDYeIxbHcVs/XmqyaNl0xvUUM9ky9DRPYceJH3BKgCxAHU8U/vG+k0iOMMAGKrj+'
                . 'NK7exaFEuJc4ZsRj1x1NNsQXaxi5hfC+lBcYPMIvInLKzSTbELpYN4+5uh9qdXWhz6DZfWPftDcs'
                . 'w7hLdshvcjPShotDtLnwWt08QYY2sKIl7LaxHHnf9TGvAbd09hVV3BPcsoDjqNtN7Ux3MBte1Ngt'
                . '5AcKt3CPEn8zR57HWL3SyRa3CNIZd5LMBIvntx61m9Plk051ivYmT2kX+FMj/dbgyneCee73cE+t'
                . 'VbEwfhxDK2R8pPU+0kFpbmx7L2P00ath7uVcOR8daQabp0WttOt3euNQzuWWRvA49qM1G6N63c2c'
                . 'RZiMYUc0NF2U1OVCZP8AIAGTuOGFGQKi94P9ZBsk9Zi3ULG3s5WiW5M8gOGx9gPzS+ymiivzHvPd'
                . 'spGfenk2g2llxLO8zE5O08H5oK5jgjYNDaBAPxNVpHBGO5WcGC3Q7u4Poauhk44NB3MjyNliG9Me'
                . 'VW278YrT0xO3BlG4DORH1lJwOaaQNggikFpLginNtJuxzVxTAER5bOCMUanSlMEmCKa27hhU40u3'
                . 'frV8L4INUhatQcU4OIp//9k='
            ),
            // Baltharus the Warborn (The Ruby Sanctum), 192x300.
            39751 => array(
                'width' => 192,
                'height' => 300,
                'mime' => 'image/jpeg',
                'data' => '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAMCAgICAgMCAgIDAwMDBAYEBAQEBAgGBgUGCQgKCgkI'
                . 'CQkKDA8MCgsOCwkJDRENDg8QEBEQCgwSExIQEw8QEBD/2wBDAQMDAwQDBAgEBAgQCwkLEBAQEBAQ'
                . 'EBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBD/wAARCAEsAMADASIA'
                . 'AhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQA'
                . 'AAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3'
                . 'ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWm'
                . 'p6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEA'
                . 'AwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSEx'
                . 'BhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElK'
                . 'U1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3'
                . 'uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwD5C+FH'
                . 'wY1H4oQ3d/8A2uumWNtJ5CzmDzjJLgEqF3LgBWUkk9wBnnHoo/Y/YjP/AAsPH/cI/wDt1dH+yRDv'
                . '+HmpS4GRrcy/+QIP8a9wEYA5FejRoU5QTkj6zAZVhq2HjUqRu2u7/wAz5tH7Hzd/iJ/5Sf8A7fR/'
                . 'wx83/RRf/KR/9vr6RKelIVI61ssNR7fmdf8AY+D/AJPxf+Z83H9j9h/zUT/yk/8A2+k/4ZAb/oon'
                . '/lJ/+3V9I8UYBp/VaPb8xf2Pg/5Pxf8AmfN4/Y/Y/wDNRP8Aykf/AG6g/sfsOvxE/wDKR/8Abq+k'
                . 'PpRT+q0f5fzD+yMH/J+L/wAz5v8A+GP2/wCiif8AlI/+3Uf8Mft/0UT/AMpH/wBvr6Q4pOfTij6r'
                . 'R/l/Fgsnwf8AJ+L/AMz5uf8AZCKDP/CxM/8AcI/+3VwJ+CV7c+MT4W0fWZbyKKVobi9NlsSFkxvy'
                . 'A5zgFe4yWAr7LnBKHANeT/DnwzrOmeM9bub/AHRxSAT3A37g9zMxfgjghE2r05yD3GOavh4qSUET'
                . 'LKMInpD8X/meeX37K66dp8+o3fj/AGRW8byyf8Svoqgk/wDLb2rxY6MsEhF/dS2yPA09uxgJM3JC'
                . '4GcYJB5zgYPWvtP4n6zpWjeC9Su9Wiaa3EW1oVfaZiSAI89cMSAcdifavlO9ey8Ta9osM0kVv5oi'
                . 'SdvMzHb24CqqexAVmIx/GM89OLGqNKSjTIqZXg47Q/F/5mb4h8F2/h/RdJvpdeWa/wBShFy9ksGP'
                . 's8TcozPuPLAjjArnPs57SZ/Cuv8AiR4o0/xP4nuLnR4ESyjVLe3KKV3RoMBscY9hjgY71jWUlpHY'
                . 'X1lNbwCd/LlS5kcgxogbdGuOpclPy968+VaXPyp6E/2XhGr8mnq/8ylc6Lf2ZiW6jaNpoxMgYY3I'
                . 'ehHtWjo/gjxDriSS2FjcSxQkCWVIiUQkgLls4Gc8V1Pju40jVPEMUmi+W9pb2Ntbo6jhwiDk+/OP'
                . 'wr1rwbdRweBbHRbXSFs4HeKa5kbmS4nDZLZ7KcLx7V5+KzJ0JcvN+CPr+G+A6GcVffh7vq/8zyu4'
                . '+A+vWMthBqOoiCa9tVu2i+zkvCGLBVYbh82ADjtux1rrfBP7Kd14w1ZNMPjX7GHRnMg03zMAe3mr'
                . '7V9Inw5D4g+KFtZajaB4XgAYZ5KBG5z1Hzfyr2TQ/h/peieIW1mxtY4Y3thEI1GAr7hnAxxwBXmf'
                . 'Xsyq4j3J2gna1l/kfbY/g3hHLsOqUsM3VlG6fPU39Oe34HyrH/wTyVkaSb4yLEqDJJ0DoPU/6TSf'
                . '8O+LFrU3kPxviliAJ3roAK8e/wBqr3v4mW3ivQrjUdaspx/Z2oRpBKF5ZABjJB6dSOPWvJG8Vagb'
                . 'MaKLyU2u8v5O47QT1/nn61y47iavhajhyv7lYyyzwsyvNaSrUoq3bml8/tHiU37Lix3EkMfj7zFR'
                . 'yocaXwwz1/11b3jT9jaDwZ4aPiG5+J/nEBCYDouzlsZG7zz0z6dq+kPh/r3g+y0UafrYtmup7hnz'
                . 'PGCoAUYJYjAHGPqa8S/aW+L0OrX48LaJeb7SzOZymCkkvbBHVVz+ZPoKvLszx1ai6lStdvZWjp+B'
                . 'WO4H4bw1bleE5Yx3bnU97/yb8hn7IK7vhrqZP/Qdm/8ASe3r3DZ2FeJ/sepu+Gmpn/qOzf8ApPb1'
                . '7iyEGv0mi7QR+Y5XG+Dp+hARikKg1Ky98U3bW6kdriQNEOw5pPLYVPjmkIFWpi5CHYaTy2zyalK+'
                . '36UAZp8xPKR+Xge9KFxT8etHFK4+UYUB9a4P4w+JZPCHgLV9Xs5fKuhD5UDjqJHIUHPqM5H0rv8A'
                . 'GcmvEf2qIrh/hw0kOcRX0DPg8AHcoz68sKipK0bo48dKVKhKUdzwnx98UNU8fXMEsVxPFbyW0Ect'
                . 'srkIZUGWO3OCAzHBIzg1xkV5NFZ3FnHEoNwy+Y/8WFOdvXpnGf8AdFaXgx9O0/WodTusbLPddRxn'
                . 'JEs6KTGv0L7c57CvU9K+GUA1nw1ok2lG5vWI1bXJmIKxxMSViOeFGFII6knivnqtGdSpdnmYKs8V'
                . 'TTvqedeHvBF7rmjalr8d3b21rpo/eyTMQD8rNgY5J+UDGOrD3xnaTpU2tX62FsCzN1P+frXq/j+K'
                . 'XUEHhfQLOd4LLV5ZtYWBQqy3ErApGhwSdil16HAXPQA10sfwwt/CnjaW5s4orWOZTdQQKd3kRglV'
                . 'Jz/eKswHYEV5uZf7LRc1uj6rIst/tDFKEl7i3OM0b4a6jHcBblokMbbGQg5GO1fUvwL8CzTaZdTX'
                . 'lsssDSRLFvQFfkyQVz3BP5gelc58JPBA8V+Ib23u4ibSC3LNycs7HAP8z+VfS3w+8NT+GPDkGj3C'
                . 'hpYWkXcD1G9sH8Rg185gfbVayr1GnE/XsTjMJlGBeHwitN2v6FbRPCEWn+JLnWmZXeS3igVdoyuC'
                . 'xOfrxXXo8UQBkI3Y6Uy5P2dS+BvPU1yt7eXU9z5SSHOeMHk19HRw6qXsfLWqZhLmqPY19bjF+hhB'
                . 'Uq3B47VwFz8HfCFxefbTbtAeA0cGEQ49sfyro7ma7tSI2mJYjPBqlNqbp/rJia0rZdSrrlnFM9PC'
                . 'yr4KH7mpyryOb+IXw80jXvD0mjadHHY3Cx4t7hF5Rh0zjqD0NfLPiz9mnxbFOz2+r2twTDLIcIy/'
                . 'OuNqZP8AeyeTjGDX1vd60Np4yfc1g3t19oOWUE+4rooZNSTvy2PKzfM4Tw/see54l+xnD5nwv1Rs'
                . 'Zxr84/8AJe3r3drYelfP37IfiDSNC+F12mqXkcBvfEs0MO/+Jvs1uevb8fb1r6E0/UdO1ZXexuo5'
                . 'ggRmKNnhkDqfoQwNehDERT5L6nwWU0W8BSlboVXgx2qJ4s9BWrLDgHIxVSSPGcV2QqXOpwKLRY6U'
                . 'zYc/WrTg+lRkDuK2U+5DiQlM00x9xipSpHABpdpA6VSkTylYqTS4A64FSMyb/LDDdjOM9qa4IGQf'
                . 'yqudA1ZXG49Me9eR/tINZf8ACtNQguWHmzPH5C55Z1cOcfRUY/QGt7SvHgtfGeseDNbmRJoD9ssp'
                . 'X4E1uwDkZ9U3Y/3cehNeO/tI+M/DmuzaZo+m6rDc3Nv5pYwXS+WvmLtCswO0HIGQccE+tYVayULn'
                . 'lYyvTq0ZRvrseC6ddT2V3DfRqh8iRZVVxuVipyAR6cfrX1J8NLzWNR8LXviqxtYrrWPEdzPcKtyS'
                . 'Ikhj+VVJGSQOFA7lh0AJr5m0e002Z55NVmaBERipUAndjgf59q9b+BvxKttM0fVPD+oSYtrSOW5S'
                . 'Ugfu7fa7SKCCDkyGPAGTlvauCNVc1meJlMfYStN2Uj6F+Hvg3RdM0R9UnQ+TcH+2LmSYBnVzGpZu'
                . 'ejEg9OhbArkdav77XNWudXnjEXnttRM8RxjhVH4frk1zNl+0L4btPh3ZeFrp7+XUpJf9NnSMGM28'
                . 'XEQXJBw2FY5xyDXNS/GzwvPehQLtYgcgtGOx6cE18vnP1nGvkpRfKj9cyPNcpy2jy1aqU3ufXP7N'
                . 'WnMttq947/feGPkdNoc5z/wKva5LtIG8tFHvXlHwA1LSn+HFpqsM5T+03kuhvG0kZ2r+YUH8a6R/'
                . 'F2k3KyGz1CG4VHKM0LhgGHY4708twM6dJRqKzN6uLw+PrupCacToNX1eJU2LgnHbrXLm4KOZAQCT'
                . '1zXnniP41eFdJ1+60i5vZDLp0YnvNsRdRGRxjHOQWTPGAGP1GhdeMLK4hkeC7iCou5iWGcY3Z9xg'
                . 'Z/CvaoKMfcR1/W8LgKdr3Z0N7qqKWJkBOeST3rFudQeQnYSQe9fOz/FO703xHqEmp6zNdHTtaaIw'
                . 'nKpHbFrhXG8H5gB5ZAbuqgZxx7DZeK9KvdQXTre5WWRgx3JyoKhCykjoQJEOPf2rrw1WlL1PAxuZ'
                . '1sRpHRG3I7MMnk0wAk04fN0GaXac/dr0732PGk23eR8SfCrWRHoEOjS6YbuNtWlZVwx3NLFChAx/'
                . 'FheO+cHqBX1H8IvEFlc+Jdb0uzWRIYobfyVmB81Y4l8kIwIyMFMnPJ3Z9q+bf2f9d1iGew0OxZXR'
                . 'tZM8UTOFXzmgEe456gDacdTggfer1z4mrF4G1W01LQdduYb++EjX0sTqrOu/OdoAGNyt17jFfF1p'
                . 'uliJVF0Z15FFVMsowej5T6NMsDu0COpkVVZl9Ac4P47T+VQTR5JAFeLW/iaHw34i8I2kniF7u1gs'
                . 'RHNLBvRLppHZIt/JXCkMcE56+hx7ioV4wa9nCYtVtOw61F07GXJHzg1EYzmtGWHNV2iI5HNelGZz'
                . '8pTKYPFMb5QcmrZjBPGD6e9c74v8RQ+HdMublYvPuY7aS4itwSpl2FQcHBxy6j/gVVKqoRuS4mDq'
                . '3im2i8c6ZpQkkbcjqzK2ERishCkfxE+U2MZwUOcZFb2ka9puuQTS6fOJFgmaCTGPldeo/Wvnnx94'
                . 'kuR4bm8S2dxKp1K8tbeX5ducRTCZRjA2mRWBHQkE5wRVHwp8ZE8Lwy/ZrGf7DPrM9xcHygR5Mg+V'
                . 'VOQFcbenTg815yx/JJ32MueMWdr48+Hc/wAY7+PxF4QtkmWFGsru2mZY33Kx+U5OAfm9egHrXyr4'
                . '48B6/wCEdbvbC4tZvs9tMY/NJ3KjZPylhnOCD37V9C/DLxdqsfiHXPHcerWNulv5l69jLKw+0s4c'
                . 'fKgPOO/PGaoXfhr/AIWbczatqmo2VrEbmON4RIElufOkJYqGOCwyTk4xgD0rz55paaTWhyYvhejj'
                . 'KMsRSk1N9Oh8wwalNbDyiA0Z6oRg/n2q5a6skLF4w0LHj5TlSM5wQeCPY8UzU9Du9OvXguIyBvIV'
                . 'udrD1B9Kqm2CEjPSvXi1NXWx+cVY1cPNxlo0dFb3FxqLyTyuJWkyWKgLz9BwPoKjEM730VuinzJX'
                . 'CKME5JOBwOetL4fZIZQ5IAIyfoKuKDcarbvkDM6ke3zClPSLscCxDdW0z650T45/8Ih4Bg0GO0tj'
                . 'qOnR/YxsLNDsT5F+YHr0Oeh2kcEg1U8L/GjT/DnwuLxbLjVre8MTQSHbnzGZxIRnJULkZHQgD68D'
                . '4LW70jUra7s1jknjclRNHvjOQVO4Z+7g1seEvg5e+J7m7v72KQafZEs4jHEz5H7vPbrknnAx0yK+'
                . 'eWMrRm5H2GHzmjhNOayJLrSv+E78TzeIZtMa3ivZd9jazJsa4BO4zTFj/qwMDrtPbAyDy/inxpca'
                . 'R4hufssnmXFrfrblo2YIY4QEVdikA8qwHYhjjtj1DXbiPTLTUtUy9ydNi8+4uDyZrjpHGO4QMR+G'
                . 'T9Pm4WTX96j3t99mgkukEszoXKhj8zYHLEZJx7VEptu7ep62W5g8ZN1U7rZHoPw11eCTUP8AhGda'
                . 'sLa2t7uGMzExEPclcyRhiOSTuB6jIUY567Hg6+nttanhtoYbK20q8m1OJQhWeaIA7oCfTCDg9OTy'
                . 'K85uAtjqH2+3lmMbXSvaTOcMyxthecDJAA64Nbuk65LqerTySai0d0kNxcLchyHEqqZFjB6Lkh+R'
                . 'jOSPaksTKLXLufVUKatab3Pr/Sb6K/to5Y5Y2LKCQkm8AkdMjrWkI2x1zXzv8AfE0mna9NoF/IwW'
                . '+hM6b+PnUbgeenyEn3Ar27VvHGmaNqVlplzGxN86xRyJgqrFtvzenJUf8C9jX0GFzGFWkpz0YqtL'
                . 'klyo+Vvgzp633gGyt9Ia2j1yfxbvhZk3SMkUEO0dPuhpSeeOD3r6y8c+CfDur+ELyPVbGN1tLOVo'
                . 'pDgNHhd2Q3UZKjPr3r4++AupJoOk654i8tZ7ix+SyhJXP2iQKFcAnPyhSeOcgV6ddeOPHnxS8KXW'
                . 'myaUk1jocsVzcyQlvOuYySioQOC20kkgdRnA4FeLWqxVapFmOSQl/Z1BrsfQWk/D/wAMW8yaydFt'
                . 'ReTLE8jtGD86jhsHgMMnkAHk10oRclFHI49a848W+PrLS5fBmn6ZqdvHDqc2Gt5mw2xUYRlmwSoW'
                . 'VVVu/Lc4BNeY/Cn4mXelfE3UtN8ZeM4Ll5bZrWcuxit0ubd2TCu+ASVjBzgZLnOCOeilXjTVkaV6'
                . '3v6n0q9vkZxkVwnxA8TRaBJp9lFqUEdzdXdvGbXGZpYnlCsyDOcAbsnBwM102lfETw3q2vzeF7d5'
                . 'vt8Nqt4yum1fKZI2DZ6f8tQMeqtnHGfl39rHVr1fiJp8djezR+RpqSxmJyNmZJA5GPZRk+graeK9'
                . '33TKdRKN0dt4M+NUPiPxBNYnTruGwso5fLuTO0iskbKCXyfmJDAkkkg7cdeYvHfjxk8cW9rai31P'
                . 'T7rT3t4YBGZM3gfduKgZIUxpkgED2618/wB5rWo+Db+EaLdmOaSwV5pUYskqXMKPjYeAQrKvHXb6'
                . 'YrqPhr8VLHwroN3ZeJ7H7RHDuvdH3R/N55BVwHwcA56/Ud6xWKcvdkzlddyi0c94rvdO0zQbvwiJ'
                . 'Jro/bobuxZ02GFWQq5PqThAOowSQRWPYiaTwlqFodYt4glxCwtAuTdkM+WLAZBUHgngg/Sm3Ouab'
                . 'rFhDZatJJFMg2pdLgt8uRt5x8vc81o+ENJsBJqUsivfXNnaG7soohGVcp082N8Fl6fKvzHsDTlh5'
                . 'fHujw8PmdOtVdGekkZema9Z6dFe2t/pxE0yGOLczoYW3Kd+O/wAoIwezZ5pYvE7W0YjjfenzEDJG'
                . 'ARjt7H8s1FrFze+I5BrOp3H2u7kkxMxO3CgZRR2AwDgDpj6U3RNDsNVu3aU+VbQrvkbOcLjoP8+t'
                . 'cToqo7RPYqZjPCU25SsjPuVk1mffIq7GPC9APxPQVi6j4XdpmgtmUTK5QoGDKzA4wCM/p1rZtrvy'
                . 'ZZFgkIXBAIb1B4+nNaGhJMupQXltb7zBJHNjg5wwwP0qo1p0NIM8bE0qeLi51VuefvHqOntslgdA'
                . 'OOnapLe9vhcQyxK4ZHDA7c4IPHFd14zW3TWZ0hgCQyOZEU4OFJ4Gfp/Kn+GbeG7cR+QAw6YHWiee'
                . 'ThS5nE8mPD9OrUtCRP8AD/4p6tpvjGxXxdeeZpE0yw3RW3U+XGSAZUCjJK/ex35HfI/T+z8C+GL3'
                . 'wRZ23gHULS7s7mBSl1bzLIkinkncvG49z+HavzB1jwAzzPd2iutuzBmAHKevH6j0r2r9nf40av8A'
                . 'B7W4LWd2m09ZVh1C2c/LLFnh1HZlByD746Zrmo5jh8ROPN8z4bj7hrH0cMsVgZNOPTue2/H74PXX'
                . 'hHwLbTQQyytPdBrooybMFGVQQDvJ564284znAr421rSHtshgQIrgIpxxz1P6Cv01+K2kJ4u8P3F9'
                . 'DHFdJeRK8TFQdqcFCrYOOMAgccmvhj4neFn0y7kh2AIXJTjoB0rfEU/Z1GkcHh9xhDFpYdv3o7o8'
                . 'bvZjm2R8Bugx3I9fWtbwdNbTX8sM0kUS3dtcrucAbmERKgFjwS2ADx1xWdqUcduo3A7ycBgOhPcV'
                . 'kRCcXUaxMFI2kZPBORx+ANc/LY/oHDV3OKk+p0Q16a1vYrqGSRJI4hGh3c4VNpGeOMD8jitS817U'
                . 'rvWrS6nuWiuYzHL5kmW2tnII6kYG08elcrfSxSKDJCxm3nce6kMM4x2xjrz1r17wnBp8/wATvDum'
                . 'eI7SC+s3jt4wJyrgtLCu1sgkFQ23jPBBHbFZODPUVboeO+CZZRZTQqwRWmOWbOB8q56c5/wr3H4W'
                . 'fFaTwPFqf2ewF6xgtI4reIMsRCSKJG5+7uSSR9x7g5xXi/hizgfwa95YJNNqUV9O06LjbFbKkG1z'
                . '9Wd/++a2Y9C1GaEvp0Vw1utqJbyTY37kmQoASQB8waMjGch15JzjXFc0cVNruceStSyujB/ynbeO'
                . '/Gcvj+/e+zb2lsschWA5+ZDO023PruIHbOB3rhtdvvC8Vpc6fpfhdhqF3LA0N2Lp3ZFEarKojHyn'
                . 'dLkgYyM45xXunw4bwnovhLU715LebU73aNOk8uOWNJEjglS3VT828tIVJJ/5ZnGCpJ8EjstV8Vak'
                . 'sz3cn9pXkjXTTvhFR1IZ3Zh9wBdjF+Mcj3CoqUXzM2x3LVjyRVmWR8Q/HWjaxa63/aN9ZzmBbVpy'
                . 'u0SrFtj54w+PLCk88oM8io7j4gX2ueKotZ8SXc1yBbT2RKBS0aSJIvyjIzgyscE89MivS/jL8DPF'
                . 'lr4bk8d614qS/urSOM3sPlssaAsFJiOegyuRgZO49eK8Y8QaSlqtnqFnBLFa39uskRdtxl2HZI4I'
                . '/wBtX47dPQnts0jwqinT0Ze8RXkVxp2iwRQ2oWG1bbLBGUabE8gDS+rkL1H8JX0rJkgeaS2toblb'
                . 'kMgO0E5GTkoue43dOmc4z3uaDpF/rszx20Y8rTLWS6uXkxtiiX5mPvknAHUkgVlTCbyEnhUlTJ5a'
                . 'MOhYLn8uamMlz6nPUk5J23JZbaIW4tpJDFEjuSzKC6vglflyCcFcHoKxLDVdVRvIt5ZknckSBGId'
                . 'zggrnr0Jz9a7/UHWTybi80d3eSNftML8EnHLKwOQf/rZrM07RrG01d7+0811JWREkTLoO+4DvyP1'
                . 'r3qNKVFOL1ifK5jUp1ZqpDSaKoF7aWj6fMbhYIyJzG5O0sRjdg98cZ//AFVlQ6vc2BeR1eMSDcnO'
                . 'Pk6AY9x+or6C1eLwr9oXTor+DVrVolmW7ltHhZnPWJkfPzAnqpI46npXIePvBum382h39slqn29G'
                . 'kt4Le4jlkYllVVmVeY8EZwwzgH61jThQoJ1b2vtdCxWKrY9QpNbM8qkiuY7RbxXZA+WBPdQcZ/PN'
                . 'PsdSu4zhbhumMggHFegap4ajutJvNZimijtrKRbWNWXPmhVA4x04APTvXGRXmnrJtLIp+mK8aFaF'
                . 'Zysj0MXSqwik3Yl125a5trO6nkzKzNESccDCkfzaui8CIZL5I4JY8543jIIrl9S1jSVMEUytcQtk'
                . 'njlSO4/Our8J+JfAOmXEd1evdYB+ZYgc/wCFeVmVCr7JqnF/I7snxFKnKPtZarufQbeH9Ps7W2u3'
                . 'iWRJotk25eGOOa4jxN4Nsnms9R0+RdzytYSgnowG6Bv+BLuT6rV++/aC+GI0ddP0jwjqlzMqY86e'
                . 'UKM+wya4bUfi3falBNZad4ft7e3uHRmZ3yyFWDBlI6EEV8bl+WZnCfPKDS8+x9ZnGKyvGYeVDmTU'
                . 'lb5n2x8JviRBN8J7Ox1ZjHe6XA1jtc/MVQAKT+HH4V80fGjxPbTXjlJNwLAhh9OePyruo4LzXrXS'
                . 'dV8PBlh1mBLl2Q/LHIB+8Bx0GRXzp8WfEE+qeIL6FvLDW5FuPLXA+RQCcfVTzX1eV5rHMGqTfvR3'
                . 'PwfJfDSfD2a1cX9mTuu1mcVqepfaJlO75VYAe5xn/P1qAvMcyKi7IgCTj0PX8qquIrmMIAyg849+'
                . 'f8DRcXE4RbVidvRm7tx/9ava5VzH7HhV7KCiXNK1H7N50rwb/LzJG2cfNjBx69f5V0XgjVodA1FN'
                . 'RSzhd7YsDBcIXjDY5BGRnHUe4rm9Ph83UYrS3RpBtGAwzzjA4FdBfW9vpV3f2t1ayxXbbDtJICfK'
                . 'dwKkZzyAPoeoNYVXeLseth6fM1UZleCp7mK0OxA8BuGEi/3gVXIJ/u8DNemL8RrPQPhfaeENIt1a'
                . '8uLxtQ1OR4yU3IzKsRz975VRuOOevp5T4U1W6sbSaG2ODLIeSM44A/wqdEa4V/OmwrPtUKcZB6/5'
                . '+lXi1bETa7iyOUXltBeR6B4a8W6na6PNPp9hBPeHU7fVJJGDAHy2JRQikADLOSRzhiBjiqsXi++8'
                . 'A65fRmytZ9M1qFzc2rwgBhKhDrG+CYwCR0IzsXIIHFPw5oFm0GqG38Ri3uLLTH1G1SJQwllQgtCc'
                . '4OQgJOOmM9q5pdQury626nI7iRxv4+bkZyM+vT8qinzU9UdVaVOs+V7o+qvin8QfDfiX4UroPhqE'
                . '3n9sRSQ2Ch13eTb5YykE78YiIGRuJ/Cvmi7Gk6v8ObWb+05IdS0jUHgNtLLuV4ZQzZiT+EKyc9AS'
                . '/XpVK7vpo9O/s9Wjhjt1DK6rl3Ks5VSc/KMu/TjnkHAxiWcL39ybWJ0j3o8pMjBR8isSMkjk4475'
                . 'wB1rsTbVzwcXV5pvyPcPAGg2Uv7PPj/XrjAuZRZrGy8Hasy5XPoeeK8JuJS4O05BPUnv04/z2NfT'
                . 'n7Ouo2Os/DzX/Bd0qtFqthNAkbdDIPu49Dj0r521Lw5rGm+J10RtNluruOUIYIgSZD22/Ud8elYw'
                . 'klNpnm05uV0EOqSSaZDa3F9K/lsQquQdi+oPXHt61O+uzWFuLjT8x/wF3kAyB7nk5P8AkV6z8D/g'
                . 'Xea98RRYeO9HYtJaNqEUU2SJDv2neBwRn+HpyM1y37R8HhPQPFs9n4ejNm9tI1nLZJCqRxeWduRj'
                . 'GWJGTn2rvwGe0sRjfqFPVxV2zyc2ymWGw6xc38TskctbeIr4RSSyxw3rllKyM+1QfbdjJH9K9J0H'
                . 'R5B4Mfx1fWyQLJI9jpkeQZGOMSufQLyB3yTzgc+NeFdK1jWby205SUe9mWKNpuApZsKT6LkjnFfT'
                . 'HxOuBbjTPCRMOzQbCGzdLf8A1QkVBuK8Dqc84HUmuTiXMKlH2eGp/aevojThrBxxEp16n2dvU8n1'
                . 'C6ku9NtvDkTEKXe5uCOwJxj6naBVK88LW1zYT3BiCRWcRlllxhYk7ZIHfoB68V6D4H+G+o+ItQWG'
                . 'wgEkty/mO7fdjToCT6AfmaZ+0y+jeBtK0r4Z6FdI91J/pmqlWBbt5Yb03Hc2D0Cp614GFx0KuMjg'
                . 'qGsnq/JeZ9Hi8vlDBTxmI0S2835HgWtW8K20JiO7dlh6g9x+WD+NZlnDKDlztUdycVNeaoVhEHUp'
                . 'yvGcV0HgvT/C2sbJNUvZQSQGZvuoff0/GvsMwn9Vp81ro+EwNNYmpyuVrlzwz4b1DWZVjsIHnJ7j'
                . '5VH4nrXo+mfCfXCoNxLFAD1CDJH4n+ldH4a0bRPD8KXem3YvYzjAXBx/jXYabrsl78iW52j+ELki'
                . 'vzbN89xl37HRH6VlGQ4SMV7bWR3vwZ8jw7oF14cv7p5/JtppLV2Hzbz8xT88mvDNZ8OaTDLdahNo'
                . 'mnRJvZ5by8dmVmPBJ3tt59MY9K9es7/Urazl1m208LaaVE93dSucfKiltpPqQOfTpXyBres6h4kk'
                . 'F74g1G4nmeYqjSn5dp67R0XnsOK5uDKFSriK2Jl9o6OJKEVCnTg7JHQ6j4g8EacXT+z4tUkUnZ5V'
                . 'vHFCOefmK7jz/s4964zVphf3Znh02GxVuFihLYBx33E8nrxgegFU3VCCHyRgY55BHWpJJhM6KrEA'
                . 'dzz0r9CZ4FCEabsi34c1SfSdXiv1wtzBIrqSAQCpBHB4P4g12PiCODxLBZazGt8XdpYtQu5ySk82'
                . '4suCOnyFeCex9yeGuY4Y5o5yrb15x0yMVp6f4gujDc6fDMUt5JhcpbhmWNXHGducdDjPXFY1Ivc9'
                . 'zC1El7ORkaTujsZJtwC+btPPPQf/AFq0jKrRhLdeSAu7HC5PJ/Sq2gGQ6ZOkVssjebuywyMADire'
                . 'pvpWn6zdW2kXkt1YrcEwTSRBGaMDglSTj8+1PFxbrSfmc+S1IwwFCL6ot6noF5YeErfxa1+DDNfy'
                . '6d9mI+ZVREYOTnoxdxjH8HuKuX9xpItLO9j0x5J7ixIkAmdDbXsTOhOO+VEchHTL47ViXOqXl75t'
                . 'm4kmgUGcJtG5SFIVs43YGc4ziqtlDc3++OBFVoYZZz0HyohY8n/ZB4/D0q4x905MRUlCrJpjZL8S'
                . 'rucjJznB4HWmG+tobWCNLfNzG775QxwyEAKuOgwQxz/te1VIkW6VgcBA3BxjGR19+a2rzQdIXViu'
                . 'nahLeWfzyklQrAGVgq5/vFAjHjgsRjitNErs86tVko3W56Z8L/Deuz6S134U160a48zzPs8j+XMj'
                . 'EYOBgg5+oHFdbZeH/EdnfpPrFs1tfIrMs0zKrPzk/NxnqT1PfGeBXlPh7VW8L3yXGjauZFiI4I2y'
                . 'xezL0Ye4zX1T4K+Nuga34Tl03xHYr5yRFkEaK6z4HOA2QD1I447c18fnWOx+Blz0oc8H96PZy3C4'
                . 'LGwvKXLNfcze+DOsG31xvGPii+xBpunSWDyPgY3SiTbuPUqMk/7wFeE+J/grrfxP+IOq+JLE/aba'
                . 'TUrm++0MjLE0UjsylyQMcEYHUkHGRgn6F8G+GNc17SbbxN4W0m2xC+IbW+ZFsoLdg37yXccuxbnu'
                . 'Sc5DZrpm0EeFtBnWW7e6uLqQu742iedsDcF9MAAD0A6V8dQ4hnlNepiaT/e1NLdkj6CvkmGzVww9'
                . 'R+7Df5nytefAqfT3e4jkur6O02NKYIjEqsRxwvzdRjrn2rE8QXcCXUF3qVw3m24EU6fMxlVQAmQR'
                . 'yQOOcfcHOSa9K8Y+JbuC/kgsPEv2S4I/eKkxUMSc84G3IHvXk3i/WLyeFl1XxE10nDLG02Rn1475'
                . 'r6zBYzEZklUxUrs+QzDCVspxUqeFgvZnSa9+1Na+EvDknhz4beD/ALJcSQ7Tqt+4eYkjG8RKNoYH'
                . 'oCzAYHBr5o1DUNR1K6mvbyeSaed2klkkYlnZuSxJ6kkk/XNa+pyRSzspzIgJORxj6VQVrVnKCFcj'
                . '/gWK+tyfDYLKoOdGHvS3fVng5tiMZmc1GrP3VsuhnJYvcAyMTt9fWpLJ7jTpDJbb43J6p3/DpVqT'
                . 'zt4a3cBujx9m+lelfALSfC2veN00nxXo63YubdxaxyEhRMuGycHDDarjB9fxHr4vMqVHCzxMldJb'
                . 'Hk4bAVK2KjQi7N7Mw/BnjXWtOv0FvHHcKuC8ZG1Svvjj8gK940n4t6DPB9stfDc9u1lC73YXbtDK'
                . 'u4nf+nTOSBiuS+ImiwHxBc6f4e06C3SHEMUcUYVAR1bA7ZPp6Vi/EO0j+Hnhaw8HByNV1ZVvdRJI'
                . '3RwA5jj+rNliP9le1fE4pYLOOR+zs5dPLzPusDTxmVyknUuo9f8AIz/Hvxu8beNVbSnv20/RQxCa'
                . 'fa/u4ip5G/HLnoTknnkV53K8jSKgBZcgkdMfSo9RvDOV28Ii4XH3sZzz+dPW6tzp6okB84E75NxO'
                . 'R246Cvo8LhKWDp+zoxsjnr4mpiKnNUd2RGTyz87Z3NzinK7qPLYfeIZfpznFQBTGUSRQADgj61bX'
                . 'yZVuOob/AJZEn7p7j8q1auwpPUkmujlW8rdtTb830q5plzGljPHMvzAqyMRzk9B06c1mvNI21FAP'
                . 'ABb68f4VbaZkjRSAykLux/Fgg8/rWU46ano0JWlzF3wpOIbSXduVTKQWHTlR1pbyILctJbwgyyAK'
                . 'EIypPcj8KZ4fl09dDuoXjuDey3KhGUgxCHYd4ZcZLZ24OeAD1yKfObu3naSVZIngJD9mByeDn8aM'
                . 'VpWl6lZPaWW0U+xUBuvtYcbJN3yKrdAPSlu4riKCHz4HVblXZTtwGUPtyD35BHHHB/CSOaNSPOiR'
                . 'gy7gsnAkOfXtVvULO5n8I2OoyzMyveTW8cRfKxJGqMT9WMuRjAGD1J4KUpNWYsbRpxV07yNXR9J8'
                . 'N33gXUXnufs2qW1zvhk27hJF5eBFjjBZmHPqBxWTAkem2BnlfaBk57uaqaRavGGeVyMjaoyenXJq'
                . 'lq+oG+uvKiH7qHge59TV21sfL4mo4t3Y6zvHivRduPv8MD/d/pXrfgSTT7iG3RLuaO8uL1YIo4iN'
                . 'pyA2eemAGJ+leLCQhizNXcfC5S+oT6ldXRhjsV8uI+juCCfXgYH/AAKuTMsOqlFmmU4pwrLrc+27'
                . 'v41W/wAOvDlpDpkGi38TQKtxHI++YP3wuQFHJxjnj0xWdqXxFv8AxXFHBp0X+kXrNZ6bET/G4wZT'
                . '7ICefUivnTXdZi1oR2zywzSkrF50ICARDHG3AAPHXqePx9K8LLNo9rP4q1ZjFLLF9m02EjHlL0L4'
                . '/M57mvzHH5JhcG41Iq8v1P0rK8bPEzkrWucj4k8JaXb6jJcXF5fzNE22SUOI1fHHBHvn8q4TxFce'
                . 'FrRWWDTXkkxnzJpix/EY/rXefEfxdaw6UqqitLIdqqBgYzxivMpdHtGgF3rerCPzE3rCvLsD7dK+'
                . 'gyxSUFOq2cmawjzuNJK/U4TXdQ84kxW+2NeqouAKyLCSRpx0A9B6Vp+JrmGa5FvZx+XbxthUPX6n'
                . '1NVtGtfOuWP93+XevsISUaKbPz6vTbrPW5dntFKrImRyD+Na+j6nd+F7zSPE1qQJLe8WZFzgsqEF'
                . 'h+IbH4Gq1zEWeK0jHzSdB9eBVjxosdrrFtoMJBGn2yQsBzmQje5x67mI/CqpP2kI0pa3v9xnGi51'
                . 'XNO1rHq2lfFnwZomq3viXWy2p36757a0gXMck2cqHc/KFHXjceOnr5H458Uaj4x1y88S6zdLPe37'
                . '+Y/ljCxgcKij0UAAD2rBkjmiHkuMumRxyBSQRTPPGuN25sDPJNLDZbQwlR1ILXY9SWLrVI8knoMa'
                . 'TKCLdkE4PHJpI1be42MFXBKj+tOlGHZiVXJH6VE7kqXyPmJBwetdqRzruWp/N2eayfK2VUjkZFOt'
                . 'ZXjkeJuCRkEjjpxTLcyBFjeTKREMPQZPP9KfJMHmZyNvyjkdM/8A6qaStc3juWtNtBNK6Oypj5l3'
                . 'HGSCBt+vP6Gte8so7WOaCK4jWJpQQT0bAJGD9Caw7SffLFBI4WMHllGW56n9BV4Tpcq0KyNhDlAw'
                . '5GOPz6VhUTep62GnDk5bak3hTWbnRj9osljactImJEDKFePYTggjOCee3XtSl7mUyrM4IZgo5H5D'
                . '8Kz9Hkjhjklcbx82VHUADOakv5rB4I5EO53fOM4xxz/IU8RFyrSXmZZVWhSy2lJvWxovYrG23O4s'
                . 'zNlmyADjAAx2IPOe9UGnmMwt1B2Jlgv8JzgZx69PyFSm5kEZ3NkqOAD0OP8A9VUft6pKVdMYPGfT'
                . 'r/Ss3CaZ01MRQlFdCZbpoJHilAdFGSCcHHt+tSLa6NendDdNaSN1DDK5rLkkkmcz7QR04/OmJI4L'
                . 'Bujfp0rdRdl3PncRTp1JO2xryeH7+NdyRJOg6NG3J/D869Y+DPw/j1270yC+Jit5LjzbjPHUnOf+'
                . 'AqPzryHTL2/gxslJDPsUHkdfz7ivTT4+n0Lw1Z22hXJju/MJnZGwUIUZGRzn5sfnXl5tRxdel7DD'
                . 'by69jbK5YPA1vrGJekfxPbtb+Gng7+3L5bLMMFuEVSOfmxnrx/s/nXnHi7VZfDkrWxvpJoVV1VV6'
                . 'M38OB9RXL618X9W06ytdOs5mlvNnm3cj8jzGx8ufZQoPvmvPNW8e6pqTq+oyLI4JICnp9K8LLeF8'
                . 'fJ81d3S7nvZlxjlsYqOHVpHWza4l5IJtUVniXome9c9r/iP7XfTXoZVXaEVF6IoGAPyFYcnihWG1'
                . 'lkXtwQwrOlu7O4JZ5QM9cAivoKeVyoyvKJ4FXPY14tRe4jTeYzStkljWp4d5e4b1GKxTsxmCYOv1'
                . 'zXTeEbTMck9x8sQBdzjooGT/ACrbEr2dOzOOhUVSWgkl7Na3zXgP7yKTcgIzkjpVO9u7jUbxtSmk'
                . 'LzyOzyydOTz1/MfhTNS1MT6lJePHgSMThRwoFUlBad0LYUgkfSvSoUY+zTt71jz3VqUsRd/Cyw9w'
                . '7lXY/MBjDYAqzJc2zww/ZjslAO7PHPsaox3SoWUwI5YZLMOh71Bu3zB8HZ646U9j13JksqyMDl14'
                . 'OSuf8+9Pkt4k2tFlgwxyOKSSeJNijnLZYseSBU0lzHcsgjVvlUcds+1S27FRUebU2EsVisCjIvzR'
                . 'fN3Ocg/z/nWPeRmJiuMq4yrY4I4q8l1MoDyGXZkZYDoSOQD06Cq1zJNcyxQvKzLEAkQPGBnP6mue'
                . 'KabbPRq1Kc4rkWxHEFlEabSrA4JXrn2/SrMK+RcMk6lhjB2nufX9KrZe3YR7cPgED0PWr0wtrkRX'
                . 'SEbmUeaAemab7hR7rcoW0b7GmTjbnJJ6jA4oju2FrJaLEhLH5mI5AyOB78VLpvlBvMuPmjjbcIx/'
                . 'G3GB9KbKLiKWS9gi2KckHblQea3qr95K55eCf+yU2uxueF9IF3dRS6heJZQuwCSSOqrnPU7jjjqM'
                . '4FYt3bme5kihw/zBQyjAJzjj60j6rfm2S2mnEkIAypUZ46c4/wA5q9od1cwXO6AoGG5FLKGGGBU8'
                . 'HjOCeeo6jBrKMG9Wb4itFQUfvM6SN7G48idceWdrIfXHIPvUZBeY46c8egq3qUTSSsxIY7skkdST'
                . 'V3Q9Bu724RI4mboW4+71/wAK0cbanDXxUKcea+xNoljcPC9xHFvMY3hcZOdp5/T+VYMWpgR7WJzu'
                . '3Y75I5z+le2S6LJ4Y0G1vLW0JnupfvqpO1VOT7ZJ2iudj8F+F/EpuNSmspLEyzsFS1cjnPzYBz+A'
                . '9W9q2w9dUZPnjpbc+a9tHNIe0pS6tW/U8tnu5bqTbEJJJJDn1LE89utdVo3hC30+xGo+JbFp7i55'
                . 'gs2LKUHZ3AIOT2HHHJrYutO0nQr+30rw/aqty7pG1w53uxz8xz2GcDjA9q1vFU9j4fh/cy/ab1s7'
                . 'pnOdpPUitcRVnWtGL5V1HhnTwydSa5pdDl5NFaQEw6TbW6dgsQ/meTWVfWMUKndFbsR22DNXZtWv'
                . 'ZY/OvrgYIyA7lR+Qrn73WbIkgkSH0iQn9TRCMNldmknXfvS0IHFpuJ+wISO4JX+VX4Nali0qSxVT'
                . 'GGIBIHVc5xWDNqdvnK2NwSfXAFJa3ou5TD9lMGBnO7OeaqdCFSznHYUatRXjGSuzVhltQXaYbg4J'
                . 'GB0NRHerhQc7gffFOCxRS7JAdoB7dKYvKs6vjaQCK5ZOz0PoqcbwXMhkqjdmM4A6mrGIGtAdrDng'
                . '+lNFszwGVyDuPY9DSyXAitljWRskHK8gUJ3VjVJx1IGki+Qkcjr6Zq9bIgAlV1PzZPtxVIJ0IwVB'
                . 'ySeashCqB03bW64rKfY2pb6l7TRa/bVGoFhG2QrKfunsfzqxcSwXIkt0hwcho9pzg9+fQ5qK3aIp'
                . '5LhXUnKnuDgjFKLKPadzujZ4xnBPHpUNpHTCGum5WittxZGfa44HfBz609luI7lpCqq6gZG0Ybj0'
                . '/Kp47AxyLhy6uw8sopIbnkf59vWtTTLG2ub0WxmwjZOe7YOcCok7bHTTjBQvPSxmaHYRzIbqVSyh'
                . 'ygGOCcD/ABrY1O0jubZoYG6DG3H3hWf4fldbGSPkr5rHGeAdo5/lWoio+9Ch+ckg91p4ptVXY5Mp'
                . 'gpYOC8jnL3TZIWS3jjZl2hm+XGP8BxTLO8Fm28D5gxxxV7Uru/3ywxS/IwEchA6HPHP0GKxQsqbW'
                . 'IJzlsnqTWsHzLUxxNOPNYvPKZY3mf+JwACec/wCFek+B4YLi6giEqP5q5yB1xj5TXlME7OuZmz8x'
                . 'P1/+tXY+DdUmtryF0Pyq4bJqvhVj5/N8O6mEmobtH2v8RvA3h6H9nC916K5htb2wMV5ZyuQNz7tp'
                . 'jA7llZ8D1we1fLGklrLTNJlV2VpHYkdiAob+bn8q7X4pfEDVNd+FtjoAuMQQX3mtGZMbvlKqQO+M'
                . 'n8Ca8+vbj7PDYQqcCK1km/Pdj9NtZzqucoU13PiuAsqxGX4DEVMXLmblJryucdNqBbWJL+SVV23C'
                . 'hGYcDGX/AKVR1nVCYX1W6XemcQoejH1NILdrtRHGCSTJKfoo2/1qHxDp00PhuNyjAqRnPfNdE5KL'
                . 'Svu7H11CipqT/ljck8JW+m61PPqPiRftCIo2LuwAfTFdAbXwlODFp6+QwGNoGQK4bwoLm9Bson2I'
                . '3zO3+Fa1zbtpd0VR2254z1r3KbVOC5UeW25yvIu6n4ejKb0kjYAcZHP6Vy5spIrpUgKbiSOe9dTL'
                . 'fNLZEAgHGDXOly05fP3aHJT0ZesGpIYLrMghaII6ZAB79P8ACpVkjIw8BO5skg/p+dZN9OZCHXIZ'
                . 'SeR1BrpdFgtpNLSUuXubnjZ2C9P1JP5V5GMoqk+aJ9HlmKeKfs57rqNgliiiaZtwBXhAep6YqgC8'
                . '826QZPQZ/KtiW3t/s4hC4MLYwo6nJ75rKuIjbAOM8njI/lXKpXPYqRtH0LNtEkdqXEKyYblfXHUH'
                . '/PeoIpCg3LGUBGDjoKsadc+SzxzsAkvG49CatRWsdtcSxXCCWIruBB/hYcEUm7aMcYJpOL+RVR/J'
                . 'dN+TvGRgdK1Inc+XciLcMrnJwBnj86zGRYVUNgnOUOc5Ga09OY3HlQOoKSSLuU9xnFQ1dWG6ksNO'
                . 'MzWnt51tvJsB5hkkLnvg8Dbnt09aqT6dfE/amjWFI2VWUuckAHJz15+tT+Ib8W8zJbM6tHzuX6AE'
                . 'f5HpS2LLf2Z/tCaTzIVZwrE89Of06VnBSTDEVFWg76NGNou37I+T1kIP0wK2rYNvZkJ2qu5R3bH/'
                . 'ANbmsbRAjWcnmE4DsR9dorTGWZY3cgKNp5rTEx/eSY8o/wB0p+hTks7m7knLSAJIw5A5yD6VS1Cx'
                . 'O0W9uGIDYye3rmt5kuFBkgRgVGQ3px1qkshlWSSTGNuG9Sc9qzg2b4mnFWS3Zz1/bLaSqqDkqBtz'
                . 'yOK0tE1RrI+UyqcH73pU2oC0htfPuxjaQCQMlhmubF9ArExk9Thj6V104Sq7Hh4+dGiuWo9z0ibW'
                . 'JdV0+3hBxGLoMcHjCgkj/wAeFW9bJNxeqDxa2awjj+IKFNcb4Lmnu74ieYtCrgKOy7sAke+MV0tz'
                . 'dm5hvrno1zcBR9M1MaEo1kn0ueS506eEkqeik0jmrK8s7bU7a2u5vKE0JRGPC5ZgcH0zjit7xDYT'
                . 'W2gzWMk4urSRT5bN/rIscgg9x/jXKahodxqqy3cWCtvGqBR1yQT/AFrKbXNXntE0e6uW2xZ27uv0'
                . 'J9q6fqU6rhO+go42FGE4W1a3GeHL02F6QxwDwRXS6pcxXfzcbjXHtFcLKJgucZJI6Veur7y4hJnJ'
                . 'wMV617x5TxlKyv0NBZXMZQZ9KhS3mLnZC7E+imodO1SSR8Dy16ctXRQTFlBa4J9h0pRpt6kTxNtE'
                . 'jh9Ws7u0ZjLDJEHPyllIFb/hOZDpQlkPzRyFOn4/1rau2h8llbcVPXIBB/CsK2ubaxuQtpHGVmYK'
                . '67cYycZHassVQ54Ox1ZbjVSrxctFc6N7fzFiSFV5G4oMYPqeeao3lnPPeraxqAqqSo6ZIHOPyrUj'
                . 't/tLK0EqRvgDklTnjt9Kt3MUVgsd/Msszxk+VuYc5BBz+BH5V87rDc/Qrqqmo9Tj7uO4ghS1uIyN'
                . 'p3LxyFPrWlpN9awQ/YbsfOzfK+BgDHGT+FXL5Ev7eCZ5V8yVipQL9wD+n+NVbvSY47Tz4Gl81H2y'
                . 'K3p2I9v8auNRS90mph5UvfbI3sZJpVmhjZomDEN2ABwf5il04yROSDu2n5cH3zWpbzfZNBaJ5CC+'
                . 'di55OR2HpVWzsrgBGWJjyccdeK2SvqeZiK7l7iC5cvI11cIHUMXZTyD6cfp+VP01biazkbE+PmLO'
                . 'MscEdhV7S7TLSpOjYXGV3Y7gj+QrR0gRR3FxGsYXewYquMdMZ470oqPYynVqSWrOV0Yn7I6rknze'
                . 'B26CtOBRtV0GWB5JPJGKpeH4Q9rI7LnMjKOcc7RWr5KwyCaNiV+6R3HrUYn+JI9PKJJYamn2GTrK'
                . 'UGzIUjbknHOf/rVSuYQAXJHXGemT61v6fpsV2jEsykEYO3PGO35mqGq6TdadvYAyQYVC5HQn0/L9'
                . 'awpS15TuxaSjz2Oe16ab+y0D27NDI4QSAcBgM4zXPxWlo+VYsGAyQBz9K6jUL2XUol0eG3dYrZtx'
                . 'G3CArnB/HcawhbZm+0ISFBwG/vH2/wA+le9QiqdNeZ+eY2rLE1230NrwwosoJHUnJOck+x/+tWrJ'
                . 'cCKwhQdSzSHPsprMtQI7cDoW6/jS31wBshyPlQj86xWs5SNKiahCHzL2hXaWsFyJCCjkD8lArlvE'
                . 'NtC85ubYbTnP1p735AwJPlySMfWq09wJV6/nXoUnamkzkrWc2TeHbSHUr5IZbnyUKk7j03dh+dY2'
                . 'uILXUJrFZlkSByoZTkGtrQRtZ59vAIHH6j+VZ+v6M9tJ9tjX9zNlvof8K5VV/fNXOuph39TU4rW5'
                . 'm20scTh3ye9bVvq86oPs9sT/ALRGaxdOjV76LeuVzwDX0Z+z3+z3L8eZ9ftjro0aDRrLzIrhowyP'
                . 'ctnYjdPlOOcHPIoxmY0cuoutXdoo48Fl08dNQp6tniTa1dxkm5PyMMY21mXFxBJOJYzscEEDGQTX'
                . 'W/Ej4f8AiL4eeILrwr4psvIu4iQrqcxyjsyN3B/OuEsVAuXifBI6ZrXD4uGKpqpTd0+oYjAywlTl'
                . 'mmmuh3+laqNQUXToEWIYcAdWxWncXF1qM0UAT92OViA6/wCRiuH0vUY9PutsqeZE/DKensa9J0u2'
                . 'h8m3vGK7hGrY7ZI5ry8fRs+ZdT6zIMeknSkr26hpejrBvlu4yrfeGTkYP+FZWs3scmoFLJhJwASO'
                . 'V3Cnarqc2o3DWdtIywL8rFTjcf8ACpbDSPkDAbUzyw6msKVPkV5HTjca67tHYr2OmSzyiSUl5Dzk'
                . 'npXRRQJbIFUdsE+tJEkUC7IUI9fU092JA4rY8t9iaNMDcMAkfn9aaltDG7SRxhWYAGnK42jmnE5G'
                . 'RTt2Ju+pxvhh8Wrx+WCWlOGIPBwuOa1kt2KbGkZyG4XHFZPhiGeS2Zkc7VlY7ffatb9qpjRVYDPU'
                . 'n1yazxCXOzty6clRhbsalr+7jWMHGAAas3i29xbmCTkMDjNUDKYkBA+marPdFmBz+HpXEqb5rnuV'
                . 'cRHk5H1Kep6FLfyTrbzvB5yqS6jPPp/9auU1K1ks7yPShIriEDp27nPvnn8q6661T7BaSXBI+VTg'
                . 'epPQVxSSSP5l5MxaSQk7ia9GlOpJWPlsZQpQafUsTXCx454Xj6+tZ0920nnSjhsbR9ScCmSS+Y+C'
                . 'eP6Vo+HvDOo+IoLxrCPzBYWzXsy55ZAwXC+p+Ytj0U10z5aEPeeh5kOfEVnJLZaHKzXQQbWNRR3W'
                . '8kDJzxVjU9NdQflJwc59ahsrQNgNwD0rui7rQ4ZaSszsdIsIv7Og2vgkZY9Msef/AK34Vqf2WTbz'
                . 'vcxB4FXaynoT6D86peEpJGszBNy1sSFXGeCSQf51sXE7MpiLfJnIUdh/jXj104zfc+swc4zpqKWl'
                . 'jhdQ02Gw1KIwRGNSAxGfc/8A1q+uf2dPE9r4R+H01kHRJNZuJLmdj1KodiKfyY/gK+WPEDb7iH5e'
                . 'qgD3Oa9Q8DPqM6afodmSJZ1+8eiKxLbj+DD868riSgsXgI05vTdmuRT+p5nNwR2nxw+y+KLQw3jm'
                . 'dVVjbyucvA3+yfT2+tfKt5FJZXrrMuyWFtrj39vavsHx98OvDkGkwnQ/Fl/cXiR5lklXdEW4yMel'
                . 'fN3izw688zwSMkV9Bwj9FlUds/yP4H1ri4YxtOlS9jF+6vwOrifB1K0/a21OXMHmfvAcg85ro9F8'
                . 'RSJYSaVLlmA2xN329xWRpcTTWr200bR3Ns3lurenbP8AL8Kese190XDoQcdxivtHyVlbc+Mj7TDy'
                . 'unY7DR7LznSNAAXI6104hEI8oDAUYGKyPDbI9vFcLwWUn8c4rZZ8tkk8cV5c2/aOJ9MqdsKqq6kQ'
                . 'UqTuGO9KFZx14p0vIzSxnCDirOMYUZR1zTkkjCAOxyewps8mxSR1qisu7Iz0rSMe5jUm1sZ3gxR/'
                . 'Zszkf8t2Gc/7K1vLHGBtY9SNue1c34UkCaZKCePPY/8Ajq1rxSFjvYk5PHtU1aSlNtmmExMoUYxj'
                . '2NORQUIk5J/KqbWakFUY8jqatxXEbxGGRgpAyDTWdAudwOOtZ+zUXY6JYqdVXOJ8UNK97FpucKMO'
                . '34//AFv51jahMF2W0eAMc/QVv63HLPqUk8ULyMVCKFXPAFYq+HtavJN32CXMjYO4BcD8a6aMVdeR'
                . '5OLnN6dWZu5mj+UYL8Z9q9L+Ft5/ZL3V27+VHJKiK+cY8tTzn6uwrlIvB+tJKsk1qsaLnaTIvJ/A'
                . 'muw8N2yaZHaQXaRyLC4lkVsEE7s/jya5cyXtaLgux2ZTD2VRTfcp+NvCIee41nR4VksZcyMkYyYD'
                . '34H8Ge/QZx6Z85e3NoWSRMZOQSOK+qtfi0nxMtprnhbULH7cEAmWAGEE4/iUgbW98bWFeUeNLDT4'
                . 'bh01LRo4J8YdrdRG3PdkHyMPdQK8zKs9lyKlWWx6Ga5CnN1qTtf7jz7QroxXpQvgTqV5zgHgjNb8'
                . 'ko3kjPJrFbSLRbmOXStQBO8HyZRt79jyK6G4024jMjAblAyDXsV5wrvngcmAU6EXTqGLd27XWqWE'
                . 'K8l5CPoBzXo3hPV7dLu8vY38qP5VT2jBOB+SrXAzfuibvc2+FGRSOxbANTaZdvHpku08OxB/L/8A'
                . 'XXlZhD20FB7Hdhn9Xqua3Z7JP8StZ1iwk0zw7oMEkI5e5eIs5/E8AV5T4knmvJHF3biG5jJPTGfX'
                . '+n6Vq2syvcRaVPeTW9nHF5knknDN2x+orG1xDHK1ukzzImXhkcfP7q3v/jXn4PBrDvmitDtxeLli'
                . 'Fab1Oct7mYvInlB2UAEng49Ce9V2F3cXQJgCMRtXYMA1at3ja6lCryUzmr1qo+0D/ZXI+tfUUKnL'
                . 'A+arUPazu2dFoSCC0jhB+4mPx71qh/XPNY1mzRhVXjitFZD1ZuRyKjk5pOR1TqOMVDoiyWzkZoD4'
                . 'Uc1G0gfYARkj86jmkVE6n1oSd7GbkrDZLiKYyDP+rYg/lVEl45sHnd09DWe1w0F5IJf9U5G8bgDg'
                . 'jkjNa2jss14rNl0jBYbuTx0z71rbVJGDle5k+F7a4ubGRYVyBMST/wABWvQtDsNGtNDmutVEolky'
                . 'A5QeWig+p5J+meMVw/g+cQaVKc4LXDDr/sLXQWmu3lsZntIYJW2FB5yBsD2J54zn0rlzClOpG0Gd'
                . 'mT16dBp1FfQyX5u5IophIiOyhgcgjPFXI9uQmOKr2aLM0zoy5jHmPtBIXPPp2708ybXXDDByK1o2'
                . '5LPciumpuVtCG5URXAZeuauGcRlD3xzVDUJ0iPmyttVeSTWVe6lLFILlbhXhc9OuK6KdNzvynHVq'
                . 'qnbmOghvyymNySMng1JMjW4EiuGRlOCPXHeubt/EdnC3l3imMjkMPmBHrjrWsur6dNbpJbzpOzNt'
                . 'REO4sx7Y7fjWNSnKOsjWnWjPSLL0Ot3UUcK21wkU0bNEhSMKVHYMR94Hnr04xWXqXiCbUZGtNT2s'
                . 'y9jyB7g9RVO+mNjePJeI1vKCGMOM9ehBB5H+Fc/qN95k8kgcfMMA9q8VYaDqOUEeu8TOMOWbJDDs'
                . '1GIIT5ZkU5znHI4rtYrhJISWGc8EfSuJ0sbrtJXn/c7WYuBnBAPB9O1dRFeRwae/mDlfmU9yK9Gk'
                . 'rKxxy25kJd2UUsDIgA35GD35/wDrVzis9lC9jN8r7yOfxx/SugHmuNxzt6HnNY/iK1zcxyg8FSGA'
                . 'PcDNOtTTjcmFRmtbO+o2a3MOTNGACPXHaqN200twsjRyYC/vCVPy9uc1W0q6vbY+RHasWY7V44J7'
                . 'Z9K6TV7N7fS1Oo66jzEfJCkAPzHsDXnxk6clTjrc7HGM4+0lpbc4q0Yreyo0XUHDH6jitSwy88ns'
                . 'MCknFlEiwiUG4fkZ6Zx0q1ZtBDCZWKp8u4ljivZnTdJJHmUa6rtvsWftXlN5meN2K0fO+RXGDmuT'
                . 'utXtml8i2LTYOGZfujNbWm3azwIpYFk4PfihxlFajlUhU0T1NSMOULO33RwKqzXDeWF289Pem3Wp'
                . 'JCohjILHlvYelU1v1Z8l8Me5HFOSsroycr6DL6JZ7iOQE4AGDjoR3/XrWrpUnkK7yMM7ecdPwrJM'
                . 'MsjF1nHqvbnNWlnUKiTurOf4lPB+tEai6ku62KvhzH2J1aQDMxwCwH8I9avy30LxH7PugP3WydwB'
                . '+o6Z4rjftBjzEFD7vvJjOR/kUN4gYF7d2VImOG2oO3Gf8+lZ1VNzdjno1nCK8j0OG60iKzCTXjNc'
                . 'E4ZgDzxjgdDwOenH0ql9qhklUQXCTohI3Jn+vNcLba3BEkiTedh33BQg6Y6Z7dakXW8F5fIjjKgv'
                . 'vUYJ+tTRpSjI68VmTqwScUrHRa7qOkXK/YrmSUMx+8vRT2+tc4LhxE9kzglCdrDrWRJdvPJ57NyT'
                . 'upzSP/rAfmavTXu6I8XnlPWRbsbK+1fUYdMt1LTTttQ9vcn6DJ/Cugm0VtEdtOujE6OxMdxFyHI7'
                . 'j0PqKreEbtdON3qJblYvKTPq3U/XAx+Jqrf6rcXqCASNhX8xeec1ZPO72QXUdwjspmcSxAEYbhgO'
                . 'hA/pVQXSXC+W4VJvpw9XWlW4ijdywkQYzWXPCjE/KPqKxrUIVNtGddLFTp6PUs2crWMxkk4SQFGB'
                . 'AIIPb+VbkeqW88iwyThVD8lj15yB+lcbMWThC2KYLicNuLHJ71yey5dDp+sOeqPSmvojAfs77yq5'
                . 'G3nHpntWPqkepackbapbN9muxvhfOcZ/ke9Y3hm7mudXtLWeT9w8qiQY6rnmuu8Y+JE1W4ls2Vfs'
                . 'wO1E9MelbUab+JnNiMS0+UwLTxFLpkmJwZ7dukgOHA9DTZNdn1G4OoXPyxpxFGDwPf6+9YcjsHaL'
                . 'JPUU9JiuyPoqnJpxw1KE/aJajli6tSn7NvQ6PTdFj1NvtGoXjQyupaNB1X0z/nsa5/VxcreBHJaT'
                . '7hwcjI7j65q1pepPHqAkkcnLjOfSq+pXKi/nKno7YJ688102Ulc4ozlGVhxkOn2fH3j94mug8D6a'
                . 'zWk+qXuoNbrPxGrdN3riuOu53uIlUAkE81s3V9ss7SFXIjiXGB6+tTJKejL53B3ibV2ktlLIJcOR'
                . 'yWByDnvUMcmZULEYDYqC5vhNbRTE5yu1gelUxcKMHfknr+dcM48srHdTqOcbo2or/wAs7VdiCQvX'
                . 'PAP/AOuqol3zAs2AD0z6VTR8HYvzDrmpN8mWZWQZOcY/WsrlK99SLZKW3ogYdDk1XksSzMzhRu68'
                . 'g1W1KSRbkKrlRtzx9TVL7TOWIMh61rUT5nqRTtyo1Gswxw7Ads45pj6bC4KvMSD9azTdTj+P86jN'
                . '/cA/eH5UlzJ6MqUIyWqNdLG3i+5MVx3ANBgiwQXds99tZIvrhwcsB9BS/apwM+YaV5rqTyR2sbCu'
                . 'kcHkoJNpbJ+U9ag2RqxYeYN3fHT6c1mC4lYEljTTLICPnPNUqk+4vZx7GsZXPGXb64qF2l/u/qKq'
                . 'RljnLGlcsFzmh1J33GoQ7ErxucswHPvTUiZv+WY/76qFHfn5jViIswwWNZuTRolG2hd0nFpfxXBV'
                . 'V8s5+9Ut5M08jP6mq/lBNpDscjuaUMTgGtI4iUFYxqYZVJKRXkRi4dMe+TilWJ33cZz7inuAOcA9'
                . 'uRUYcs20gfgKHipLQr6rFrciKzwsrKhyD1HIpblZbi6kkBGDjknGeKmH3fxA6VJHGoYY7ewo+tu1'
                . 'rB9Rine5Wis3X706BT75p72U8gx56FfrT8lmIJ71YQMU++RzjAAqfrU9y3hIsdZieKMxyuHHYAVY'
                . 'a4C/KISMH+6KrPlXKhjgDPWkR2Ukhj271MpufvMcaSpqyLgnumBEbOAfRRUbLcE/PK4+tMBZlDM7'
                . 'Hn1qxsLLuLsSBxzUWSG7n//Z',
            ),
        );
        $entry = (int) $entry;
        return isset($bundled[$entry]) ? $bundled[$entry] : null;
    }
}
