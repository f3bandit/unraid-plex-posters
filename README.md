# Plex Poster Fixer for Unraid

An Unraid plugin that gives every movie in your Plex libraries a proper upright poster, automatically.

Plex often shows a movie's poster zoomed in, or as a wide banner strip. That happens when the file carries
embedded artwork (usually a 16:9 video frame, which Plex crops to poster shape) or when the movie is
matched to the wrong film, or to none. This plugin finds those movies and fixes them on a schedule, so
you don't have to go through your library one movie at a time.

## What it does

For each movie in the libraries you choose:

1. **Wrong matches.** The file name is cleaned up (release tags like `(English Subtitled)`, `Extended
   Edition`, `1080p` and so on are dropped). The title and year tagged inside the file are read too (most
   rips carry them), using Plex's own tools in its container. If the title, or the year, disagrees with
   what Plex matched, Plex's own match search is used, narrowed to that year: when it has exactly one film
   with that exact title, the movie is re-matched.
   Anything less certain is never changed by itself. It goes on a review list on the settings page, with
   the poster, year and plot of each possible film, so you can click the right one or search again.
2. **Wide and zoomed posters.** If the poster isn't upright, it is replaced with the first upright poster
   Plex already offers for that movie (from TMDB).
3. **No poster at all.** If Plex offers no upright poster, the best-rated one is taken straight from TMDB:
   the film's original language first, then English, then textless. This needs your own free TMDB API key.

Posters it picks are locked, the same as picking one by hand in Plex, so a metadata refresh keeps them.
A poster you already picked yourself that is upright is left alone. Files are never renamed or touched.

Only new and changed movies are checked on the schedule; every movie is checked once a week.

## Install

In Unraid, go to **Plugins → Install Plugin** and paste:

```
https://raw.githubusercontent.com/f3bandit/unraid-plex-posters/main/plex.posters.plg
```

Settings are under **Settings → Utilities → Plex Poster Fixer**. Start with **Dry run**: it lists what
would change without changing anything.

## Settings

| Setting | |
|---|---|
| Plex address | Plex Media Server as seen from Unraid, usually `http://127.0.0.1:32400` |
| Plex Preferences.xml | Where your Plex container keeps it; the sign-in token is read from it |
| Plex token | Only needed if the Preferences.xml path can't be used |
| Plex container | Name of the Plex Docker container, for reading the title and year inside movie files; empty uses file names only |
| Libraries | Library numbers to check (for example `1,4`); empty checks every movie library |
| TMDB API key | Optional, for movies Plex has no upright poster for. Free from themoviedb.org → Settings → API |
| Check for new movies | Every 15 or 30 minutes, hourly, daily, or never (run by hand) |

## Requirements

Unraid 7.0 or later and Plex Media Server reachable from Unraid. Movie libraries only for now.

## Credits

Posters and film data come from [TMDB](https://www.themoviedb.org/) through Plex and, with your key, the
TMDB API. This product uses the TMDB API but is not endorsed or certified by TMDB.
Plex is a trademark of Plex, Inc.; this plugin is not affiliated with Plex.

## License

MIT, see [LICENSE](LICENSE).
