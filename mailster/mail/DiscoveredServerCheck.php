<?php
/** Credential-free TLS check of a published mail endpoint. @license GPL-2.0-or-later */
if (!defined('ABSPATH')) {
    exit;
}

class MstDiscoveredServerCheck
{
    public static function check($settings) {
        $ports = array('imap' => array(143, 993), 'pop3' => array(110, 995), 'smtp' => array(25, 465, 587));
        $host = $settings['host'];
        $port = $settings['port'];
        $protocol = $settings['protocol'];
        if (!in_array($port, $ports[$protocol], true) || !function_exists('dns_get_record')
            || !function_exists('stream_socket_client') || !extension_loaded('openssl')
            || _wp_http_get_object()->block_request('https://' . $host)) {
            return null;
        }
        $records = @dns_get_record($host . '.', DNS_A | DNS_AAAA) ?: array();
        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? '';
            if (!self::publicAddress($ip)) {
                continue;
            }
            // Connect to this exact vetted address, but verify the certificate for the published host.
            $address = strpos($ip, ':') === false ? $ip : '[' . $ip . ']';
            $context = stream_context_create(array('ssl' => array('peer_name' => $host,
                'verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true)));
            $implicit = $settings['secure'] === 'ssl';
            $transport = $implicit ? 'tls' : 'tcp';
            $socket = @stream_socket_client("$transport://$address:$port", $errno, $error, 2, STREAM_CLIENT_CONNECT, $context);
            if (!$socket) {
                return false;
            }
            try {
                stream_set_timeout($socket, 2);
                $greetings = array('imap' => '/^\* (OK|PREAUTH)\b/i', 'pop3' => '/^\+OK\b/i', 'smtp' => '/^220 /');
                if (!self::reply($socket, $greetings[$protocol], $protocol === 'smtp')) {
                    return false;
                }
                if ($implicit) {
                    return true;
                }
                if ($protocol === 'smtp') {
                    fwrite($socket, "EHLO [127.0.0.1]\r\n");
                    if (!self::reply($socket, '/^250 /', true)) {
                        return false;
                    }
                }
                $commands = array('imap' => array('a1 STARTTLS', '/^a1 OK\b/i'),
                    'pop3' => array('STLS', '/^\+OK\b/i'), 'smtp' => array('STARTTLS', '/^220 /'));
                list($command, $expected) = $commands[$protocol];
                fwrite($socket, $command . "\r\n");
                return self::reply($socket, $expected, false)
                    && @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) === true;
            } finally {
                fclose($socket);
            }
        }
        return null;
    }

    private static function reply($socket, $expected, $multiline) {
        $deadline = microtime(true) + 2;
        for ($i = 0; $i < 50 && microtime(true) < $deadline; $i++) {
            $line = fgets($socket, 1024);
            if (!$line || substr($line, -1) !== "\n") {
                return false;
            }
            if (!$multiline || !preg_match('/^[0-9]{3}-/', $line)) {
                return (bool)preg_match($expected, $line);
            }
        }
        return false;
    }

    private static function publicAddress($ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (strpos($ip, ':') !== false) {
            // Global unicast only. Exclude documentation, protocol assignments and transition mechanisms.
            $ip = inet_ntop(inet_pton($ip));
            return preg_match('/^[23]/', $ip) && !preg_match('/^(2001:(:|[0-1]?[0-9a-f]{1,2}:|db8:)|2002:|3fff:)/i', $ip);
        }
        // Supplement PHP 7.4's private/reserved flags with special-purpose IPv4 ranges.
        $p = array_map('intval', explode('.', $ip));
        return $p[0] > 0 && $p[0] < 224 && !($p[0] === 100 && $p[1] >= 64 && $p[1] <= 127)
            && !($p[0] === 192 && (($p[1] === 0 && $p[2] <= 2) || ($p[1] === 88 && $p[2] === 99)))
            && !($p[0] === 198 && (in_array($p[1], array(18, 19), true) || ($p[1] === 51 && $p[2] === 100)))
            && !($p[0] === 203 && $p[1] === 0 && $p[2] === 113);
    }
}
