<?php
header('Content-Type: application/json; charset=utf-8');

function normalize_url($url) {
    $url = trim($url);
    if (!preg_match('~^https?://~i', $url)) {
        $url = 'https://' . $url;
    }
    return $url;
}

function fetch_html($url) {
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_USERAGENT => 'TrackingChecker/1.0',
        CURLOPT_SSL_VERIFYPEER => true
    ]);
    $html = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($err || !$html) {
        return null;
    }
    return $html;
}

function detect_gtm($html) {
    $hasGtmScript = preg_match('~googletagmanager\.com/gtm\.js\?id=GTM-[A-Z0-9]+~i', $html);
    preg_match_all('~GTM-[A-Z0-9]+~i', $html, $matches);
    $containers = array_values(array_unique($matches[0] ?? []));
    return [
        'found' => $hasGtmScript || !empty($containers),
        'containers' => $containers
    ];
}

function detect_ga($html) {
    $patterns = [
        'gtag\\(\'config\',\\s*\'G-[A-Z0-9]+\'',
        'www\\.googletagmanager\\.com/gtag/js\\?id=G-[A-Z0-9]+',
        'analytics\\.js',
        'ga\\(\'create\''
    ];
    foreach ($patterns as $p) {
        if (preg_match('~' . $p . '~i', $html)) {
            return true;
        }
    }
    return false;
}

function detect_meta_pixel($html) {
    $hasFbq = preg_match('~fbq\\(\'init\'~i', $html);
    $hasConnect = preg_match('~connect\\.facebook\\.net~i', $html);
    return $hasFbq || $hasConnect;
}

function detect_other_pixels($html) {
    $found = [];

    if (preg_match('~static\\.tiktok\\.com|analytics\\.tiktok\\.com~i', $html)) {
        $found[] = 'TikTok';
    }
    if (preg_match('~snapads\\.sc|sc-static\\.net~i', $html)) {
        $found[] = 'Snapchat';
    }
    if (preg_match('~px\\.ads\\.linkedin\\.com|snap\\.licdn\\.com~i', $html)) {
        $found[] = 'LinkedIn';
    }
    if (preg_match('~bat\\.bing\\.com~i', $html)) {
        $found[] = 'Microsoft/Bing';
    }

    return $found;
}

function detect_possible_serverside($html, $url) {
    $host = parse_url($url, PHP_URL_HOST);
    if (!$host) {
        return ['suspected' => false, 'evidence' => []];
    }

    $domainParts = explode('.', $host);
    $len = count($domainParts);
    $registrable = $len >= 2 ? $domainParts[$len-2] . '.' . $domainParts[$len-1] : $host;

    $evidence = [];

    if (preg_match_all('~https?://([a-z0-9.-]+)/[a-z0-9/_\-.]*?(collect|event|track)~i', $html, $matches)) {
        foreach ($matches[1] as $matchHost) {
            if (stripos($matchHost, $registrable) !== false) {
                $evidence[] = $matchHost;
            }
        }
    }

    $evidence = array_values(array_unique($evidence));

    return [
        'suspected' => !empty($evidence),
        'evidence' => $evidence
    ];
}

$url = isset($_GET['url']) ? $_GET['url'] : '';

if (!$url) {
    echo json_encode(['error' => 'Missing url parameter']);
    exit;
}

$url = normalize_url($url);
$html = fetch_html($url);

if ($html === null) {
    echo json_encode(['error' => 'Unable to fetch the URL']);
    exit;
}

$gtm  = detect_gtm($html);
$ga   = detect_ga($html);
$meta = detect_meta_pixel($html);
$otherPixels = detect_other_pixels($html);
$serverside  = detect_possible_serverside($html, $url);

echo json_encode([
    'url' => $url,
    'gtm' => $gtm,
    'google_analytics' => $ga,
    'meta_pixel' => $meta,
    'other_pixels' => $otherPixels,
    'server_side_tracking' => $serverside
], JSON_PRETTY_PRINT);
