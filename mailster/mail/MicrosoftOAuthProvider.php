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

    public function getScopes(){
        return array(
            'openid',
            'email',
            'profile',
            'offline_access',
            'https://outlook.office.com/IMAP.AccessAsUser.All'
        );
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
