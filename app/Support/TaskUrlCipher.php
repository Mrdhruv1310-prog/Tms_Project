<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;

class TaskUrlCipher
{
    private const KEY_MAP = [
        'task_view' => 'v',
        'status'    => 's',
        'category'  => 'c',
        'user_id'   => 'u',
        'group'     => 'g',
        'scope'     => 'p',
        'task_id'   => 't',
        'group_id'  => 'd',
    ];

    public static function encode(array $query, string $context = 'tasks', bool $bindUser = false): string
    {
        $clean = [];
        foreach ($query as $k => $v) {
            if ($v === null || $v === '' || $v === []) {
                continue;
            }
            $clean[(string) $k] = is_scalar($v) ? (string) $v : $v;
        }

        if ($clean === []) {
            return '';
        }

        ksort($clean);

        $compact = [];
        $extra = [];
        foreach ($clean as $k => $v) {
            if (isset(self::KEY_MAP[$k])) {
                $compact[self::KEY_MAP[$k]] = $v;
            } else {
                $extra[$k] = $v;
            }
        }

        if ($extra !== []) {
            $compact['_'] = $extra;
        }

        if ($bindUser && Auth::id()) {
            $compact['i'] = (string) Auth::id();
        }

        $rawPayload = json_encode($compact, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($rawPayload === false) {
            return '';
        }

        $compressed = gzdeflate($rawPayload, 9);
        $body = ($compressed !== false && strlen($compressed) < strlen($rawPayload))
            ? "\x01" . $compressed
            : "\x00" . $rawPayload;

        $encKey = self::deriveKey('enc', $context);
        $macKey = self::deriveKey('mac', $context);

        $nonce = random_bytes(6);
        $iv = hash_hkdf('sha256', $encKey . $nonce, 16, 'iv', '');
        $cipherText = openssl_encrypt($body, 'aes-256-ctr', $encKey, OPENSSL_RAW_DATA, $iv);
        if ($cipherText === false) {
            return '';
        }

        $tag = substr(hash_hmac('sha256', $context . $nonce . $cipherText, $macKey, true), 0, 6);

        return self::base64UrlEncode($nonce . $tag . $cipherText);
    }

    public static function decode(?string $token, string $context = 'tasks', bool $enforceUser = false): array
    {
        if (!is_string($token) || $token === '') {
            return [];
        }

        $raw = self::base64UrlDecode($token);
        if ($raw === null || strlen($raw) < 14) {
            return [];
        }

        $nonce = substr($raw, 0, 6);
        $tag = substr($raw, 6, 6);
        $cipherText = substr($raw, 12);

        $encKey = self::deriveKey('enc', $context);
        $macKey = self::deriveKey('mac', $context);

        $expectedTag = substr(hash_hmac('sha256', $context . $nonce . $cipherText, $macKey, true), 0, 6);
        if (!hash_equals($expectedTag, $tag)) {
            return [];
        }

        $iv = hash_hkdf('sha256', $encKey . $nonce, 16, 'iv', '');
        $body = openssl_decrypt($cipherText, 'aes-256-ctr', $encKey, OPENSSL_RAW_DATA, $iv);
        if ($body === false || strlen($body) < 2) {
            return [];
        }

        $flag = $body[0];
        $payloadStr = substr($body, 1);

        if ($flag === "\x01") {
            $payloadStr = @gzinflate($payloadStr);
            if ($payloadStr === false) {
                return [];
            }
        } elseif ($flag !== "\x00") {
            return [];
        }

        $compact = json_decode($payloadStr, true);
        if (!is_array($compact)) {
            return [];
        }

        if ($enforceUser && isset($compact['i']) && (string) $compact['i'] !== (string) Auth::id()) {
            return [];
        }

        $reverseMap = array_flip(self::KEY_MAP);
        $result = [];

        foreach ($compact as $k => $v) {
            if ($k === 'i') {
                continue;
            }
            if ($k === '_' && is_array($v)) {
                foreach ($v as $ek => $ev) {
                    $result[$ek] = $ev;
                }
                continue;
            }
            $result[$reverseMap[$k] ?? $k] = $v;
        }

        return $result;
    }

    private static function deriveKey(string $purpose, string $context): string
    {
        $appKey = (string) Config::get('app.key', '');
        $raw = str_starts_with($appKey, 'base64:')
            ? (base64_decode(substr($appKey, 7), true) ?: $appKey)
            : $appKey;

        return hash_hkdf('sha256', $raw ?: 'fallback-key', 32, "tms-short-{$purpose}-{$context}", '');
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): ?string
    {
        $pad = (4 - (strlen($data) % 4)) % 4;
        $decoded = base64_decode(strtr($data, '-_', '+/') . str_repeat('=', $pad), true);

        return $decoded === false ? null : $decoded;
    }
}
