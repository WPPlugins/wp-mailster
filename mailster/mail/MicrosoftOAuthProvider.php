<?php
/**
 * @copyright (C) 2016 - 2026 Holger Brandt IT Solutions
 * @license GNU/GPL, see license.txt
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Not the droids
}

require_once dirname(__FILE__) . '/OAuthProvider.php';

class MstMicrosoftOAuthProvider extends MstOAuthProvider
{
    public function getProviderKey(){
        return MstConsts::OAUTH_PROVIDER_MICROSOFT;
    }

    public function getProviderLabel(){
        return __('Microsoft', 'wp-mailster');
    }

    public function getDefaultAuthorizationUri(){
        return 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize';
    }

    public function getDefaultTokenUri(){
        return 'https://login.microsoftonline.com/common/oauth2/v2.0/token';
    }

    public function getDefaultInboxHost(){
        return 'outlook.office365.com';
    }

    public function getSmtpHost($mailingList){
        return !empty($mailingList->mail_out_ms_personal) ? 'smtp-mail.outlook.com' : 'smtp.office365.com';
    }

    public function isPersonalAccount($tokenData){
        // Microsoft issues the same tenant ID for personal accounts, including custom email domains.
        $claims = $this->decodeIdTokenPayload($tokenData['id_token'] ?? '');
        return strtolower($claims['tid'] ?? '') === '9188040d-6c67-4c5b-b112-36a304b66dad';
    }

    public function hasSendingGrant($tokenData){
        $scopes = preg_split('/\s+/', trim($tokenData['scope'] ?? ''));
        $permissions = preg_replace('~^https://outlook\.office(?:365)?\.com/~i', '', array_map('strtolower', $scopes));
        return in_array('smtp.send', $permissions, true) && in_array('imap.accessasuser.all', $permissions, true);
    }

    public function getScopes($forSending = false){
        $scopes = array(
            'openid',
            'email',
            'profile',
            'offline_access',
            'https://outlook.office.com/IMAP.AccessAsUser.All'
        );
        if($forSending){
            $scopes[] = 'https://outlook.office.com/SMTP.Send';
        }
        return $scopes;
    }

    public function getAuthorizationParams($mailingList, $server, $redirectUri, $state){
        $params = parent::getAuthorizationParams($mailingList, $server, $redirectUri, $state);
        $params['response_mode'] = 'query';
        return $params;
    }

    public function getIdentityEmailClaimNames(){
        return array('preferred_username', 'email', 'upn', 'unique_name');
    }
}
