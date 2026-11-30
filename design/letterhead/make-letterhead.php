<?php
declare(strict_types=1);

/*
 * Builds the standard report letterhead, app/Services/Report/letterhead.jpg
 * (2200 x 300 px, the size of the RapidX ViscoPen report letterhead):
 *
 *   left   the "Oil Analysis / REPORTS" mark (navy tile with an oil drop),
 *          in the place of the ViscoPen report's RapidX ViscoPen logo;
 *   right  ISO-Reliability Partners: "ISO-Reliability" in the logo's black
 *          and green, "PARTNERS", and the shield logo
 *          (iso-reliability-logo.jpg, the owner's file, without its ground
 *          shadow).
 *
 * Needs GD with FreeType and the DejaVu fonts from mPDF (composer install):
 *
 *   php design/letterhead/make-letterhead.php
 */

$root = dirname(__DIR__, 2);
$fonts = "$root/vendor/mpdf/mpdf/ttfonts";
$bold = "$fonts/DejaVuSans-Bold.ttf";
$regular = "$fonts/DejaVuSans.ttf";
$logoFile = __DIR__ . '/iso-reliability-logo.jpg';
$out = "$root/app/Services/Report/letterhead.jpg";

foreach ([$bold, $regular, $logoFile] as $file) {
    if (!is_file($file)) {
        fwrite(STDERR, "Missing $file (run composer install for the fonts).\n");
        exit(1);
    }
}

$S = 3;                 // drawn 3x larger, then scaled down for smooth edges
$W = 2200;
$H = 300;
$big = imagecreatetruecolor($W * $S, $H * $S);
imagealphablending($big, true);
$white = imagecolorallocate($big, 255, 255, 255);
imagefilledrectangle($big, 0, 0, $W * $S, $H * $S, $white);
$rgb = static fn (array $c): int => imagecolorallocate($big, $c[0], $c[1], $c[2]);

$navy = [13, 35, 82];
$navy2 = [24, 58, 128];
$blue = [1, 117, 190];
$light = [103, 192, 234];
$grey = [117, 121, 132];
$black = [26, 26, 26];
$green = [0, 147, 67];  // the logo's green (#009343)

// ---- Left: navy rounded tile (x 8..184, y 62..238) with a vertical gradient ----
[$x0, $y0, $x1, $y1, $r] = [8 * $S, 62 * $S, 184 * $S, 238 * $S, 34 * $S];
for ($y = $y0; $y <= $y1; $y++) {
    $t = ($y - $y0) / ($y1 - $y0);
    $c = $rgb([
        (int) ($navy2[0] + ($navy[0] - $navy2[0]) * $t),
        (int) ($navy2[1] + ($navy[1] - $navy2[1]) * $t),
        (int) ($navy2[2] + ($navy[2] - $navy2[2]) * $t),
    ]);
    $dx = 0;
    if ($y < $y0 + $r) {
        $dy = $y0 + $r - $y;
        $dx = $r - sqrt(max(0, $r * $r - $dy * $dy));
    } elseif ($y > $y1 - $r) {
        $dy = $y - ($y1 - $r);
        $dx = $r - sqrt(max(0, $r * $r - $dy * $dy));
    }
    imageline($big, (int) ($x0 + $dx), $y, (int) ($x1 - $dx), $y, $c);
}

// White oil drop: a circle with a pointed top, a light-blue highlight and three "speed" lines.
$cx = 96 * $S;
$cy = 168 * $S;
$rad = 42 * $S;
$tip = 88 * $S;
imagefilledellipse($big, $cx, $cy, 2 * $rad, 2 * $rad, $white);
$a = asin($rad / ($cy - $tip));
imagefilledpolygon($big, [$cx, $tip, (int) ($cx - $rad * cos($a)), (int) ($cy - $rad * sin($a)), (int) ($cx + $rad * cos($a)), (int) ($cy - $rad * sin($a))], $white);
imagefilledellipse($big, $cx - 16 * $S, $cy + 8 * $S, 14 * $S, 22 * $S, $rgb($light));
foreach ([[128, 34], [146, 26], [164, 18]] as [$ly, $len]) {
    imagefilledrectangle($big, 28 * $S, $ly * $S, (28 + $len) * $S, ($ly + 7) * $S, $rgb($light));
}

// "Oil Analysis" (navy + blue) and "REPORTS" (spaced grey).
$box = imagettftext($big, 64 * $S, 0, 212 * $S, 166 * $S, $rgb($navy), $bold, 'Oil ');
imagettftext($big, 64 * $S, 0, $box[2], 166 * $S, $rgb($blue), $bold, 'Analysis');
$x = 218 * $S;
foreach (str_split('REPORTS') as $ch) {
    $b = imagettftext($big, 26 * $S, 0, $x, 214 * $S, $rgb($grey), $regular, $ch);
    $x = $b[2] + 12 * $S;
}

// ---- Right: the ISO-Reliability shield, its height like the left tile's, at the right edge ----
$logo = imagecreatefromjpeg($logoFile);
$crop = [0, 0, imagesx($logo), 1568];             // the shield; the ground shadow below is left out
$shieldH = 228;
$shieldW = (int) round($crop[2] / $crop[3] * $shieldH);
$shieldX = $W - 8 - $shieldW;
$shieldY = (int) (($H - $shieldH) / 2);
imagecopyresampled($big, $logo, $shieldX * $S, $shieldY * $S, $crop[0], $crop[1], $shieldW * $S, $shieldH * $S, $crop[2], $crop[3]);

// "ISO-Reliability" (black + green, as on the logo's ribbon) and "PARTNERS", right-aligned next to the shield.
$right = ($shieldX - 44) * $S;
$width = static function (string $font, float $size, string $text): int {
    $b = imagettfbbox($size, 0, $font, $text);

    return $b[2] - $b[0];
};
$iso = 'ISO-';
$rel = 'Reliability';
$start = $right - $width($bold, 64 * $S, $iso . $rel);
$box = imagettftext($big, 64 * $S, 0, $start, 166 * $S, $rgb($black), $bold, $iso);
imagettftext($big, 64 * $S, 0, $box[2], 166 * $S, $rgb($green), $bold, $rel);
$letters = str_split('PARTNERS');
$gap = 12 * $S;
$total = array_sum(array_map(static fn (string $ch): int => $width($regular, 26 * $S, $ch), $letters)) + $gap * (count($letters) - 1);
$x = $right - $total;
foreach ($letters as $ch) {
    $b = imagettftext($big, 26 * $S, 0, $x, 214 * $S, $rgb($grey), $regular, $ch);
    $x = $b[2] + $gap;
}

$final = imagecreatetruecolor($W, $H);
imagecopyresampled($final, $big, 0, 0, 0, 0, $W, $H, $W * $S, $H * $S);
imagejpeg($final, $out, 92);
echo "Written $out\n";
