#!/bin/bash
# Plex Poster Fixer: write the schedule from the settings (run after Apply and at install).
# Copyright (C) 2026 f3bandit. MIT License.
plg=/usr/local/emhttp/plugins/plex.posters
flash=/boot/config/plugins/plex.posters
sched=$(sed -n 's/^SCHEDULE="\([0-9]*\)"/\1/p' "$flash/plex.posters.cfg" 2>/dev/null)
[ -n "$sched" ] || sched=$(sed -n 's/^SCHEDULE="\([0-9]*\)"/\1/p' "$plg/default.cfg")
case "$sched" in
  0|'') rm -f "$flash/plex.posters.cron" ;;
  60)   echo "17 * * * * php $plg/scripts/plexposters.php run >/dev/null 2>&1" > "$flash/plex.posters.cron" ;;
  1440) echo "17 4 * * * php $plg/scripts/plexposters.php run >/dev/null 2>&1" > "$flash/plex.posters.cron" ;;
  *)    echo "*/$sched * * * * php $plg/scripts/plexposters.php run >/dev/null 2>&1" > "$flash/plex.posters.cron" ;;
esac
# a full check of every movie once a week, so posters changed by hand in Plex are looked at too
[ -f "$flash/plex.posters.cron" ] && echo "47 4 * * 0 php $plg/scripts/plexposters.php run --full >/dev/null 2>&1" >> "$flash/plex.posters.cron"
/usr/local/sbin/update_cron
