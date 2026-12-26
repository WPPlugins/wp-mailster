<?php
/**
 * Discover password-mailbox settings for the mailing list editor.
 * @license GPL-2.0-or-later
 */
if (!defined('ABSPATH')) {
    exit;
}

class MstServerDiscovery
{
    private const XML_LIMIT = 131072;
    private $deadline;

    private static function validHost($host) {
        return strlen($host) <= 253
            && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*$/iD', $host)
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME);
    }

    public function discover($email, $side) {
        if (!is_email($email) || !in_array($side, array('in', 'out'), true)) {
            return null;
        }
        $domain = strtolower(substr(strrchr($email, '@'), 1));
        if (!self::validHost($domain)) {
            return null;
        }
        $this->deadline = microtime(true) + 18;
        $ispdb = 'https://autoconfig.thunderbird.net/v1.1/';
        $query = '?emailaddress=' . rawurlencode($email);
        $urls = array(
            'https://autoconfig.' . $domain . '/.well-known/client-autoconfig.xml' . $query,
            'https://autoconfig.' . $domain . '/mail/config-v1.1.xml' . $query,
            'https://' . $domain . '/.well-known/autoconfig/mail/config-v1.1.xml',
            $ispdb . $domain
        );
        foreach ($urls as $url) {
            $settings = $this->parseXml($this->requestXml($url), $email, $side);
            if ($settings) {
                return $settings;
            }
        }

        $settings = $this->fromSrv($domain, $email, $side);
        if ($settings) {
            return $settings;
        }

        $hosts = array('autodiscover.' . $domain, $domain);
        $srv = $this->chooseSrv($this->records('_autodiscover._tcp.' . $domain, DNS_SRV));
        if ($srv && (int)$srv['port'] === 443) {
            $hosts[] = rtrim($srv['target'], '.');
        }
        foreach (array_unique($hosts) as $host) {
            $settings = $this->autodiscover('https://' . $host . '/autodiscover/autodiscover.xml', $email, $side);
            if ($settings) {
                return $settings;
            }
        }

        // MX hosts receive mail. Only use their domain as a key in the curated ISPDB.
        $mx = $this->records($domain, DNS_MX);
        usort($mx, static function ($a, $b) { return $a['pri'] <=> $b['pri']; });
        $tried = array($domain => true);
        foreach ($mx as $record) {
            $host = strtolower(rtrim($record['target'], '.'));
            while (self::validHost($host) && count($tried) <= 6 && microtime(true) < $this->deadline) {
                if (!isset($tried[$host])) {
                    $tried[$host] = true;
                    $settings = $this->parseXml($this->requestXml($ispdb . $host), $email, $side);
                    if ($settings) {
                        return $settings;
                    }
                }
                $host = substr($host, strpos($host, '.') + 1);
            }
        }
        return null;
    }

    private function autodiscover($url, $email, $side) {
        // Some hosted mailboxes delegate via a POX response instead of an HTTP redirect.
        for ($hop = 0; $hop < 3; $hop++) {
            $body = '<Autodiscover xmlns="http://schemas.microsoft.com/exchange/autodiscover/outlook/requestschema/2006">'
                . '<Request><EMailAddress>' . htmlspecialchars($email, ENT_XML1, 'UTF-8') . '</EMailAddress>'
                . '<AcceptableResponseSchema>http://schemas.microsoft.com/exchange/autodiscover/outlook/responseschema/2006a</AcceptableResponseSchema>'
                . '</Request></Autodiscover>';
            $doc = $this->document($this->requestXml($url, $body));
            if (!$doc || $doc->documentElement->localName !== 'Autodiscover') {
                break;
            }
            $xpath = new DOMXPath($doc);
            $account = '/*/*[local-name()="Response"]/*[local-name()="Account"]';
            $action = strtolower(trim($xpath->evaluate('string(' . $account . '/*[local-name()="Action"])')));
            if ($action === 'redirecturl') {
                $url = trim($xpath->evaluate('string(' . $account . '/*[local-name()="RedirectUrl"])'));
            } elseif ($action === 'redirectaddr') {
                $email = trim($xpath->evaluate('string(' . $account . '/*[local-name()="RedirectAddr"])'));
                if (!is_email($email)) {
                    break;
                }
                $url = 'https://autodiscover.' . substr(strrchr($email, '@'), 1) . '/autodiscover/autodiscover.xml';
            } else {
                return $this->parseSettings($doc, $email, $side);
            }
        }
        return null;
    }

    protected function requestXml($url, $body = null) {
        // Validate every hop and keep redirects from downgrading transport security.
        for ($hop = 0; $hop < 3 && microtime(true) < $this->deadline; $hop++) {
            $parts = wp_parse_url($url);
            if (!$parts || ($parts['scheme'] ?? '') !== 'https' || !self::validHost($parts['host'] ?? '')
                || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port'] !== 443)) {
                break;
            }
            $args = array('method' => 'GET', 'redirection' => 0, 'limit_response_size' => self::XML_LIMIT + 1,
                'timeout' => min(2.5, $this->deadline - microtime(true)), 'headers' => array('Accept' => 'application/xml, text/xml'));
            if ($body !== null) {
                $args['method'] = 'POST';
                $args['headers']['Content-Type'] = 'text/xml; charset=utf-8';
                $args['body'] = $body;
            }
            $response = wp_safe_remote_request($url, $args);
            if (is_wp_error($response)) {
                break;
            }
            $code = (int)wp_remote_retrieve_response_code($response);
            if ($code === 200) {
                return wp_remote_retrieve_body($response);
            }
            $location = wp_remote_retrieve_header($response, 'location');
            if (!$location || !in_array($code, array(301, 302, 303, 307, 308), true)) {
                break;
            }
            $url = WP_Http::make_absolute_url($location, $url);
            if ($code === 303) {
                $body = null;
            }
        }
        return '';
    }

    protected function records($name, $type) {
        if (!function_exists('dns_get_record') || microtime(true) >= $this->deadline) {
            return array();
        }
        return @dns_get_record($name . '.', $type) ?: array();
    }

    private function fromSrv($domain, $email, $side) {
        // At equal priority prefer IMAP and implicit TLS. Apply weights within one service.
        $services = $side === 'in'
            ? array('imaps' => array('imap', 'ssl'), 'imap' => array('imap', 'starttls'),
                    'pop3s' => array('pop3', 'ssl'), 'pop3' => array('pop3', 'starttls'))
            : array('submissions' => array('smtp', 'ssl'), 'submission' => array('smtp', 'tls'));
        $best = null;
        $priority = PHP_INT_MAX;
        foreach ($services as $service => list($protocol, $secure)) {
            $record = $this->chooseSrv($this->records('_' . $service . '._tcp.' . $domain, DNS_SRV));
            if ($record && (int)$record['pri'] < $priority) {
                $priority = (int)$record['pri'];
                $best = $this->settings($protocol, $record['target'], $record['port'], $secure, $email, $side === 'out');
            }
        }
        return $best;
    }

    private function chooseSrv($records) {
        $eligible = array();
        $priority = PHP_INT_MAX;
        $total = 0;
        foreach ($records as $r) {
            if (!self::validHost(rtrim($r['target'], '.')) || !$this->validPort($r['port']) || $r['pri'] > $priority) {
                continue;
            }
            if ($r['pri'] < $priority) {
                $eligible = array();
                $total = 0;
                $priority = $r['pri'];
            }
            $eligible[] = $r;
            $total += $r['weight'];
        }
        if (!$eligible || !$total) {
            return $eligible ? $eligible[array_rand($eligible)] : null;
        }
        $pick = wp_rand(1, $total);
        foreach ($eligible as $r) {
            $pick -= $r['weight'];
            if ($pick <= 0) {
                return $r;
            }
        }
    }

    private function validPort($port) {
        return ctype_digit((string)$port) && (int)$port > 0 && (int)$port <= 65535;
    }

    private function settings($protocol, $host, $port, $secure, $username, $auth) {
        $host = strtolower(rtrim($host, '.'));
        if (!self::validHost($host) || !$this->validPort($port) || !$secure) {
            return null;
        }
        return array('protocol' => $protocol, 'host' => $host, 'port' => (int)$port, 'secure' => $secure,
            'username' => preg_match('/[[:cntrl:]]/', $username) ? '' : $username, 'auth' => (int)$auth);
    }

    private function document($xml) {
        if (!$xml || strlen($xml) > self::XML_LIMIT || strpos($xml, "\0") !== false
            || stripos($xml, '<!DOCTYPE') !== false || !class_exists('DOMDocument')) {
            return null;
        }
        $doc = new DOMDocument();
        if (!@$doc->loadXML($xml, LIBXML_NONET) || $doc->doctype) {
            return null;
        }
        return $doc;
    }

    public function parseXml($xml, $email, $side) {
        $doc = $this->document($xml);
        return $doc ? $this->parseSettings($doc, $email, $side) : null;
    }

    private function parseSettings($doc, $email, $side) {
        $xpath = new DOMXPath($doc);
        $mozilla = $doc->documentElement->localName === 'clientConfig';
        if ($mozilla) {
            $tag = $side === 'in' ? 'incomingServer' : 'outgoingServer';
            $path = '/*/*[local-name()="emailProvider"]/*[local-name()="' . $tag . '"]';
        } elseif ($doc->documentElement->localName === 'Autodiscover') {
            $path = '/*/*[local-name()="Response"]/*[local-name()="Account"]/*[local-name()="Protocol"]';
        } else {
            return null;
        }
        $at = strrpos($email, '@');
        $replace = array('%EMAILADDRESS%' => $email, '%EMAILLOCALPART%' => substr($email, 0, $at),
            '%EMAILDOMAIN%' => strtolower(substr($email, $at + 1)));
        $best = null;
        $bestRank = PHP_INT_MAX;
        foreach ($xpath->query($path) as $node) {
            $fields = array();
            $methods = array();
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    $fields[$child->localName] = trim($child->textContent);
                    if ($child->localName === 'authentication') {
                        $methods[] = strtolower(trim($child->textContent));
                    }
                }
            }
            $protocol = strtolower($mozilla ? $node->getAttribute('type') : ($fields['Type'] ?? ''));
            if (!in_array($protocol, $side === 'in' ? array('imap', 'pop3') : array('smtp'), true)) {
                continue;
            }
            $candidate = $mozilla ? $this->fromAutoconfig($protocol, $fields, $methods, $replace)
                : $this->fromAutodiscover($protocol, $fields, $email);
            if (!$candidate) {
                continue;
            }
            // Prefer a usable password configuration, then IMAP, then provider order.
            $rank = (!empty($candidate['needsOAuth']) ? 2 : 0) + ($protocol === 'pop3' ? 1 : 0);
            if ($rank < $bestRank) {
                $best = $candidate;
                $bestRank = $rank;
            }
        }
        return $best;
    }

    private function fromAutoconfig($protocol, $fields, $methods, $replace) {
        $smtp = $protocol === 'smtp';
        $socket = strtolower($fields['socketType'] ?? '');
        $secure = array('ssl' => 'ssl', 'starttls' => $smtp ? 'tls' : 'starttls')[$socket] ?? '';
        $host = strtr($fields['hostname'] ?? '', $replace);
        $username = strtr($fields['username'] ?? '%EMAILADDRESS%', $replace);
        $supported = array_intersect($methods, array('password-cleartext', 'password-encrypted', 'plain', 'secure', 'none'));
        $needsOAuth = $methods && !$supported;
        if ($needsOAuth && !in_array('oauth2', $methods, true)) {
            return null;
        }
        $method = reset($supported);
        $auth = $smtp ? $method !== 'none' : in_array($method, array('password-encrypted', 'secure'), true);
        if ($method === 'none' || preg_match('/%[A-Z_]+%/', $username)) {
            $username = '';
        }
        $settings = $this->settings($protocol, $host, $fields['port'] ?? '', $secure, $username, $auth);
        if ($settings) {
            $settings['needsOAuth'] = $needsOAuth;
        }
        return $settings;
    }

    private function fromAutodiscover($protocol, $fields, $email) {
        $smtp = $protocol === 'smtp';
        $port = $fields['Port'] ?? '';
        $encryption = strtolower($fields['Encryption'] ?? $fields['SSL'] ?? 'on');
        $starttls = $smtp ? 'tls' : 'starttls';
        $implicit = in_array((int)$port, array(465, 993, 995), true);
        $secure = array(
            'ssl' => 'ssl',
            'starttls' => $starttls,
            'tls' => $implicit ? 'ssl' : $starttls,
            'auto' => $implicit ? 'ssl' : $starttls,
            'on' => in_array((int)$port, array(25, 110, 143, 587), true) ? $starttls : 'ssl'
        );
        $auth = $smtp ? strtolower($fields['AuthRequired'] ?? 'on') !== 'off'
            : strtolower($fields['SPA'] ?? 'off') === 'on';
        $username = !empty($fields['LoginName']) ? $fields['LoginName'] : $email;
        return $this->settings($protocol, $fields['Server'] ?? '', $port, $secure[$encryption] ?? '',
            $smtp && !$auth ? '' : $username, $auth);
    }
}
