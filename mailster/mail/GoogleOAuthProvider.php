<?php
/**
 * @copyright (C) 2016 - 2026 Holger Brandt IT Solutions
 * @license GNU/GPL, see license.txt
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Not the droids
}

require_once dirname(__FILE__) . '/OAuthProvider.php';

class MstGoogleOAuthProvider extends MstOAuthProvider
{
    public function getProviderKey(){
        return MstConsts::OAUTH_PROVIDER_GOOGLE;
    }

    public function getProviderLabel(){
        return __('Google', 'wp-mailster');
    }

    public function getDefaultAuthorizationUri(){
        return 'https://accounts.google.com/o/oauth2/v2/auth';
    }

    public function getDefaultTokenUri(){
        return 'https://oauth2.googleapis.com/token';
    }

    public function getDefaultInboxHost(){
        return 'imap.gmail.com';
    }

    public function hasSendingGrant($tokenData){
        return !isset($tokenData['scope']) || in_array('https://mail.google.com/', preg_split('/\s+/', trim($tokenData['scope'])), true);
    }

    public function getSmtpHost($mailingList){
        return 'smtp.gmail.com';
    }

    public function getScopes($forSending = false){
        return array(
            'https://mail.google.com/',
            'openid',
            'email'
        );
    }

    public function getAuthorizationParams($mailingList, $server, $redirectUri, $state){
        $params = parent::getAuthorizationParams($mailingList, $server, $redirectUri, $state);
        $params['access_type'] = 'offline';
        $params['include_granted_scopes'] = 'true';
        $params['prompt'] = 'consent';
        return $params;
    }
}
