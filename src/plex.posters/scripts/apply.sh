#!/bin/bash
# Plex Poster Fixer: write the schedule from the settings (run after Apply and at install).
# The cron file goes with dynamix's, which update_cron always reads (a plugin's own folder is only read
# once Unraid has registered the plugin, which is after its install script has run).
# Copyright (C) 2026 f3bandit. MIT License.
plg=/usr/local/emhttp/plugins/plex.posters
flash=/boot/config/plugins/plex.posters
cron=/boot/config/plugins/dynamix/plex.posters.cron
sched=$(sed -n 's/^SCHEDULE="\([0-9]*\)"/\1/p' "$flash/plex.posters.cfg" 2>/dev/null)
[ -n "$sched" ] || sched=$(sed -n 's/^SCHEDULE="\([0-9]*\)"/\1/p' "$plg/default.cfg")
rm -f "$flash/plex.posters.cron"
case "$sched" in
  0|'') rm -f "$cron" ;;
  60)   echo "17 * * * * php $plg/scripts/plexposters.php run >/dev/null 2>&1" > "$cron" ;;
  1440) echo "17 4 * * * php $plg/scripts/plexposters.php run >/dev/null 2>&1" > "$cron" ;;
  *)    echo "*/$sched * * * * php $plg/scripts/plexposters.php run >/dev/null 2>&1" > "$cron" ;;
esac
# a full check of every movie once a week, so posters changed by hand in Plex are looked at too
[ -f "$cron" ] && echo "47 4 * * 0 php $plg/scripts/plexposters.php run --full >/dev/null 2>&1" >> "$cron"
/usr/local/sbin/update_cron
# the icon matches the Phosphor theme's icons when that theme is on
php "$plg/include/icon.php"
