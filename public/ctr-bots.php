<?php
// Czech Th!s Report — crawler log. Sends nothing for human visitors.
(function () {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if (!preg_match('/Googlebot|bingbot|SeznamBot|Applebot|YandexBot|DuckDuckBot|OAI-SearchBot|ChatGPT-User|GPTBot|PerplexityBot|Perplexity-User|Claude-SearchBot|Claude-User|ClaudeBot|meta-externalagent|CCBot|Bytespider|Amazonbot/i', $ua)) return;
    $path = $_SERVER['REQUEST_URI'] ?? '/';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    register_shutdown_function(function () use ($ua, $path, $ip) {
        $key = $_ENV['CTR_BOTS_KEY'] ?? ''; // from .env, loaded by app/bootstrap.php after this file
        if ($key === '') return;
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        $ch = curl_init('https://report.czech-this.com/api/bots');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['s' => 'kXb69J7lC8Gn', 'k' => $key, 'ua' => $ua, 'ip' => $ip, 'path' => $path, 'status' => http_response_code()]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 1,
            CURLOPT_TIMEOUT => 2,
            CURLOPT_RETURNTRANSFER => true,
        ]);
        curl_exec($ch);
    });
})();
