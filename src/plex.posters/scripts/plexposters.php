<?php
/* Plex Poster Fixer: gives every movie a proper upright poster, automatically.
 *
 * Plex often shows a wide video frame as a movie's poster (cropped, so it looks zoomed in), or a
 * banner strip, when the file carries embedded artwork or the movie is matched wrong or not at all.
 * For each movie in the chosen libraries this:
 *   1. re-matches it when the file name (or the title and year tagged inside the file) says it is a
 *      different movie than Plex matched: only when Plex's own match search, narrowed to the file's year
 *      when known, has exactly one result with that exact title; anything less certain goes on a review
 *      list on the settings page;
 *   2. replaces a wide poster with the first upright poster Plex already offers for it (TMDB);
 *   3. when Plex offers none, takes the best upright poster from TMDB directly (needs a TMDB API key):
 *      the film's original language first, then English, then textless, highest rated first.
 * Chosen posters are locked, as when picked in Plex, so a refresh keeps them.
 *
 * Usage: php plexposters.php run [--dry] [--full]     check new and changed movies (all with --full)
 *        php plexposters.php match <ratingKey> <guid> use this match (from the review list)
 *        php plexposters.php keep <ratingKey>          keep the current match (from the review list)
 *        php plexposters.php search <ratingKey> <title> [year]   look for another film (from the review list)
 * Copyright (C) 2026 f3bandit. MIT License. */

const PLG   = '/usr/local/emhttp/plugins/plex.posters';
const FLASH = '/boot/config/plugins/plex.posters';
const WIDE  = 0.8;   // width / height above this is not an upright poster (posters are 2:3 = 0.67)

$cfg = @parse_ini_file(PLG . '/default.cfg') ?: [];
if (is_file(FLASH . '/plex.posters.cfg')) $cfg = array_merge($cfg, @parse_ini_file(FLASH . '/plex.posters.cfg') ?: []);
@mkdir(FLASH, 0755, true);
$statef = FLASH . '/state.json';
$state = json_decode((string)@file_get_contents($statef), true) ?: [];
$state += ['checked' => [], 'tags' => [], 'keep' => [], 'review' => [], 'last' => null, 'lastFull' => null];

function logline($s) { echo $s, "\n"; @exec('logger -t plex.posters ' . escapeshellarg($s)); }

$S = rtrim($cfg['PLEX_URL'] ?? 'http://127.0.0.1:32400', '/');
$T = trim($cfg['PLEX_TOKEN'] ?? '');
if ($T === '' && preg_match('/PlexOnlineToken="([^"]+)"/', (string)@file_get_contents($cfg['PLEX_PREFS'] ?? ''), $m)) $T = $m[1];
if ($T === '') { logline('no Plex token: set the Preferences.xml path or a token on the settings page'); exit(1); }

function plex($method, $path, $q = []) {
  global $S, $T;
  $q['X-Plex-Token'] = $T;
  $ctx = stream_context_create(['http' => ['method' => $method, 'timeout' => 60, 'ignore_errors' => true,
                                           'header' => "Accept: application/xml\r\n"]]);
  $body = @file_get_contents($S . $path . (strpos($path, '?') !== false ? '&' : '?') . http_build_query($q), false, $ctx);
  $code = (isset($http_response_header[0]) && preg_match('/ (\d{3})/', $http_response_header[0], $mm)) ? (int)$mm[1] : 0;
  return [$code, $body === false ? '' : $body];
}
function plexxml($path, $q = []) { [$c, $b] = plex('GET', $path, $q); return $c === 200 ? @simplexml_load_string($b) : null; }
function fetch($url, $timeout = 30) {
  $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true]]);
  $b = @file_get_contents($url, false, $ctx);
  return $b === false ? '' : $b;
}

/* shape of an image: [w, h] from a small copy (Plex keeps the shape when it shrinks) */
function shapePlex($thumb) {
  [$c, $img] = plex('GET', '/photo/:/transcode', ['width' => 240, 'height' => 240, 'minSize' => 0, 'upscale' => 0, 'url' => $thumb]);
  $d = $c === 200 ? @getimagesizefromstring($img) : false;
  return $d ? [$d[0], $d[1]] : [0, 0];
}
function shapeUrl($url) {
  $small = preg_replace('#/t/p/original/#', '/t/p/w185/', $url);   // TMDB serves a small copy
  $d = @getimagesizefromstring(fetch($small));
  return $d ? [$d[0], $d[1]] : [0, 0];
}
function upright($wh) { return $wh[1] > 0 && $wh[0] / $wh[1] <= WIDE; }

/* file name -> title (and year if the name has one) */
const EXTRAS = "(english subtitled|english subbed|subtitled|subbed|english dub(bed)?|dubbed|japanese|korean|chinese|bonus x-?ray edition|x-?ray edition|ultimate edition|extended edition|extended cut|extended|director'?s cut|theatrical cut|theatrical|unrated|remastered|imax|imax edition|4k|uhd|2160p|1080p|720p|hdr|dolby vision|special edition|collector'?s edition|anniversary edition|the movie)";
function cleanName($file) {
  $t = preg_replace('/\.[A-Za-z0-9]{2,4}$/', '', basename($file));
  $year = null;
  if (preg_match('/[\(\[ ._](19\d\d|20\d\d)(?=[\)\] ._]|$)/', $t, $m, PREG_OFFSET_CAPTURE)) {
    $year = $m[1][0];
    $t = substr($t, 0, $m[0][1]);           // everything after the year is release junk
  }
  $t = str_replace(['_ ', '_'], [': ', ' '], $t);
  if (!preg_match('/\s/', $t)) $t = str_replace('.', ' ', $t);   // Some.Movie.Name
  $t = preg_replace_callback('/\(([^)]*)\)/', fn($mm) => preg_match('/^' . EXTRAS . '$/i', trim($mm[1])) ? '' : $mm[0], $t);
  for ($i = 0; $i < 3; $i++) $t = preg_replace('/(\s+-)?\s+' . EXTRAS . '\s*$/i', '', $t);
  return [trim(preg_replace('/\s+/', ' ', $t), " -:"), $year];
}
function norm($s) {
  $s = strtolower(html_entity_decode($s, ENT_QUOTES));
  $s = str_replace('&', 'and', $s);
  return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]/', ' ', $s)));
}
/* how far the file name and Plex's title agree: 2 = equal, or one is the other plus a subtitle ("Ever After" /
 * "Ever After: A Cinderella Story"); 1 = they differ only by a leading article ("The Flash" / "Flash":
 * possibly a different film, so it goes on the review list); 0 = they do not agree. A subtitle only counts
 * after ":", " - " or "(": "Wonder Woman" is not "Wonder Woman in Cheetah on the Prowl", and
 * "Beetlejuice Beetlejuice" is not "Beetlejuice Beetlejuice Beetlejuice" */
function subtitled($short, $long) {
  $s = norm($short);
  if ($s === '' || !preg_match_all('/\s*(?::|\s[-\x{2013}\x{2014}]\s|\()/u', $long, $m, PREG_OFFSET_CAPTURE)) return false;
  foreach ($m[0] as [$sep, $at]) if (norm(substr($long, 0, $at)) === $s) return true;
  return false;
}
function agreement($file, $plex) {
  $a = norm($file); $b = norm($plex);
  if ($a === '' || $a === $b) return 2;
  if (subtitled($file, $plex) || subtitled($plex, $file)) return 2;
  return preg_replace('/^(the|a|an) /', '', $a) === preg_replace('/^(the|a|an) /', '', $b) ? 1 : 0;
}

/* title and year written inside the movie file (most rips carry them), read with Plex's own ffmpeg in
 * its container, so nothing extra is installed; kept so each file is only read once */
function fileTags($file, $size) {
  global $cfg, $state, $seenTags;
  $key = "$file|$size";
  $seenTags[$key] = true;
  if (isset($state['tags'][$key])) return $state['tags'][$key];
  $ct = trim($cfg['PLEX_CONTAINER'] ?? '');
  $t = ['title' => '', 'year' => ''];
  if ($ct === '') return $t;
  $out = [];
  // Plex's ffmpeg is /usr/lib/plexmediaserver in the official and linuxserver images, /app/... in hotio's
  $sh = 'for d in /usr/lib/plexmediaserver /app/usr/lib/plexmediaserver; do '
      . '[ -x "$d/Plex Transcoder" ] && exec "$d/Plex Transcoder" -hide_banner -i "$1"; done';
  exec('docker exec ' . escapeshellarg($ct) . ' sh -c ' . escapeshellarg($sh) . ' _ ' . escapeshellarg($file) . ' 2>&1', $out);
  if (!preg_grep('/^Input #0/', $out)) return $t;          // container or file not reachable: try again next run
  foreach ($out as $l) {
    if (preg_match('/^\s*(Stream|Chapter) #/', $l)) break;  // only the file's own tags, not a stream's
    if ($t['title'] === '' && preg_match('/^\s{4}title\s*:\s*(.+)$/i', $l, $m)) $t['title'] = trim($m[1]);
    if ($t['year'] === '' && preg_match('/^\s{4}(date|year)\s*:\s*((19|20)\d\d)/i', $l, $m)) $t['year'] = $m[2];
  }
  return $state['tags'][$key] = $t;
}

/* one match search result, as shown on the review list (poster and plot help pick the right film) */
function cand($r) {
  $s = html_entity_decode((string)$r['summary'], ENT_QUOTES);
  return ['guid' => (string)$r['guid'], 'name' => html_entity_decode((string)$r['name'], ENT_QUOTES), 'year' => (string)$r['year'],
          'thumb' => (string)$r['thumb'], 'summary' => mb_strlen($s) > 220 ? mb_substr($s, 0, 217) . '...' : $s];
}

/* TMDB fallback: best upright poster, original language first */
function tmdbPoster($tmdbId, $key) {
  if (!$key || !$tmdbId) return null;
  $info = json_decode(fetch("https://api.themoviedb.org/3/movie/$tmdbId?api_key=" . urlencode($key)), true);
  $lang = $info['original_language'] ?? 'en';
  $imgs = json_decode(fetch("https://api.themoviedb.org/3/movie/$tmdbId/images?api_key=" . urlencode($key)
                            . "&include_image_language=" . urlencode("$lang,en,null")), true);
  $rank = fn($p) => [($p['iso_639_1'] ?? null) === $lang ? 0 : (($p['iso_639_1'] ?? null) === 'en' ? 1 : 2),
                     -($p['vote_average'] ?? 0), -($p['vote_count'] ?? 0)];
  $list = array_filter($imgs['posters'] ?? [], fn($p) => ($p['aspect_ratio'] ?? 1) <= WIDE);
  usort($list, fn($x, $y) => $rank($x) <=> $rank($y));
  return $list ? 'https://image.tmdb.org/t/p/original' . $list[0]['file_path'] : null;
}

$cmd = $argv[1] ?? 'run';
$dry = in_array('--dry', $argv, true);
$full = in_array('--full', $argv, true);

if ($cmd === 'keep' && isset($argv[2])) {
  $state['keep'][$argv[2]] = true; unset($state['review'][$argv[2]], $state['checked'][$argv[2]]);
  file_put_contents($statef, json_encode($state)); logline("keeping the current match of {$argv[2]}"); exit(0);
}
if ($cmd === 'match' && isset($argv[2], $argv[3])) {
  // Plex wants the film's name (and year) with its guid: from the arguments, else from the review list's
  // candidates, else the title Plex has now
  $name = $argv[4] ?? ''; $year = $argv[5] ?? '';
  if ($name === '') foreach (($state['review'][$argv[2]]['candidates'] ?? []) as $cc)
    if (($cc['guid'] ?? '') === $argv[3]) { $name = $cc['name']; $year = $cc['year']; }
  if ($name === '' && ($cur = plexxml("/library/metadata/{$argv[2]}"))) $name = html_entity_decode((string)$cur->Video['title'], ENT_QUOTES);
  $q = ['guid' => $argv[3], 'name' => $name];
  if ($year !== '') $q['year'] = $year;
  [$c] = plex('PUT', "/library/metadata/{$argv[2]}/match", $q);
  if ($c === 200) { sleep(8); unset($state['review'][$argv[2]], $state['checked'][$argv[2]]); }   // a pick Plex refused stays listed
  file_put_contents($statef, json_encode($state));
  logline("matched {$argv[2]} to {$argv[3]}: HTTP $c");
  exit($c === 200 ? 0 : 1);
}
if ($cmd === 'search' && isset($argv[2], $argv[3])) {   // another title (and year) to look for, from the review list
  $res = plexxml("/library/metadata/{$argv[2]}/matches", ['manual' => 1, 'title' => $argv[3], 'year' => $argv[4] ?? '',
                                                          'agent' => 'tv.plex.agents.movie', 'language' => 'en-US']);
  $out = [];
  foreach ($res ? $res->SearchResult : [] as $r) $out[] = cand($r);
  echo json_encode(array_slice($out, 0, 8)); exit(0);
}
if ($cmd !== 'run') { fwrite(STDERR, "usage: plexposters.php run [--dry] [--full] | match <ratingKey> <guid> [name] [year] | keep <ratingKey> | search <ratingKey> <title> [year]\n"); exit(2); }

require_once PLG . '/include/icon.php';
plex_posters_icon();   // follows the Phosphor theme being turned on or off
$lock = fopen('/tmp/plex.posters.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) { logline('already running'); exit(0); }

$fixMatches = ($cfg['FIX_MATCHES'] ?? 'yes') === 'yes';
$fixPosters = ($cfg['FIX_POSTERS'] ?? 'yes') === 'yes';
$tmdbKey = trim($cfg['TMDB_KEY'] ?? '');
if (!$fixMatches) $state['review'] = [];   // nothing waits for a decision while match fixing is off
$want = array_filter(array_map('trim', explode(',', $cfg['LIBRARIES'] ?? '')));
$report = ['when' => date('Y-m-d H:i'), 'dry' => $dry, 'full' => $full, 'checked' => 0, 'rematched' => [], 'posters' => [], 'none' => [], 'errors' => []];

$secs = plexxml('/library/sections');
if (!$secs) { logline("cannot reach Plex at $S"); exit(1); }
foreach ($secs->Directory as $sec) {
  if ((string)$sec['type'] !== 'movie') continue;
  if ($want && !in_array((string)$sec['key'], $want, true)) continue;
  $all = plexxml("/library/sections/{$sec['key']}/all");
  if (!$all) continue;
  foreach ($all->Video as $v) {
    $rk = (string)$v['ratingKey'];
    $stamp = (string)$v['updatedAt'] . '/' . (string)$v['thumb'];
    if (!$full && ($state['checked'][$rk] ?? '') === $stamp) continue;   // unchanged since it was last fine
    $report['checked']++;
    $title = html_entity_decode((string)$v['title'], ENT_QUOTES);
    $file = (string)($v->Media->Part['file'] ?? '');
    $guid = (string)$v['guid'];

    // 1. match
    if ($fixMatches && $file !== '' && empty($state['keep'][$rk])) {
      [$ft, $fy] = cleanName($file);
      // the file's own tags: their title when it fits the file name (it is usually the cleaner one, e.g.
      // "Dune" for "Dune_Part One"), and their year when the name has none
      $nameYear = $fy;   // the year as read from the file name (may be part of the title)
      $tags = fileTags($file, (string)($v->Media->Part['size'] ?? ''));
      if ($tags['title'] !== '' && agreement($tags['title'], $ft) > 0) $ft = cleanName($tags['title'] . '.mkv')[0];
      if (!$fy && $tags['year'] !== '') $fy = $tags['year'];
      $agree = strpos($guid, 'local://') === 0 ? 0 : agreement($ft, $title);
      // same title but another year: possibly a remake or an older film of that name
      $py = (string)$v['year'];
      $yearOff = $fy && $py !== '' && abs((int)$fy - (int)$py) > 1;
      if ($agree < 2 || $yearOff) {
        $res = plexxml("/library/metadata/$rk/matches", ['manual' => 1, 'title' => $ft, 'year' => $fy ?? '',
                                                          'agent' => 'tv.plex.agents.movie', 'language' => 'en-US']);
        $cands = []; $exact = []; $listed = false;
        foreach ($res ? $res->SearchResult : [] as $r) {
          $c = cand($r);
          $cands[] = $c;
          if ($c['guid'] === $guid) $listed = true;
          // a dated result with exactly the file's title (an undated one is usually an extra or a short)
          if ($c['year'] !== '' && norm($c['name']) === norm($ft) && (!$fy || $c['year'] === $fy)) $exact[] = $c;
        }
        // the "year" in the file name may be part of the title ("Wonder Woman 1984"): if no film has the title
        // in that year, look for the title with the number, and use that when exactly one film has it
        if (!$exact && $nameYear && $nameYear === $fy) {
          $t2 = "$ft $nameYear";
          $res2 = plexxml("/library/metadata/$rk/matches", ['manual' => 1, 'title' => $t2, 'agent' => 'tv.plex.agents.movie', 'language' => 'en-US']);
          $exact2 = []; $cands2 = [];
          foreach ($res2 ? $res2->SearchResult : [] as $r) {
            $c = cand($r); $cands2[] = $c;
            if ($c['year'] !== '' && norm($c['name']) === norm($t2)) $exact2[] = $c;
          }
          if (count($exact2) === 1) {
            $ft = $t2; $exact = $exact2; $cands = array_merge($cands2, $cands); $yearOff = false;
            $agree = strpos($guid, 'local://') === 0 ? 0 : agreement($ft, $title);
            $listed = in_array($guid, array_column($cands2, 'guid'), true);
          }
        }
        // unmatched: re-match to the one dated exact title, if there is exactly one
        // title does not agree: keep it if Plex's search lists the current match, else as above
        // differs only by "The"/"A": never automatic (could be another film of that name); keep it only
        //   when Plex's search for the file's title lists the current match
        if (count($exact) > 1 && $tags['title'] !== '') {
          $same = array_values(array_filter($exact, fn($c) => mb_strtolower(trim($c['name'])) === mb_strtolower(trim($tags['title']))));
          if (count($same) === 1) $exact = $same;
        }
        $current = strpos($guid, 'local://') !== 0;
        $exactIsCurrent = $exact && in_array($guid, array_column($exact, 'guid'), true);
        $auto = count($exact) === 1 && $exact[0]['guid'] !== $guid;
        if (($agree === 0 || $yearOff) && $auto) {   // exactly one film has the file's title (and year): it wins
          $e = $exact[0];
          if (!$dry) { [$c] = plex('PUT', "/library/metadata/$rk/match", ['guid' => $e['guid'], 'name' => $e['name'], 'year' => $e['year']]);
                       if ($c !== 200) { $report['errors'][] = "$title: re-match HTTP $c"; continue; } }
          $report['rematched'][] = "$title -> {$e['name']} ({$e['year']})";
          logline(($dry ? 'would re-match' : 're-matched') . " \"$title\" (file \"$ft\") to {$e['name']} ({$e['year']})");
          unset($state['review'][$rk]);
          if ($dry) continue;
          sleep(8);   // Plex refreshes the movie in the background: give it time, then check the new poster
          $vv = plexxml("/library/metadata/$rk"); if ($vv) { $v = $vv->Video; $title = (string)$v['title']; }
        } elseif (!$yearOff && (($agree === 0 && $current && $listed) || ($agree === 1 && ($exactIsCurrent || $listed)))) {
          unset($state['review'][$rk]);            // Plex's own search confirms the current match
        } elseif ($agree === 2 && (!$exact || $exactIsCurrent)) {   // fits, and is the film with that title (or none has it)
          unset($state['review'][$rk]);            // the title fits and no film has that title and year:
                                                   // the year in the file is likely a disc date, keep the match
        } else {
          $state['review'][$rk] = ['title' => $title, 'file' => basename($file), 'clean' => $ft, 'year' => (string)$fy,
                                   'candidates' => array_slice($cands, 0, 8), 'since' => $state['review'][$rk]['since'] ?? date('Y-m-d H:i')];
        }
      } else unset($state['review'][$rk]);
    }

    // 2. poster (not while the match is in doubt: it would be the other film's poster)
    if (isset($state['review'][$rk])) continue;
    if ($fixPosters) {
      $shape = shapePlex((string)$v['thumb']);
      if (!upright($shape)) {
        $pick = null;
        $ph = plexxml("/library/metadata/$rk/posters");
        foreach ($ph ? $ph->Photo : [] as $p) {
          $u = (string)$p['ratingKey'];
          if (strpos($u, 'http') !== 0) continue;          // skip embedded and local pictures
          if (upright(shapeUrl($u))) { $pick = $u; break; }
        }
        $src = 'Plex';
        if (!$pick) {
          $tmdb = null;
          foreach ($v->Guid as $g) if (strpos((string)$g['id'], 'tmdb://') === 0) $tmdb = substr((string)$g['id'], 7);
          if (!$tmdb) { $vv = plexxml("/library/metadata/$rk"); foreach ($vv ? $vv->Video->Guid : [] as $g) if (strpos((string)$g['id'], 'tmdb://') === 0) $tmdb = substr((string)$g['id'], 7); }
          $pick = tmdbPoster($tmdb, $tmdbKey); $src = 'TMDB';
        }
        if ($pick) {
          if (!$dry) {
            // a poster Plex lists is selected; one from TMDB directly is uploaded from its address, which
            // also selects it (both lock the poster)
            [$c] = $src === 'Plex' ? plex('PUT', "/library/metadata/$rk/poster", ['url' => $pick])
                                   : plex('POST', "/library/metadata/$rk/posters", ['url' => $pick]);
            if ($c !== 200) { $report['errors'][] = "$title: set poster HTTP $c"; continue; }
          }
          $report['posters'][] = "$title ($src)";
          logline(($dry ? 'would set' : 'set') . " the poster of \"$title\" ({$shape[0]}x{$shape[1]} wide picture) to $src: $pick");
          if (!$dry) { $vv = plexxml("/library/metadata/$rk"); if ($vv) $v = $vv->Video; }
        } else {
          $report['none'][] = $title;
          logline("no upright poster found for \"$title\"" . ($tmdbKey ? '' : ' (add a TMDB API key to look on TMDB too)'));
          continue;   // not marked checked: tried again next run
        }
      }
    }
    if (!$dry) $state['checked'][$rk] = (string)$v['updatedAt'] . '/' . (string)$v['thumb'];
  }
}

if ($full) $state['tags'] = array_intersect_key($state['tags'], $seenTags ?? []);   // files no longer in Plex
foreach (array_keys($state['review']) as $rk) if (!plexxml("/library/metadata/$rk")) unset($state['review'][$rk]);   // gone from Plex
$state['last'] = $report['when']; if ($full) $state['lastFull'] = $report['when'];
if (!$dry) file_put_contents($statef, json_encode($state));
file_put_contents(FLASH . '/report' . ($dry ? '-dry' : '') . '.json', json_encode($report + ['review' => $state['review']]));
logline(sprintf('%s: %d checked, %d re-matched, %d posters set, %d without a poster, %d to review%s',
  $dry ? 'dry run' : 'run', $report['checked'], count($report['rematched']), count($report['posters']), count($report['none']),
  count($state['review']), $report['errors'] ? ', errors: ' . implode('; ', $report['errors']) : ''));
