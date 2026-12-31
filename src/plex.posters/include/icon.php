<?php
/* Plex Poster Fixer: the plugin's icon. With the Phosphor theme on, the clapperboard is drawn in the
 * theme's text colour on a clear background, like the theme's own icons; otherwise the plain
 * black-and-white clapperboard is used. Redone only when the theme is turned on or off.
 * Copyright (C) 2026 f3bandit. MIT License. */

function plex_posters_icon() {
  $plg = '/usr/local/emhttp/plugins/plex.posters';
  $src = "$plg/images/clapperboard.png";
  $out = "$plg/images/plex.posters.png";
  $acc = null;
  $state = '/usr/local/emhttp/plugins/phosphor.theme/include/state.php';
  if (is_file($state)) {
    require_once $state;
    $ph = phosphor_theme_state();
    if ($ph['active']) $acc = 0xece8e1;   // Phosphor's text colour (--ph-text), which its icons use
  }
  $want = $acc === null ? 'plain' : sprintf('%06x', $acc);
  if (is_file($out) && @file_get_contents("$plg/images/.icon") === $want) return;

  $im = function_exists('imagecreatefrompng') ? @imagecreatefrompng($src) : false;
  if ($im) $im = plex_posters_icon_fit($im);   // trim the white margin, so it is as big as the other icons
  if (!$im) {
    @copy($src, $out);
    $want = 'plain';
  } elseif ($acc === null) {
    imagepng($im, $out);
  } else {
    $w = imagesx($im); $h = imagesy($im);
    $o = imagecreatetruecolor($w, $h);
    imagealphablending($o, false); imagesavealpha($o, true);
    [$r, $g, $b] = [($acc >> 16) & 255, ($acc >> 8) & 255, $acc & 255];
    for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) {
      $c = imagecolorsforindex($im, imagecolorat($im, $x, $y));
      $dark = 255 - (int)round(0.299 * $c['red'] + 0.587 * $c['green'] + 0.114 * $c['blue']);   // black = solid
      $dark = $dark < 8 ? 0 : min(255, (int)(($dark - 8) * 255 / 239));
      imagesetpixel($o, $x, $y, imagecolorallocatealpha($o, $r, $g, $b, 127 - ($dark >> 1)));
    }
    imagepng($o, $out);
  }
  @file_put_contents("$plg/images/.icon", $want);
  // the page's tab and the Settings grid look for it in icons/, under the page title
  @mkdir("$plg/icons", 0755);
  @copy($out, "$plg/icons/plexposterfixer.png");
}

/* the clapperboard cropped to its dark pixels, centred on a white square with a small margin */
function plex_posters_icon_fit($im) {
  $w = imagesx($im); $h = imagesy($im); $x0 = $w; $y0 = $h; $x1 = -1; $y1 = -1;
  for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) {
    $c = imagecolorsforindex($im, imagecolorat($im, $x, $y));
    if ($c['red'] + $c['green'] + $c['blue'] < 600) { $x0 = min($x0, $x); $x1 = max($x1, $x); $y0 = min($y0, $y); $y1 = max($y1, $y); }
  }
  if ($x1 < 0) return $im;
  $side = (int)round(max($x1 - $x0, $y1 - $y0) * 1.06) + 1;
  $sq = imagecreatetruecolor($side, $side);
  imagefill($sq, 0, 0, imagecolorallocate($sq, 255, 255, 255));
  imagecopy($sq, $im, (int)(($side - ($x1 - $x0 + 1)) / 2), (int)(($side - ($y1 - $y0 + 1)) / 2), $x0, $y0, $x1 - $x0 + 1, $y1 - $y0 + 1);
  $o = imagecreatetruecolor(128, 128);
  imagecopyresampled($o, $sq, 0, 0, 0, 0, 128, 128, $side, $side);
  return $o;
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) plex_posters_icon();
