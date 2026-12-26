<?php
/**
 * @copyright (C) 2016 - 2026 Holger Brandt IT Solutions
 * @license GNU/GPL, see license.txt
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Not the droids
}

abstract class MstOAuthProvider
{
    const STATUS_NOT_CONNECTED = 'not_connected';
    const STATUS_CONNECTED = 'connected';
    const STATUS_RECONNECT_REQUIRED = 'reconnect_required';
    const STATUS_ERROR = 'error';
    const ACCESS_TOKEN_REFRESH_BUFFER_SECONDS = 1200;

    abstract public function getProviderKey();
    abstract public function getProviderLabel();
    abstract public function getDefaultAuthorizationUri();
    abstract public function getDefaultTokenUri();
    abstract public function getScopes($forSending = false);
    abstract public function hasSendingGrant($tokenData);
    abstract public function getSmtpHost($mailingList);
    abstract public function getDefaultInboxHost();

    public function getDefaultInboxPort(){
        return 993;
    }

    public function getDefaultInboxProtocol(){
        return 'imap';
    }

    public function getDefaultInboxSecureProtocol(){
        return 'ssl';
    }

    public function getDefaultInboxSecureAuthentication(){
        return 0;
    }

    public function getDefaultInboxConnectionParameter(){
        return '';
    }

    public function getScopeString($forSending = false){
        return implode(' ', $this->getScopes($forSending));
    }

    public function getStateTransientPrefix(){
        return 'wpmst_' . $this->getProviderKey() . '_oauth_state_';
    }

    public function getServerDisplayName(){
        return $this->getProviderLabel() . ' (IMAP OAuth)';
    }

    public function isServerConfigured($server){
        if(!$server){
            return false;
        }

        return (
            $this->getServerOAuthProvider($server) === $this->getProviderKey()
            && $this->getServerClientId($server) !== ''
            && $this->getServerClientSecret($server) !== ''
        );
    }

    public function isMailingListConnected($mailingList){
        if(!$mailingList){
            return false;
        }

        $refreshToken = isset($mailingList->mail_in_oauth_refresh_token) ? trim((string)$mailingList->mail_in_oauth_refresh_token) : '';
        return ($refreshToken !== '');
    }

    public function createAuthorizationState($listId, $serverId, $userId, $returnUrl, $forSending = false){
        $state = wp_generate_password(32, false, false);
        $payload = array(
            'list_id' => intval($listId),
            'server_id' => intval($serverId),
            'user_id' => intval($userId),
            'return_url' => (string)$returnUrl,
            'for_sending' => $forSending,
            'provider' => $this->getProviderKey(),
        );
        set_transient($this->getStateTransientPrefix() . $state, $payload, 15 * MINUTE_IN_SECONDS);
        MstFactory::getLogger()->debug($this->getLogPrefix() . ' authorization state created for list ID ' . intval($listId) . ', server ID ' . intval($serverId) . ', user ID ' . intval($userId));
        return $state;
    }

    public function consumeAuthorizationState($state){
        $state = trim((string)$state);
        if($state === ''){
            MstFactory::getLogger()->debug($this->getLogPrefix() . ' authorization state consume skipped: empty state');
            return false;
        }

        $payload = get_transient($this->getStateTransientPrefix() . $state);
        delete_transient($this->getStateTransientPrefix() . $state);
        if(is_array($payload)){
            MstFactory::getLogger()->debug($this->getLogPrefix() . ' authorization state consumed for list ID ' . intval($payload['list_id']) . ', server ID ' . intval($payload['server_id']) . ', user ID ' . intval($payload['user_id']));
        }else{
            MstFactory::getLogger()->debug($this->getLogPrefix() . ' authorization state consume failed: state not found or expired');
        }
        return (is_array($payload) ? $payload : false);
    }

    public function getAuthorizationUrl($mailingList, $server, $redirectUri, $returnUrl){
        $state = $this->createAuthorizationState($mailingList->id, $mailingList->server_inb_id, get_current_user_id(), $returnUrl, !empty($mailingList->mail_out_oauth));
        $params = $this->getAuthorizationParams($mailingList, $server, $redirectUri, $state);

        $loginHint = $this->getMailboxAddress($mailingList);
        if($loginHint !== ''){
            $params['login_hint'] = $loginHint;
        }

        MstFactory::getLogger()->debug($this->getLogPrefix() . ' authorization URL prepared for list ID ' . intval($mailingList->id) . ', server ID ' . intval($mailingList->server_inb_id) . ', login hint present: ' . ($loginHint !== '' ? 'yes' : 'no'));
        return add_query_arg($params, $this->getServerAuthorizationUri($server));
    }

    public function getAuthorizationParams($mailingList, $server, $redirectUri, $state){
        return array(
            'client_id' => $this->getServerClientId($server),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => $this->getScopeString(!empty($mailingList->mail_out_oauth)),
            'state' => $state,
        );
    }

    public function exchangeAuthorizationCode($server, $code, $redirectUri, $forSending = false){
        MstFactory::getLogger()->debug($this->getLogPrefix() . ' authorization code exchange requested for server provider ' . $this->getServerOAuthProvider($server) . ', redirect URI ' . $redirectUri);
        return $this->requestToken($server, array(
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
            'scope' => $this->getScopeString($forSending),
        ));
    }

    public function refreshAccessToken($server, $refreshToken, $forSending = false){
        MstFactory::getLogger()->debug($this->getLogPrefix() . ' access token refresh requested for server provider ' . $this->getServerOAuthProvider($server));
        return $this->requestToken($server, array(
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
            'scope' => $this->getScopeString($forSending),
        ));
    }

    public function getValidAccessToken($mailingList, $server){
        $accessToken = isset($mailingList->mail_in_oauth_access_token) ? trim((string)$mailingList->mail_in_oauth_access_token) : '';
        $expiresAt = isset($mailingList->mail_in_oauth_access_token_expires) ? trim((string)$mailingList->mail_in_oauth_access_token_expires) : '';
        if($accessToken !== '' && $this->isAccessTokenStillValid($expiresAt)){
            MstFactory::getLogger()->debug($this->getLogPrefix() . ' access token still valid for list ID ' . intval($mailingList->id) . ', expires at ' . $expiresAt);
            return $accessToken;
        }

        MstFactory::getLogger()->debug($this->getLogPrefix() . ' access token refresh needed for list ID ' . intval($mailingList->id) . ', current token present: ' . ($accessToken !== '' ? 'yes' : 'no') . ', expires at ' . ($expiresAt !== '' ? $expiresAt : '(empty)'));

        // Serialize refreshes from cron and connection checks; reload after acquiring
        // the lock because another request may already have rotated the token.
        $lockName = $this->acquireRefreshLock($mailingList->id);
        if($lockName === false){
            $mailingList->mail_in_oauth_last_error = __('OAuth refresh is busy or its lock could not be acquired. Please retry shortly; scheduled retrieval will retry automatically.', 'wp-mailster');
            return false;
        }
        try{
            $stored = $this->loadTokenState($mailingList->id);
            if(!$stored || intval($stored->server_inb_id) !== intval($mailingList->server_inb_id)
                || $stored->mail_in_auth_mode !== MstConsts::MAIL_AUTH_MODE_OAUTH2){
                $mailingList->mail_in_oauth_last_error = __('Mailbox settings changed or could not be loaded. Please reload and try again.', 'wp-mailster');
                return false;
            }
            foreach(get_object_vars($stored) as $field => $value){
                $mailingList->{$field} = $value;
            }
            return $this->refreshStoredAccessToken($mailingList, $server);
        } finally {
            $this->releaseRefreshLock($lockName);
        }
    }

    protected function acquireRefreshLock($listId){
        global $wpdb;
        $database = defined('DB_NAME') ? DB_NAME : '';
        $name = 'wpmst_oauth_' . sha1($database . ':' . $wpdb->prefix . ':' . intval($listId));
        return (string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $name)) === '1' ? $name : false;
    }

    protected function releaseRefreshLock($name){
        global $wpdb;
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
    }

    protected function loadTokenState($listId){
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            'SELECT server_inb_id, mail_out_oauth, mail_out_ms_personal, mail_in_auth_mode, mail_in_oauth_access_token, mail_in_oauth_access_token_expires,'
            . ' mail_in_oauth_refresh_token, mail_in_oauth_connected_email, mail_in_oauth_last_error, mail_in_oauth_last_refresh'
            . ' FROM ' . $wpdb->prefix . 'mailster_lists WHERE id = %d', intval($listId)
        ));
    }

    private function refreshStoredAccessToken($mailingList, $server){
        $accessToken = trim((string)$mailingList->mail_in_oauth_access_token);
        $expiresAt = (string)$mailingList->mail_in_oauth_access_token_expires;
        if($accessToken !== '' && $this->isAccessTokenStillValid($expiresAt)){
            return $accessToken;
        }
        $refreshToken = isset($mailingList->mail_in_oauth_refresh_token) ? trim((string)$mailingList->mail_in_oauth_refresh_token) : '';
        if($refreshToken === ''){
            MstFactory::getLogger()->debug($this->getLogPrefix() . ' access token refresh aborted for list ID ' . intval($mailingList->id) . ': no refresh token stored');
            $this->storeErrorForList($mailingList->id, $this->getMissingRefreshTokenMessage(), $mailingList);
            return false;
        }

        $forSending = isset($mailingList->mail_out_oauth) && (int)$mailingList->mail_out_oauth === MstConsts::OAUTH_SENDING_ACTIVE;
        $tokenData = $this->refreshAccessToken($server, $refreshToken, $forSending);
        if(!$this->isValidTokenSet($tokenData)){
            $errorMessage = $this->getRefreshFailureMessage($tokenData);
            $this->storeErrorForList($mailingList->id, $errorMessage, $mailingList);
            // A temporary provider outage need not interrupt retrieval while the
            // previous access token is still usable. Never do this for revoked grants.
            if(is_array($tokenData) && !empty($tokenData['retryable']) && $accessToken !== ''
                && strtotime($expiresAt . ' UTC') > time() + 60){
                return $accessToken;
            }
            return false;
        }

        if(!$this->storeTokenSetForList($mailingList->id, $tokenData, $this->getConnectedEmailFromTokenData($tokenData, $mailingList), $mailingList)){
            return false;
        }
        MstFactory::getLogger()->debug($this->getLogPrefix() . ' access token refreshed for list ID ' . intval($mailingList->id));
        return trim((string)$tokenData['access_token']);
    }

    public function getMailboxAddress($mailingList){
        if(!$mailingList){
            return '';
        }

        $connectedEmail = isset($mailingList->mail_in_oauth_connected_email) ? trim((string)$mailingList->mail_in_oauth_connected_email) : '';
        if($connectedEmail !== ''){
            return $connectedEmail;
        }

        return isset($mailingList->mail_in_user) ? trim((string)$mailingList->mail_in_user) : '';
    }

    public function getConnectionStatus($mailingList){
        if(!$mailingList){
            return self::STATUS_NOT_CONNECTED;
        }

        $refreshToken = isset($mailingList->mail_in_oauth_refresh_token) ? trim((string)$mailingList->mail_in_oauth_refresh_token) : '';
        if($refreshToken === ''){
            return self::STATUS_NOT_CONNECTED;
        }

        $lastError = isset($mailingList->mail_in_oauth_last_error) ? trim((string)$mailingList->mail_in_oauth_last_error) : '';
        if($lastError === ''){
            return self::STATUS_CONNECTED;
        }

        if($this->isReconnectRequiredError($lastError)){
            return self::STATUS_RECONNECT_REQUIRED;
        }

        return self::STATUS_ERROR;
    }

    public function getConnectionStatusLabel($mailingList){
        $status = $this->getConnectionStatus($mailingList);
        if($status === self::STATUS_CONNECTED){
            return __('OAuth authorized', 'wp-mailster');
        }
        if($status === self::STATUS_RECONNECT_REQUIRED){
            return __('Reconnect required', 'wp-mailster');
        }
        if($status === self::STATUS_ERROR){
            return __('Error', 'wp-mailster');
        }
        return __('Not connected', 'wp-mailster');
    }

    public function isReconnectRequiredError($errorMessage){
        $errorMessage = strtolower(trim((string)$errorMessage));
        if($errorMessage === ''){
            return false;
        }

        return (
            strpos($errorMessage, 'invalid_grant') !== false
            || strpos($errorMessage, 'interaction_required') !== false
            || strpos($errorMessage, 'consent_required') !== false
            || strpos($errorMessage, 'access_denied') !== false
            || strpos($errorMessage, 'token has been expired or revoked') !== false
            || strpos($errorMessage, 'token has been revoked') !== false
            || strpos($errorMessage, 'reconnect') !== false
        );
    }

    public function getMissingRefreshTokenMessage(){
        return sprintf(__('No %s OAuth refresh token is stored for this mailbox. Please reconnect the mailbox.', 'wp-mailster'), $this->getProviderLabel());
    }

    public function getRefreshFailureMessage($tokenData){
        $error = is_array($tokenData) && isset($tokenData['error']) && is_string($tokenData['error']) ? $tokenData['error'] : '';
        if(in_array($error, array('invalid_grant', 'interaction_required', 'consent_required', 'access_denied'), true)){
            return sprintf(__('%s OAuth authorization is no longer valid or was not granted. Please reconnect the mailbox.', 'wp-mailster'), $this->getProviderLabel()) . ' (' . $error . ')';
        }
        if(in_array($error, array('invalid_client', 'unauthorized_client'), true)){
            return sprintf(__('%s rejected the OAuth app credentials. Check the client ID and client secret in the server settings; the secret may have expired.', 'wp-mailster'), $this->getProviderLabel());
        }
        if(is_array($tokenData) && !empty($tokenData['retryable'])){
            return sprintf(__('%s OAuth is temporarily unavailable. Scheduled retrieval will retry automatically. Your authorization has been kept.', 'wp-mailster'), $this->getProviderLabel());
        }
        if(in_array($error, array('invalid_scope', 'invalid_request'), true)){
            return sprintf(__('%s rejected the OAuth request. Check the app permissions and server configuration.', 'wp-mailster'), $this->getProviderLabel());
        }
        return sprintf(__('Could not obtain a valid %s OAuth token response. Check the server configuration and try again.', 'wp-mailster'), $this->getProviderLabel());
    }

    public function isValidTokenSet($tokenData){
        return is_array($tokenData) && empty($tokenData['error'])
            && isset($tokenData['access_token']) && is_string($tokenData['access_token']) && trim($tokenData['access_token']) !== ''
            && isset($tokenData['expires_in']) && is_numeric($tokenData['expires_in']) && $tokenData['expires_in'] > 0
            && (!array_key_exists('refresh_token', $tokenData) || (is_string($tokenData['refresh_token']) && trim($tokenData['refresh_token']) !== ''))
            && (!array_key_exists('token_type', $tokenData) || (is_string($tokenData['token_type']) && strcasecmp($tokenData['token_type'], 'Bearer') === 0));
    }

    private function tokenStateWhere($listId, $mailingList){
        $where = array('id' => intval($listId));
        if($mailingList){
            if(isset($mailingList->mail_out_oauth)){
                $where['mail_out_oauth'] = (int)$mailingList->mail_out_oauth;
            }
            $where['server_inb_id'] = intval($mailingList->server_inb_id);
            $where['mail_in_auth_mode'] = $mailingList->mail_in_auth_mode;
            $where['mail_in_oauth_refresh_token'] = isset($mailingList->mail_in_oauth_refresh_token) ? $mailingList->mail_in_oauth_refresh_token : null;
            $where['mail_in_oauth_access_token'] = isset($mailingList->mail_in_oauth_access_token) ? $mailingList->mail_in_oauth_access_token : null;
        }
        return $where;
    }

    public function storeAuthorizationForList($mailingList, $tokenData){
        if(!$this->isValidTokenSet($tokenData)){
            $error = $this->getRefreshFailureMessage($tokenData);
        }elseif(!empty($mailingList->mail_out_oauth) && !$this->hasSendingGrant($tokenData)){
            $error = __('Sending permission was not granted. Authorize the mailbox again to enable sending.', 'wp-mailster');
        }elseif(empty($tokenData['refresh_token'])){
            $error = __('No refresh token was returned. Please reconnect and grant offline mailbox access. The previous authorization has not been replaced.', 'wp-mailster');
        }else{
            // Never combine a new mailbox's access token with an old identity or refresh token.
            $email = $this->getConnectedEmailFromTokenData($tokenData);
            if((int)($mailingList->mail_out_oauth ?? 0) === MstConsts::OAUTH_SENDING_PENDING
                && $this->isMailingListConnected($mailingList) && strcasecmp($email, $this->getMailboxAddress($mailingList)) !== 0){
                $error = __('Authorize sending with the account already connected to this list.', 'wp-mailster');
            }elseif($email !== ''){
                return $this->storeTokenSetForList($mailingList->id, $tokenData, $email, $mailingList, !empty($mailingList->mail_out_oauth));
            }else{
                $error = __('The authorized mailbox address could not be determined. Please reconnect and grant the requested identity permissions.', 'wp-mailster');
            }
        }
        $this->storeErrorForList($mailingList->id, $error, $mailingList);
        return false;
    }

    public function storeTokenSetForList($listId, $tokenData, $connectedEmail = '', $mailingList = null, $activateSending = false){
        global $wpdb;

        if(!$this->isValidTokenSet($tokenData)){
            return false;
        }

        $updates = array();
        $formats = array();
        if($activateSending){
            $updates['mail_out_oauth'] = MstConsts::OAUTH_SENDING_ACTIVE;
            $formats[] = '%d';
            if($this->getProviderKey() === MstConsts::OAUTH_PROVIDER_MICROSOFT){
                $updates['mail_out_ms_personal'] = (int)$this->isPersonalAccount($tokenData);
                $formats[] = '%d';
            }
        }

        if(array_key_exists('access_token', $tokenData)){
            $updates['mail_in_oauth_access_token'] = (string)$tokenData['access_token'];
            $formats[] = '%s';
        }

        if(array_key_exists('refresh_token', $tokenData) && trim((string)$tokenData['refresh_token']) !== ''){
            $updates['mail_in_oauth_refresh_token'] = (string)$tokenData['refresh_token'];
            $formats[] = '%s';
        }

        $updates['mail_in_oauth_last_error'] = '';
        $formats[] = '%s';

        if($connectedEmail !== ''){
            $updates['mail_in_oauth_connected_email'] = $connectedEmail;
            $formats[] = '%s';
        }elseif($mailingList && isset($mailingList->mail_in_oauth_connected_email) && trim((string)$mailingList->mail_in_oauth_connected_email) !== ''){
            $updates['mail_in_oauth_connected_email'] = $mailingList->mail_in_oauth_connected_email;
            $formats[] = '%s';
        }

        $updates['mail_in_oauth_last_refresh'] = gmdate('Y-m-d H:i:s');
        $formats[] = '%s';

        if(array_key_exists('expires_in', $tokenData)){
            $expiresIn = intval($tokenData['expires_in']);
            $updates['mail_in_oauth_access_token_expires'] = gmdate('Y-m-d H:i:s', time() + max(0, $expiresIn - 60));
            $formats[] = '%s';
        }

        if(count($updates) > 0){
            $previousSuppress = $wpdb->suppress_errors(true);
            try{
                $result = $wpdb->update(
                    $wpdb->prefix . 'mailster_lists',
                    $updates,
                    $this->tokenStateWhere($listId, $mailingList),
                    $formats
                );
            } finally {
                $wpdb->suppress_errors($previousSuppress);
            }
            if($result === false || $result === 0){
                // Zero affected rows can mean identical data, or a concurrent change.
                $stored = $result === 0 ? $this->loadTokenState($listId) : null;
                $matches = $stored && (!$mailingList || (
                    intval($stored->server_inb_id) === intval($mailingList->server_inb_id)
                    && $stored->mail_in_auth_mode === $mailingList->mail_in_auth_mode
                ));
                foreach($updates as $field => $value){
                    if(!$stored || !property_exists($stored, $field) || (string)$stored->{$field} !== (string)$value){
                        $matches = false;
                    }
                }
                if(!$matches){
                    $error = __('OAuth tokens could not be saved, or the mailbox settings changed during authorization. Please retry and check database availability.', 'wp-mailster');
                    MstFactory::getLogger()->error($this->getLogPrefix() . ' token persistence failed for list ID ' . intval($listId));
                    if($mailingList){
                        $this->storeErrorForList($listId, $error, $mailingList);
                    }
                    return false;
                }
            }
            MstFactory::getLogger()->debug($this->getLogPrefix() . ' token set stored for list ID ' . intval($listId) . ', connected email: ' . ($connectedEmail !== '' ? $connectedEmail : '(unchanged)') . ', access token updated: ' . (array_key_exists('access_token', $tokenData) ? 'yes' : 'no') . ', refresh token updated: ' . (array_key_exists('refresh_token', $tokenData) && trim((string)$tokenData['refresh_token']) !== '' ? 'yes' : 'no') . ', expires at: ' . (array_key_exists('mail_in_oauth_access_token_expires', $updates) ? $updates['mail_in_oauth_access_token_expires'] : '(unchanged)') . ', db result: ' . print_r($result, true));
        }else{
            MstFactory::getLogger()->debug($this->getLogPrefix() . ' token set store skipped for list ID ' . intval($listId) . ': no update fields');
        }

        if($mailingList && is_object($mailingList)){
            foreach($updates as $fieldName => $fieldValue){
                $mailingList->{$fieldName} = $fieldValue;
            }
        }
        return true;
    }

    public function storeErrorForList($listId, $errorMessage, $mailingList = null){
        global $wpdb;
        $previousSuppress = $wpdb->suppress_errors(true);
        try{
            $result = $wpdb->update(
                $wpdb->prefix . 'mailster_lists',
                array('mail_in_oauth_last_error' => $errorMessage),
                $this->tokenStateWhere($listId, $mailingList),
                array('%s')
            );
        } finally {
            $wpdb->suppress_errors($previousSuppress);
        }
        if($mailingList && is_object($mailingList)){
            $mailingList->mail_in_oauth_last_error = $errorMessage;
        }
        MstFactory::getLogger()->warning($this->getLogPrefix() . ' error stored for list ID ' . intval($listId) . ': ' . $errorMessage);
        return $result;
    }

    public function disconnectMailingList($listId){
        global $wpdb;
        MstFactory::getLogger()->debug($this->getLogPrefix() . ' disconnect requested for list ID ' . intval($listId));
        $result = $wpdb->update(
            $wpdb->prefix . 'mailster_lists',
            array(
                'mail_in_oauth_access_token' => null,
                'mail_in_oauth_access_token_expires' => null,
                'mail_in_oauth_refresh_token' => null,
                'mail_in_oauth_connected_email' => null,
                'mail_in_oauth_last_error' => '',
                'mail_in_oauth_last_refresh' => null,
            ),
            array('id' => intval($listId)),
            array('%s', '%s', '%s', '%s', '%s', '%s'),
            array('%d')
        );
        if($result === false){
            MstFactory::getLogger()->error($this->getLogPrefix() . ' disconnect could not be saved for list ID ' . intval($listId));
        }else{
            MstFactory::getLogger()->debug($this->getLogPrefix() . ' disconnected for list ID ' . intval($listId) . ', db result: ' . intval($result));
        }
        return $result;
    }

    public function decodeIdTokenPayload($idToken){
        $parts = explode('.', (string)$idToken);
        if(count($parts) !== 3){
            return false;
        }

        $payload = $this->base64UrlDecode($parts[1]);
        if($payload === false){
            return false;
        }

        $decoded = json_decode($payload, true);
        return (is_array($decoded) ? $decoded : false);
    }

    public function getConnectedEmailFromTokenData($tokenData, $mailingList = null){
        if(is_array($tokenData) && array_key_exists('id_token', $tokenData)){
            $payload = $this->decodeIdTokenPayload($tokenData['id_token']);
            if($payload){
                foreach($this->getIdentityEmailClaimNames() as $claimName){
                    if(array_key_exists($claimName, $payload) && trim((string)$payload[$claimName]) !== ''){
                        return trim((string)$payload[$claimName]);
                    }
                }
            }
        }

        if($mailingList && isset($mailingList->mail_in_oauth_connected_email) && trim((string)$mailingList->mail_in_oauth_connected_email) !== ''){
            return trim((string)$mailingList->mail_in_oauth_connected_email);
        }

        if($mailingList && isset($mailingList->mail_in_user)){
            return trim((string)$mailingList->mail_in_user);
        }

        return '';
    }

    public function getIdentityEmailClaimNames(){
        return array('email');
    }

    public function getServerAuthorizationUri($server){
        $uri = isset($server->oauth_auth_uri) ? trim((string)$server->oauth_auth_uri) : '';
        return ($uri !== '' ? $uri : $this->getDefaultAuthorizationUri());
    }

    public function getServerTokenUri($server){
        $uri = isset($server->oauth_token_uri) ? trim((string)$server->oauth_token_uri) : '';
        return ($uri !== '' ? $uri : $this->getDefaultTokenUri());
    }

    public function getServerOAuthProvider($server){
        return isset($server->oauth_provider) ? trim(strtolower((string)$server->oauth_provider)) : MstConsts::OAUTH_PROVIDER_NONE;
    }

    public function getServerClientId($server){
        return isset($server->oauth_client_id) ? trim((string)$server->oauth_client_id) : '';
    }

    public function getServerClientSecret($server){
        return isset($server->oauth_client_secret) ? trim((string)$server->oauth_client_secret) : '';
    }

    protected function requestToken($server, $bodyParams){
        $log = MstFactory::getLogger();
        $grantType = array_key_exists('grant_type', $bodyParams) ? trim((string)$bodyParams['grant_type']) : '(unknown)';

        $body = array_merge(array(
            'client_id' => $this->getServerClientId($server),
            'client_secret' => $this->getServerClientSecret($server),
        ), $bodyParams);

        $log->debug($this->getLogPrefix() . ' token request started, grant type: ' . $grantType);

        $response = wp_remote_post($this->getServerTokenUri($server), array(
            'timeout' => 20,
            'body' => $body,
        ));

        if($response instanceof WP_Error){
            $log->error($this->getLogPrefix() . ' token request failed at HTTP transport');
            return array('error' => 'transport_error', 'retryable' => true);
        }

        $responseCode = intval(wp_remote_retrieve_response_code($response));
        $log->debug($this->getLogPrefix() . ' token request finished, grant type: ' . $grantType . ', HTTP status: ' . intval($responseCode));
        $responseBody = wp_remote_retrieve_body($response);
        $decoded = json_decode($responseBody, true);
        if($responseCode === 429 || $responseCode >= 500){
            return array('error' => 'temporarily_unavailable', 'retryable' => true);
        }
        if(is_array($decoded) && isset($decoded['error'])){
            // Do not propagate provider response bodies/descriptions: they can echo credentials.
            $knownErrors = array('invalid_grant', 'interaction_required', 'consent_required', 'access_denied', 'invalid_client', 'unauthorized_client', 'invalid_scope', 'invalid_request', 'temporarily_unavailable', 'server_error');
            $error = in_array($decoded['error'], $knownErrors, true) ? $decoded['error'] : 'oauth_error';
            return array('error' => $error, 'retryable' => in_array($error, array('temporarily_unavailable', 'server_error'), true));
        }
        if($responseCode < 200 || $responseCode >= 300 || !$this->isValidTokenSet($decoded)){
            $log->error($this->getLogPrefix() . ' token endpoint returned an invalid response');
            return array('error' => 'invalid_token_response');
        }
        return $decoded;
    }

    protected function isAccessTokenStillValid($expiresAt){
        if(trim((string)$expiresAt) === ''){
            return false;
        }

        $expiresAtTimestamp = strtotime($expiresAt . ' UTC');
        if($expiresAtTimestamp === false){
            return false;
        }

        return ($expiresAtTimestamp > (time() + self::ACCESS_TOKEN_REFRESH_BUFFER_SECONDS));
    }

    protected function base64UrlDecode($value){
        $value = strtr((string)$value, '-_', '+/');
        $padding = strlen($value) % 4;
        if($padding > 0){
            $value .= str_repeat('=', 4 - $padding);
        }
        return base64_decode($value);
    }

    protected function getLogPrefix(){
        return $this->getProviderLabel() . ' OAuth';
    }
}
