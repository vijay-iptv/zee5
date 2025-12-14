<?php
/* =======================
   Generate Guest Token
======================= */
$bin = bin2hex(random_bytes(16));
$guestToken =
    substr($bin, 0, 8) . '-' .
    substr($bin, 8, 4) . '-' .
    substr($bin, 12, 4) . '-' .
    substr($bin, 16, 4) . '-' .
    substr($bin, 20);

/* =======================
   Generate DD Token
======================= */
$ddToken = base64_encode(json_encode([
    'schema_version' => '1',
    'os_name' => 'N/A',
    'os_version' => 'N/A',
    'platform_name' => 'Chrome',
    'platform_version' => '104',
    'device_name' => '',
    'app_name' => 'Web',
    'app_version' => '2.52.31',
    'player_capabilities' => [
        'audio_channel' => ['STEREO'],
        'video_codec' => ['H264'],
        'container' => ['MP4', 'TS'],
        'package' => ['DASH', 'HLS'],
        'resolution' => ['240p', 'SD', 'HD', 'FHD'],
        'dynamic_range' => ['SDR']
    ],
    'security_capabilities' => [
        'encryption' => ['WIDEVINE_AES_CTR'],
        'widevine_security_level' => ['L3'],
        'hdcp_version' => ['HDCP_V1', 'HDCP_V2', 'HDCP_V2_1', 'HDCP_V2_2']
    ]
]));

/* =======================
   Fetch Platform Token
======================= */
$platformHeaders = [
    "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/139.0.0.0 Safari/537.36"
];

$platformContext = stream_context_create([
    'http' => [
        'method'  => 'GET',
        'header'  => implode("\r\n", $platformHeaders),
        'timeout' => 15
    ]
]);

$platformResponse = @file_get_contents(
    'https://www.zee5.com/live-tv/aaj-tak/0-9-aajtak',
    false,
    $platformContext
);

if ($platformResponse === false) {
    exit("Your server IP is blocked.");
}

preg_match('/"gwapiPlatformToken"\s*:\s*"([^"]+)"/', $platformResponse, $m);
$platformToken = $m[1] ?? '';

if (!$platformToken) {
    exit("Platform token not found.");
}

/* =======================
   Fetch M3U8 URL
======================= */
$postPayload = json_encode([
    'x-access-token'   => $platformToken,
    'X-Z5-Guest-Token' => $guestToken,
    'x-dd-token'       => $ddToken
]);

$apiHeaders = [
    "Accept: application/json",
    "Content-Type: application/json",
    "Origin: https://www.zee5.com",
    "Referer: https://www.zee5.com/",
    "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/139.0.0.0 Safari/537.36",
    "Content-Length: " . strlen($postPayload)
];

$apiContext = stream_context_create([
    'http' => [
        'method'  => 'POST',
        'header'  => implode("\r\n", $apiHeaders),
        'content' => $postPayload,
        'timeout' => 20
    ]
]);

$apiUrl = 'https://spapi.zee5.com/singlePlayback/getDetails/secure?channel_id=0-9-9z583538'
    . '&device_id=' . $guestToken
    . '&platform_name=desktop_web&translation=en'
    . '&user_language=en,hi,te&country=IN'
    . '&state=&app_version=4.24.0'
    . '&user_type=guest&check_parental_control=false';

$apiResponse = @file_get_contents($apiUrl, false, $apiContext);

if ($apiResponse === false) {
    exit("Invalid API response.");
}

$apiData = json_decode($apiResponse, true);

if (
    !isset($apiData['keyOsDetails']['video_token']) ||
    !filter_var($apiData['keyOsDetails']['video_token'], FILTER_VALIDATE_URL)
) {
    exit("M3U8 URL not found.");
}

$m3u8Url = $apiData['keyOsDetails']['video_token'];

/* =======================
   Extract hdntl Cookie
======================= */
$userAgent = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/139.0.0.0 Safari/537.36";

$m3u8Context = stream_context_create([
    'http' => [
        'method'  => 'GET',
        'header'  => "User-Agent: $userAgent",
        'timeout' => 15
    ]
]);

$m3u8Content = @file_get_contents($m3u8Url, false, $m3u8Context);

if ($m3u8Content === false) {
    exit("Unable to load M3U8.");
}

if (preg_match('/hdntl=([^\s"]+)/', $m3u8Content, $h)) {
    echo $h[0];
    exit;
}

exit("hdntl token not found.");

?>
