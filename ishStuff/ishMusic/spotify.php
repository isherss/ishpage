<?php
declare(strict_types=1);

const SPOTIFY_CLIENT_ID = '0028cf65156e46e7a2253b63542d59c1';
const SPOTIFY_REDIRECT_URI = 'https://ishpage.xyz/ishStuff/ishMusic/spotify.php';
const SPOTIFY_SCOPE = 'user-read-recently-played user-read-currently-playing';

function jsonResponse(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function spotifyRequest(string $url, string $method = 'GET', array $headers = [], ?string $body = null): array
{
    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => implode("\r\n", $headers),
        'content' => $body ?? '',
        'ignore_errors' => true,
        'timeout' => 15,
    ]]);
    $response = @file_get_contents($url, false, $context);
    $status = 0;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $match)) {
            $status = (int) $match[1];
            break;
        }
    }
    $decoded = is_string($response) ? json_decode($response, true) : null;
    return [$status, is_array($decoded) ? $decoded : [], is_string($response) ? $response : ''];
}

function tokenPath(): string
{
    $configuredPath = getenv('ISHPAGE_SPOTIFY_TOKEN_PATH');
    if (is_string($configuredPath) && trim($configuredPath) !== '') {
        return trim($configuredPath);
    }
    return dirname(__DIR__, 2) . '/rngmine/private/spotify-token.json';
}

function legacyTokenPath(): string
{
    return __DIR__ . '/private/spotify-token.json';
}

function artistCachePath(): string
{
    return __DIR__ . '/private/artist-cache.json';
}

function spotifyListeningDb(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $configPath = dirname(__DIR__, 2) . '/rngmine/private/config.php';
    if (!is_file($configPath)) {
        throw new RuntimeException('Spotify listening storage is not configured.');
    }
    $config = require $configPath;
    foreach (['host', 'database', 'username', 'password'] as $key) {
        if (!isset($config[$key]) || !is_string($config[$key]) || $config[$key] === '') {
            throw new RuntimeException('Spotify listening storage is not configured.');
        }
    }
    $charset = $config['charset'] ?? 'utf8mb4';
    $pdo = new PDO(sprintf('mysql:host=%s;dbname=%s;charset=%s', $config['host'], $config['database'], $charset), $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("CREATE TABLE IF NOT EXISTS ishmusic_spotify_plays (
        played_at DATETIME(3) NOT NULL,
        track_id VARCHAR(64) NOT NULL,
        track_name VARCHAR(500) NOT NULL,
        track_url VARCHAR(500) NOT NULL DEFAULT '',
        artist_id VARCHAR(64) NOT NULL,
        artist_name VARCHAR(255) NOT NULL,
        artist_url VARCHAR(500) NOT NULL DEFAULT '',
        PRIMARY KEY (played_at, track_id),
        KEY ishmusic_artist_time (artist_id, played_at),
        KEY ishmusic_track_time (track_id, played_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    return $pdo;
}

function storeSpotifyPlay(PDO $pdo, array $item, DateTimeImmutable $playedAt): void
{
    $track = $item['track'] ?? [];
    $trackId = (string) ($track['id'] ?? '');
    if ($trackId === '') {
        return;
    }
    $insert = $pdo->prepare('INSERT IGNORE INTO ishmusic_spotify_plays (played_at, track_id, track_name, track_url, artist_id, artist_name, artist_url) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach (($track['artists'] ?? []) as $artist) {
        $artistId = (string) ($artist['id'] ?? '');
        if ($artistId === '') {
            continue;
        }
        $insert->execute([
            $playedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v'), $trackId,
            (string) ($track['name'] ?? 'Unknown track'),
            (string) ($track['external_urls']['spotify'] ?? ('https://open.spotify.com/track/' . rawurlencode($trackId))),
            $artistId, (string) ($artist['name'] ?? 'Unknown artist'),
            (string) ($artist['external_urls']['spotify'] ?? ('https://open.spotify.com/artist/' . rawurlencode($artistId))),
        ]);
    }
}

function readSavedToken(): array
{
    $contents = @file_get_contents(tokenPath());
    $token = is_string($contents) ? json_decode($contents, true) : null;
    if (is_array($token) && $token !== []) {
        return $token;
    }

    // Move tokens created by the earlier page-local storage into the protected
    // persistent config directory on the first request after this update.
    $legacyContents = @file_get_contents(legacyTokenPath());
    $legacyToken = is_string($legacyContents) ? json_decode($legacyContents, true) : null;
    if (!is_array($legacyToken) || $legacyToken === []) {
        return [];
    }
    try {
        saveToken($legacyToken);
    } catch (Throwable $error) {
        error_log('Could not migrate the saved Spotify token: ' . $error->getMessage());
    }
    return $legacyToken;
}

function spotifyAccountIsBound(): bool
{
    return !empty(readSavedToken()['refresh_token']);
}

function saveToken(array $token): void
{
    $directory = dirname(tokenPath());
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the private Spotify token directory.');
    }
    $temporary = tokenPath() . '.' . bin2hex(random_bytes(5)) . '.tmp';
    $encoded = json_encode($token, JSON_UNESCAPED_SLASHES);
    if ($encoded === false || file_put_contents($temporary, $encoded, LOCK_EX) === false) {
        throw new RuntimeException('Could not save Spotify authorization.');
    }
    @chmod($temporary, 0600);
    if (!rename($temporary, tokenPath())) {
        @unlink($temporary);
        throw new RuntimeException('Could not save Spotify authorization.');
    }
    @chmod(tokenPath(), 0600);
}

function clientSecret(): string
{
    $secret = getenv('ISHPAGE_SPOTIFY_CLIENT_SECRET');
    if (is_string($secret) && trim($secret) !== '') {
        return trim($secret);
    }

    // Keep the Spotify secret beside the other server-side API keys.
    $privateConfigPath = dirname(__DIR__, 2) . '/rngmine/private/spotify-config.php';
    if (is_file($privateConfigPath)) {
        $privateConfig = require $privateConfigPath;
        if (is_array($privateConfig)) {
            $configuredSecret = $privateConfig['client_secret'] ?? $privateConfig['spotify_client_secret'] ?? '';
            if (is_string($configuredSecret) && trim($configuredSecret) !== '') {
                return trim($configuredSecret);
            }
        }
    }
    return '';
}

function refreshAccessToken(array $saved): array
{
    $refreshToken = (string) ($saved['refresh_token'] ?? '');
    if ($refreshToken === '' || clientSecret() === '') {
        return [];
    }
    [$status, $response] = spotifyRequest(
        'https://accounts.spotify.com/api/token',
        'POST',
        [
            'Authorization: Basic ' . base64_encode(SPOTIFY_CLIENT_ID . ':' . clientSecret()),
            'Content-Type: application/x-www-form-urlencoded',
        ],
        http_build_query(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken])
    );
    if ($status < 200 || $status >= 300 || empty($response['access_token'])) {
        return [];
    }
    $saved['access_token'] = $response['access_token'];
    $saved['expires_at'] = time() + (int) ($response['expires_in'] ?? 3600);
    if (!empty($response['refresh_token'])) {
        $saved['refresh_token'] = $response['refresh_token'];
    }
    saveToken($saved);
    return $saved;
}

function validAccessToken(array $saved): array
{
    if (!empty($saved['access_token']) && (int) ($saved['expires_at'] ?? 0) > time() + 60) {
        return $saved;
    }
    return refreshAccessToken($saved);
}

function finishCallback(): void
{
    if (!empty($_GET['error'])) {
        http_response_code(400);
        exit('Spotify authorization was declined. You can close this window.');
    }
    $expectedState = (string) ($_SESSION['spotify_oauth_state'] ?? '');
    $actualState = (string) ($_GET['state'] ?? '');
    unset($_SESSION['spotify_oauth_state']);
    if ($expectedState === '' || !hash_equals($expectedState, $actualState) || empty($_GET['code'])) {
        http_response_code(400);
        exit('Spotify authorization could not be verified. Return to ishMusic and try again.');
    }
    if (spotifyAccountIsBound()) {
        header('Location: /ishStuff/ishMusic/#spotifyArtist', true, 303);
        exit;
    }
    if (clientSecret() === '') {
        http_response_code(500);
        exit('The site administrator must configure ISHPAGE_SPOTIFY_CLIENT_SECRET on the server.');
    }
    [$status, $response] = spotifyRequest(
        'https://accounts.spotify.com/api/token',
        'POST',
        [
            'Authorization: Basic ' . base64_encode(SPOTIFY_CLIENT_ID . ':' . clientSecret()),
            'Content-Type: application/x-www-form-urlencoded',
        ],
        http_build_query([
            'grant_type' => 'authorization_code',
            'code' => (string) $_GET['code'],
            'redirect_uri' => SPOTIFY_REDIRECT_URI,
        ])
    );
    if ($status < 200 || $status >= 300 || empty($response['access_token']) || empty($response['refresh_token'])) {
        http_response_code(502);
        $reason = (string) ($response['error_description'] ?? $response['error'] ?? ('HTTP ' . $status));
        exit('Spotify could not complete authorization: ' . htmlspecialchars($reason, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '. Check the client credentials and redirect URI.');
    }
    $lockHandle = @fopen(tokenPath() . '.lock', 'c');
    if ($lockHandle === false || !flock($lockHandle, LOCK_EX)) {
        if (is_resource($lockHandle)) {
            fclose($lockHandle);
        }
        http_response_code(500);
        exit('The site could not lock the Spotify account binding.');
    }
    try {
        if (!spotifyAccountIsBound()) {
            saveToken([
                'access_token' => $response['access_token'],
                'refresh_token' => $response['refresh_token'],
                'expires_at' => time() + (int) ($response['expires_in'] ?? 3600),
            ]);
        }
    } catch (Throwable $error) {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
        http_response_code(500);
        exit('Spotify connected, but the site could not securely save the refresh token.');
    }
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
    header('Location: /ishStuff/ishMusic/#spotifyArtist', true, 303);
    exit;
}

function getArtistSummary(): void
{
    $saved = validAccessToken(readSavedToken());
    if (empty($saved['access_token'])) {
        jsonResponse(['connected' => false]);
    }

    $after = (int) floor((time() - 7 * 24 * 60 * 60) * 1000);
    $url = 'https://api.spotify.com/v1/me/player/recently-played?' . http_build_query(['after' => $after, 'limit' => 50]);
    try {
        $listeningDb = spotifyListeningDb();
    } catch (Throwable $error) {
        error_log('Spotify listening database is unavailable: ' . $error->getMessage());
        jsonResponse(['error' => 'Spotify listening history storage is not configured.'], 503);
    }
    $recentTrack = null;
    $pages = 0;
    while ($url !== '' && $pages < 20) {
        [$status, $page] = spotifyRequest($url, 'GET', ['Authorization: Bearer ' . $saved['access_token']]);
        if ($status === 401) {
            $saved = refreshAccessToken($saved);
            if (empty($saved['access_token'])) {
                jsonResponse(['error' => 'Spotify authorization expired. Reconnect the account.'], 401);
            }
            [$status, $page] = spotifyRequest($url, 'GET', ['Authorization: Bearer ' . $saved['access_token']]);
        }
        if ($status < 200 || $status >= 300) {
            jsonResponse(['error' => 'Spotify could not return recent listening history (HTTP ' . $status . ').'], 502);
        }
        $items = $page['items'] ?? [];
        foreach ($items as $item) {
            try {
                $playedAt = new DateTimeImmutable((string) ($item['played_at'] ?? ''));
            } catch (Throwable $error) {
                continue;
            }
            $playedAtUnix = $playedAt->getTimestamp();
            $track = $item['track'] ?? [];
            $trackId = (string) ($track['id'] ?? '');
            if ($trackId === '') {
                continue;
            }
            try {
                storeSpotifyPlay($listeningDb, $item, $playedAt);
            } catch (Throwable $error) {
                error_log('Could not store Spotify listening history: ' . $error->getMessage());
                jsonResponse(['error' => 'Spotify listening history could not be saved.'], 503);
            }
            if ($playedAtUnix < time() - 7 * 24 * 60 * 60) {
                continue;
            }
            // Spotify orders history newest first. Preserve the first usable
            // item across pages for the idle playback fallback.
            if ($recentTrack === null) {
                $recentTrack = [
                    'artist' => (string) ($track['artists'][0]['name'] ?? 'Unknown artist'),
                    'track' => (string) ($track['name'] ?? 'Unknown track'),
                    'trackUrl' => (string) ($track['external_urls']['spotify'] ?? ('https://open.spotify.com/track/' . rawurlencode($trackId))),
                    'image' => (string) ($track['album']['images'][0]['url'] ?? ''),
                ];
            }
        }
        $url = (string) ($page['next'] ?? '');
        $pages++;
    }
    $since = gmdate('Y-m-d H:i:s.v', time() - 7 * 24 * 60 * 60);
    $topArtistQuery = $listeningDb->prepare('SELECT artist_id, artist_name, artist_url, COUNT(*) AS plays FROM ishmusic_spotify_plays WHERE played_at >= ? GROUP BY artist_id, artist_name, artist_url ORDER BY plays DESC, artist_name ASC LIMIT 1');
    $topArtistQuery->execute([$since]);
    $winner = $topArtistQuery->fetch();
    if (!$winner) {
        $summary = ['connected' => true, 'artist' => null, 'recentTrack' => $recentTrack];
        @file_put_contents(artistCachePath(), json_encode($summary + ['cached_at' => time()]), LOCK_EX);
        jsonResponse($summary);
    }
    $winnerId = (string) $winner['artist_id'];
    $topTrackQuery = $listeningDb->prepare('SELECT track_name, track_url, COUNT(*) AS plays FROM ishmusic_spotify_plays WHERE artist_id = ? AND played_at >= ? GROUP BY track_id, track_name, track_url ORDER BY plays DESC, track_name ASC LIMIT 1');
    $topTrackQuery->execute([$winnerId, $since]);
    $topTrack = $topTrackQuery->fetch() ?: [];
    [$artistStatus, $artistInfo] = spotifyRequest(
        'https://api.spotify.com/v1/artists/' . rawurlencode($winnerId),
        'GET',
        ['Authorization: Bearer ' . $saved['access_token']]
    );
    $artistImage = '';
    if ($artistStatus >= 200 && $artistStatus < 300 && !empty($artistInfo['images'][0]['url'])) {
        $artistImage = (string) $artistInfo['images'][0]['url'];
    }
    $playback = null;
    [$playbackStatus, $playbackData] = spotifyRequest(
        'https://api.spotify.com/v1/me/player/currently-playing',
        'GET',
        ['Authorization: Bearer ' . $saved['access_token']]
    );
    if ($playbackStatus === 401) {
        $saved = refreshAccessToken($saved);
        if (!empty($saved['access_token'])) {
            [$playbackStatus, $playbackData] = spotifyRequest(
                'https://api.spotify.com/v1/me/player/currently-playing',
                'GET',
                ['Authorization: Bearer ' . $saved['access_token']]
            );
        }
    }
    if ($playbackStatus >= 200 && $playbackStatus < 300 && !empty($playbackData['item'])) {
        $playbackTrack = $playbackData['item'];
        $playbackArtist = (string) ($playbackTrack['artists'][0]['name'] ?? 'Unknown artist');
        $playbackId = (string) ($playbackTrack['id'] ?? '');
        $playback = [
            'artist' => $playbackArtist,
            'track' => (string) ($playbackTrack['name'] ?? 'Unknown track'),
            'trackUrl' => (string) ($playbackTrack['external_urls']['spotify'] ?? ($playbackId !== '' ? 'https://open.spotify.com/track/' . rawurlencode($playbackId) : 'https://open.spotify.com/')),
            'image' => (string) ($playbackTrack['album']['images'][0]['url'] ?? ''),
            'isPlaying' => !empty($playbackData['is_playing']),
        ];
    }

    $summary = [
        'connected' => true,
        'artist' => $winner['artist_name'],
        'artistUrl' => $winner['artist_url'],
        'image' => $artistImage,
        'track' => $topTrack['track_name'] ?? '',
        'trackUrl' => $topTrack['track_url'] ?? '',
        'playback' => $playback,
        'recentTrack' => $recentTrack,
    ];
    @file_put_contents(artistCachePath(), json_encode($summary + ['cached_at' => time()]), LOCK_EX);
    jsonResponse($summary);
}

$secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params(['httponly' => true, 'secure' => $secure, 'samesite' => 'Lax', 'path' => '/']);
session_start();
$action = (string) ($_GET['action'] ?? 'callback');

if ($action === 'artist') {
    if (clientSecret() === '') {
        jsonResponse(['connected' => false, 'configured' => false]);
    }
    getArtistSummary();
}

if ($action === 'connect') {
    if (clientSecret() === '') {
        http_response_code(503);
        exit('The site administrator must configure ISHPAGE_SPOTIFY_CLIENT_SECRET on the server before connecting Spotify.');
    }
    if (spotifyAccountIsBound()) {
        header('Location: /ishStuff/ishMusic/#spotifyArtist', true, 303);
        exit;
    }
    $state = bin2hex(random_bytes(24));
    $_SESSION['spotify_oauth_state'] = $state;
    $authorize = 'https://accounts.spotify.com/authorize?' . http_build_query([
        'client_id' => SPOTIFY_CLIENT_ID,
        'response_type' => 'code',
        'redirect_uri' => SPOTIFY_REDIRECT_URI,
        'scope' => SPOTIFY_SCOPE,
        'state' => $state,
    ]);
    header('Location: ' . $authorize, true, 302);
    exit;
}

if ($action === 'callback') {
    if (!empty($_GET['code']) || !empty($_GET['error'])) {
        finishCallback();
    }
    jsonResponse(['error' => 'Unknown Spotify action.'], 400);
}

jsonResponse(['error' => 'Unknown Spotify action.'], 400);
