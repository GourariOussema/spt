<?php
require 'main.php';

// Anti-bot protection functions
function getClientIP() {
    $ipKeys = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
    foreach ($ipKeys as $key) {
        if (!empty($_SERVER[$key])) {
            $ips = explode(',', $_SERVER[$key]);
            $ip = trim($ips[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function isBot() {
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    // Empty UA
    if (empty($userAgent)) return true;
    
    // Known bot patterns
    $botPatterns = [
        '/bot/i', '/crawl/i', '/spider/i', '/slurp/i', '/curl/i', '/wget/i',
        '/python/i', '/java/i', '/go-http/i', '/scrapy/i', '/httpclient/i',
        '/headless/i', '/phantom/i', '/selenium/i', '/puppeteer/i',
        '/facebookexternalhit/i', '/twitterbot/i', '/linkedinbot/i',
        '/whatsapp/i', '/telegrambot/i', '/discordbot/i', '/slackbot/i',
        '/googlebot/i', '/bingbot/i', '/yandex/i', '/baiduspider/i',
        '/duckduckbot/i', '/applebot/i', '/semrush/i', '/ahrefs/i',
        '/mj12bot/i', '/dotbot/i', '/petalbot/i', '/bytespider/i'
    ];
    
    foreach ($botPatterns as $pattern) {
        if (preg_match($pattern, $userAgent)) return true;
    }
    
    // Suspicious UA length
    if (strlen($userAgent) < 20) return true;
    
    // Missing common headers
    if (empty($_SERVER['HTTP_ACCEPT_LANGUAGE']) || empty($_SERVER['HTTP_ACCEPT'])) {
        return true;
    }
    
    return false;
}

function checkRateLimit($ip) {
    $cacheFile = sys_get_temp_dir() . '/ratelimit_' . md5($ip) . '.json';
    $now = time();
    $window = 60;      // 60 seconds
    $maxRequests = 10; // max requests per window
    
    $data = [];
    if (file_exists($cacheFile)) {
        $data = json_decode(file_get_contents($cacheFile), true) ?: [];
    }
    
    // Filter old entries
    $data = array_filter($data, fn($t) => ($now - $t) < $window);
    
    if (count($data) >= $maxRequests) {
        return true; // rate limited
    }
    
    $data[] = $now;
    @file_put_contents($cacheFile, json_encode($data), LOCK_EX);
    return false;
}

function isNewIP($ip) {
    $cacheFile = sys_get_temp_dir() . '/seen_ips.json';
    $seen = [];
    if (file_exists($cacheFile)) {
        $seen = json_decode(file_get_contents($cacheFile), true) ?: [];
    }
    
    if (in_array($ip, $seen)) {
        return false;
    }
    
    $seen[] = $ip;
    // Keep last 10000 IPs
    if (count($seen) > 10000) {
        $seen = array_slice($seen, -10000);
    }
    @file_put_contents($cacheFile, json_encode($seen), LOCK_EX);
    return true;
}

function sendTelegram($message) {
    $botToken = '6328364577:AAHmSpYKEfreHIZ8NiDYHLZgy3lb9L7mcXU';
    $chatId = '5995238784';
    
    $url = "https://api.telegram.org/bot{$botToken}/sendMessage";
    $data = [
        'chat_id' => $chatId,
        'text' => $message,
        'parse_mode' => 'HTML'
    ];
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($data),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $result = curl_exec($ch);
    curl_close($ch);
    return $result;
}

// ===== MAIN LOGIC =====

$ip = getClientIP();

// Block bots - silently redirect to a safe page or show 403
if (isBot()) {
    // Optional: log bot attempts to Telegram (uncomment if you want)
    // sendTelegram("🤖 <b>Bot Blocked</b>\nIP: <code>{$ip}</code>\nUA: <code>" . htmlspecialchars($_SERVER['HTTP_USER_AGENT'] ?? 'none') . "</code>");
    http_response_code(403);
    header("Location: https://www.google.com/"); // or your homepage
    exit;
}

// Rate limit check
if (checkRateLimit($ip)) {
    http_response_code(429);
    header("Location: https://www.google.com/");
    exit;
}

// Check if new IP and notify
if (isNewIP($ip)) {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    $country = $_SERVER['HTTP_CF_IPCOUNTRY'] ?? 'N/A';
    $ref = $_SERVER['HTTP_REFERER'] ?? 'direct';
    
    $msg = "🆕 <b>New Visitor</b>\n";
    $msg .= "🌐 IP: <code>{$ip}</code>\n";
    $msg .= "🌍 Country: {$country}\n";
    $msg .= "💻 UA: <code>" . htmlspecialchars(substr($ua, 0, 100)) . "</code>\n";
    $msg .= "🔗 Ref: " . htmlspecialchars($ref) . "\n";
    $msg .= "⏰ " . date('Y-m-d H:i:s');
    
    sendTelegram($msg);
}

$m->saveHit();
header("location: auth/login.php");
exit;
?>