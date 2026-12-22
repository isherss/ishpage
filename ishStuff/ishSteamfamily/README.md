# Steam Family Library page

The family library page at `/ishStuff/ishSteamfamily/` opens without a page password. Its game list and stored owner names are public. Opening Settings asks for the existing family password; successful reauthentication allows Settings actions for five minutes. Database writes are also checked server-side.

The app uses `rngmine/lib/bootstrap.php` and `rng_db()`. The importer stores app IDs, titles, owner labels, cover URLs, and playability/playtime fields, not SteamIDs. Artwork lookup is handled by `artwork.php`.
