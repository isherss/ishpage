# Spotify artist card setup

The public ishMusic page reads recent listening history after `nat_lyish` authorizes the Spotify app. Spotify includes a `played_at` timestamp for each returned play. The site stores each distinct play in the private MySQL database configured for RNGmine, then counts stored plays from the rolling past seven days to display the most frequent artist. Repeated polling is deduplicated by play timestamp and track ID, so repeated listens to the same song at different times remain separate rows.

## Spotify app settings

Add this exact redirect URI to the Spotify app's Redirect URIs:

`https://ishpage.xyz/ishStuff/ishMusic/spotify.php`

The integration uses the `user-read-recently-played` scope. Connect while signed in to the Spotify account `nat_lyish`.

## Server configuration

The client secret and refresh token are stored with the other private API keys. In the deployed `rngmine/private` directory, copy `spotify-config.example.php` to `spotify-config.php` and replace the placeholder value for `client_secret` with the Spotify app's client secret. Both files are excluded from Git and the directory's `.htaccess` blocks web access. Never add the client secret or refresh token to source control. The client ID is configured in `spotify.php`. PHP must be able to make outbound HTTPS requests, write to `rngmine/private/`, and connect to the MySQL database configured in `rngmine/private/config.php`. The Spotify play table is created automatically on the first successful history request.

After deploying the page and server setting, open the Spotify Artist tab and choose **CONNECT NAT_LYISH SPOTIFY** while signed in to the one Spotify account the site should use. The first successful connection is bound to the site; later visitors cannot replace it, and everyone sees that account's artist card. The refresh token is written to `rngmine/private/spotify-token.json`, outside the ishMusic code directory, so normal code updates do not replace it. Existing tokens in the old `ishStuff/ishMusic/private/` location are migrated automatically on the first request after deployment. Keep `rngmine/private/` and its ignored files intact when deploying; to intentionally change the bound account, remove `rngmine/private/spotify-token.json` (or the path configured by `ISHPAGE_SPOTIFY_TOKEN_PATH`) and connect again as the desired account.

Spotify's recently played endpoint returns a limited history. The page saves every play it observes when it polls Spotify, but cannot backfill plays that Spotify no longer returns. Keep the Spotify Artist page open periodically so newly played songs are collected before they age out of Spotify's available history; a scheduled server poll can provide more reliable collection if needed.
