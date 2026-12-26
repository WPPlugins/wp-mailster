<?php
/**
 * @copyright (C) 2016 - 2026 Holger Brandt IT Solutions
 * @license GNU/GPL, see license.txt
 */

if (!defined('ABSPATH')) {
    exit;
}

// WordPress has shipped both the global and the namespaced PHPMailer SMTP class.
if (class_exists('PHPMailer\\PHPMailer\\SMTP')) {
    class_alias('PHPMailer\\PHPMailer\\SMTP', 'MstSmtpBase');
} else {
    require_once ABSPATH . WPINC . '/class-smtp.php';
    class_alias('SMTP', 'MstSmtpBase');
}

class MstOAuthSmtp extends MstSmtpBase
{
    private $accessToken;
    private $personalOutlook;
    public $authenticationError = '';

    public function __construct($accessToken, $personalOutlook = false){
        $this->accessToken = $accessToken;
        $this->personalOutlook = $personalOutlook;
    }

    // Only offer XOAUTH2. WordPress bundles different PHPMailer OAuth helpers.
    public function authenticate($username, $password, ...$unused){
        $methods = $this->getServerExt('AUTH');
        if (!is_array($methods) || !in_array('XOAUTH2', $methods, true)) {
            $this->authenticationError = __('The SMTP server did not offer OAuth authentication. Check that authenticated SMTP is available for the mailbox.', 'wp-mailster');
            return false;
        }
        $response = base64_encode("user=" . $username . "\x01auth=Bearer " . $this->accessToken . "\x01\x01");
        if (!$this->sendCommand('AUTH', 'AUTH XOAUTH2', 334)) {
            $ok = false;
        } else {
            $ok = $this->sendCommand('OAuth TOKEN', $response, 235);
            // Gmail returns a 334 challenge on failure and expects an empty response.
            if (!$ok && substr($this->getLastReply(), 0, 3) === '334') {
                $this->sendCommand('AUTH End', '', 235);
            }
        }
        if (!$ok) {
            $disabled = stripos($this->getLastReply(), 'SmtpClientAuthentication is disabled') !== false;
            if (!$disabled) {
                $this->authenticationError = __('The mail provider rejected SMTP authorization. Check sending permission and reconnect the mailbox.', 'wp-mailster');
            } elseif ($this->personalOutlook) {
                $this->authenticationError = __('Microsoft reports that authenticated SMTP is disabled for this Outlook.com account. Open Help in Outlook.com and ask support to check SMTP access for this mailbox.', 'wp-mailster');
            } else {
                $this->authenticationError = __('Microsoft reports that authenticated SMTP is disabled. Check the mailbox and organization SMTP AUTH settings.', 'wp-mailster');
            }
        }
        return $ok;
    }
}
