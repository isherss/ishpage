# Steam Family Library page deployment (Hostinger)

This package is designed for `ishStuff/ishSteamfamily` in the ishpage site. It uses the existing `rngmine/lib/bootstrap.php` and `rng_db()` PDO connection. The password hash and library JSON are stored in MySQL; the library endpoint requires a family login session. The importer saves app IDs, titles, owner labels, cover URLs, and playability/playtime fields, not SteamIDs.

## Install and initialize without SSH

1. Copy this package's contents to `ishStuff/ishSteamfamily/`. Copy `rngmine/lib/family_gate.php` to that matching site directory.
2. In Hostinger File Manager, create `rngmine/private/family-setup-token.txt`. Put a new random token of at least 32 characters in it. Use a password manager's random-password generator; do not reuse your website or family password. The file sits in RNGmine's private directory and should be denied by its existing access rules.
3. Open `/ishStuff/ishSteamfamily/setup.php`. Enter that setup token and choose a family page password of at least 14 characters. The setup route creates the two database tables and saves only the password hash. On success it deletes the token file.
4. Delete `ishStuff/ishSteamfamily/setup.php` in File Manager after the success message.
5. Open `/ishStuff/ishSteamfamily/`, enter the new password, load your current library JSON or CSV, and click `[ SAVE TO SITE ]`. Future visits load the saved library automatically.

This requires PHP with PDO MySQL support and the existing RNGmine private database config. If `rngmine/private` does not already block direct web access, do not use this setup route until access is denied there. The CLI provisioner remains available for accounts with SSH.
