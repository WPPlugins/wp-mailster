<?php
/**
 * @copyright (C) 2016 - 2026 Holger Brandt IT Solutions
 * @license GNU/GPL, see license.txt
 * WP Mailster is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License 2
 * as published by the Free Software Foundation.
 *
 * WP Mailster is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with WP Mailster; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA
 * or see http://www.gnu.org/licenses/.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Not the droids
}

require_once dirname(__FILE__) . '/MailboxAdapter.php';
if(!class_exists('MstMailingListUtils', false)){
    require_once dirname(__FILE__) . '/MailingListUtils.php';
}

class MstWebklexMailboxAdapter implements MstMailboxAdapter
{
    private $client = null;
    private $folder = null;
    private $mList = null;
    private $lastErrorMessage = '';
    private $uidMap = array();
    private $messageCache = array();
    private $normalizedPartMaps = array();

    public function getKey(){
        return MstConsts::MAILBOX_BACKEND_WEBKLEX;
    }

    public function getLabel(){
        return 'Webklex PHP-IMAP';
    }

    public function getLogPrefix(){
        return '[WEBKL-LB]';
    }

    public function isAvailable(){
        $loader = MstFactory::getWebklexLoader();
        return $loader->isAvailable() && $loader->load();
    }

    public function getAvailabilityMessage(){
        $loader = MstFactory::getWebklexLoader();
        return $loader->getAvailabilityMessage();
    }

    public function open($mailingList){
        $this->mList = $mailingList;
        $this->resetState(false);
        $this->lastErrorMessage = '';

        if(!$this->isAvailable()){
            $this->lastErrorMessage = $this->getAvailabilityMessage();
            return false;
        }

        if(!$this->supportsProtocol($mailingList->mail_in_protocol)){
            $this->lastErrorMessage = sprintf(__('Protocol "%s" is not supported by the current Webklex phase 1 integration', 'wp-mailster'), $mailingList->mail_in_protocol);
            return false;
        }

        $log = MstFactory::getLogger();
        $config = $this->buildConfig($mailingList);
        if($config === false){
            return false;
        }

        try{
            $clientManagerClass = 'Webklex\\PHPIMAP\\ClientManager';
            $clientManager = new $clientManagerClass($config);
            $client = $clientManager->account('default');
            $client->connect();

            if(!$this->initializeInbox($client)){
                $log->error('Webklex mailbox open failed: ' . $this->lastErrorMessage, MstConsts::LOGENTRY_MAIL_RETRIEVE);
                $openError = $this->lastErrorMessage;
                $this->close();
                $this->lastErrorMessage = $openError;
                return false;
            }

            $log->debug($mailingList->name . ': Webklex mailbox connection established for user ' . $mailingList->mail_in_user, MstConsts::LOGENTRY_MAIL_RETRIEVE);
            return true;
        } catch (Exception $e){
            $this->lastErrorMessage = $this->getOpenFailureMessage($e, $mailingList);
            $log->error('Webklex mailbox open failed: ' . $this->lastErrorMessage, MstConsts::LOGENTRY_MAIL_RETRIEVE);
            if(isset($client)){
                try { $client->disconnect(); } catch (Exception $ignored) {}
            }
            $this->resetState(false);
        }

        return false;
    }

    private function initializeInbox($client){
        $this->client = $client;
        $this->folder = $this->findInboxFolder($client);
        if(!$this->folder){
            $this->lastErrorMessage = __('IMAP login succeeded, but no INBOX folder was found. Check mailbox access and folder permissions.', 'wp-mailster');
            return false;
        }
        if(!$this->refreshUidMap()){
            $this->lastErrorMessage = __('IMAP login succeeded, but INBOX could not be opened or its messages listed. Check mailbox permissions and try again.', 'wp-mailster');
            return false;
        }
        return true;
    }

    private function getOpenFailureMessage($exception, $mailingList){
        // Exception bodies can contain server responses or SASL credentials.
        for($cause = $exception; $cause; $cause = $cause->getPrevious()){
            if($cause instanceof \Webklex\PHPIMAP\Exceptions\AuthFailedException){
                if(MstMailingListUtils::requiresModernInboxAuth($mailingList)){
                    return __('IMAP authentication was rejected. OAuth authorization alone does not confirm IMAP access. Check that IMAP is enabled for the mailbox and the app has delegated IMAP permission.', 'wp-mailster');
                }
                return __('IMAP authentication was rejected. Check the username, password and mailbox access settings.', 'wp-mailster');
            }
        }
        return __('Could not establish the IMAP connection. Check the host, port, TLS settings and network availability, then retry.', 'wp-mailster');
    }

    public function close(){
        if(!$this->client){
            return false;
        }

        try{
            $this->client->disconnect();
        } catch (Exception $e){
            $this->lastErrorMessage = $e->getMessage();
        }

        $this->resetState(false);
        return true;
    }

    public function expunge(){
        if(!$this->client){
            return false;
        }

        try{
            return $this->client->expunge();
        } catch (Exception $e){
            $this->lastErrorMessage = $e->getMessage();
        }

        return false;
    }

    public function getErrors(){
        if($this->lastErrorMessage !== ''){
            return $this->lastErrorMessage;
        }
        return __( 'No error messages available', 'wp-mailster' );
    }

    public function getMessageCount(){
        if(!$this->refreshUidMap()){
            return 0;
        }
        return count($this->uidMap);
    }

    public function getInboxStatus(){
        if(!$this->folder || !$this->client){
            return false;
        }

        try{
            $this->refreshUidMap();

            $mailboxStatus = new stdClass();
            $mailboxStatus->Driver = 'Webklex';
            $mailboxStatus->Mailbox = trim($this->mList->mail_in_host) . ':' . trim($this->mList->mail_in_port);
            $mailboxStatus->Nmsgs = count($this->uidMap);
            $mailboxStatus->Recent = 0;
            $mailboxStatus->Unread = null;
            $mailboxStatus->Deleted = 0;
            $mailboxStatus->messages = array();

            $overview = $this->folder->overview('1:*');
            for($i = 1; $i <= $mailboxStatus->Nmsgs; $i++){
                $message = new stdClass();
                $message->no = $i;
                $message->UID = $this->getMessageUid($i);
                if(is_array($overview) && array_key_exists($i, $overview)){
                    $message->headerInfo = $this->normalizeHeaderInfo($overview[$i]);
                }else{
                    $message->headerInfo = $this->getHeaderInfo($i, 0, 0);
                }
                $mailboxStatus->messages[] = $message;
            }

            return $mailboxStatus;
        } catch (Exception $e){
            $this->lastErrorMessage = $e->getMessage();
        }

        return false;
    }

    public function getMessageUid($nr){
        if(!$this->refreshUidMap()){
            return false;
        }
        return (isset($this->uidMap[$nr]) ? $this->uidMap[$nr] : false);
    }

    public function getHeaderInfo($nr, $fromLength, $subjectLength){
        try{
            $message = $this->getMessageByNumber($nr, false, false);
            if(!$message){
                return false;
            }

            return $this->normalizeHeaderInfo($message->getHeader()->getAttributes(), $fromLength, $subjectLength);
        } catch (Exception $e){
            $this->lastErrorMessage = $e->getMessage();
        }

        return false;
    }

    public function getRawHeader($nr){
        try{
            $message = $this->getMessageByNumber($nr, false, false);
            if(!$message){
                return false;
            }
            return $message->getHeader()->raw;
        } catch (Exception $e){
            $this->lastErrorMessage = $e->getMessage();
        }

        return false;
    }

    public function getStructure($nr){
        try{
            $message = $this->getMessageByNumber($nr, true, false);
            if(!$message){
                return false;
            }

            $structureData = $this->buildNormalizedStructureData($message);
            $this->normalizedPartMaps[intval($nr)] = $structureData['part_map'];
            return $structureData['structure'];
        } catch (Exception $e){
            $this->lastErrorMessage = $e->getMessage();
        }

        return false;
    }

    public function clearFlag($sequence, $flag){
        return $this->changeFlag($sequence, $flag, false);
    }

    public function setFlag($sequence, $flag){
        return $this->changeFlag($sequence, $flag, true);
    }

    public function deleteMessage($nr){
        try{
            $message = $this->getMessageByNumber($nr, false, true);
            if(!$message){
                return false;
            }
            return $message->delete(false);
        } catch (Exception $e){
            $this->lastErrorMessage = $e->getMessage();
        }

        return false;
    }

    public function moveMessage($nr, $target){
        try{
            $message = $this->getMessageByNumber($nr, false, true);
            if(!$message){
                return false;
            }
            return $message->move($target, false);
        } catch (Exception $e){
            $this->lastErrorMessage = $e->getMessage();
        }

        return false;
    }

    public function getBody($nr, $options=array()){
        try{
            $message = $this->getCachedMessageByNumber($nr, true, false);
            if(!$message){
                return false;
            }

            return $message->getRawBody();
        } catch (Exception $e){
            $this->lastErrorMessage = $e->getMessage();
        }

        return false;
    }

    public function getBodyPart($nr, $partString, $options=array()){
        try{
            $message = $this->getCachedMessageByNumber($nr, true, false);
            if(!$message){
                return false;
            }

            $part = $this->findNormalizedStructurePartByPartString($message, $nr, $partString);
            if(!$part){
                return false;
            }

            if(isset($part->raw)){
                return $part->raw;
            }
            if(isset($part->content)){
                return $part->content;
            }
        } catch (Exception $e){
            $this->lastErrorMessage = $e->getMessage();
        }

        return false;
    }

    private function findInboxFolder($client){
        $folder = $client->getFolderByPath('INBOX');
        if($folder){
            return $folder;
        }

        // INBOX is case-insensitive in IMAP; Microsoft lists it as "Inbox".
        // Match the full path so a nested folder named Inbox is never selected.
        foreach($client->getFolders(false) as $candidate){
            if(isset($candidate->path) && strcasecmp((string)$candidate->path, 'INBOX') === 0){
                return $candidate;
            }
        }

        return null;
    }

    private function resetState($clearList){
        $this->client = null;
        $this->folder = null;
        $this->uidMap = array();
        $this->messageCache = array();
        $this->normalizedPartMaps = array();
        if($clearList){
            $this->mList = null;
        }
    }

    private function supportsProtocol($protocol){
        $protocol = strtolower(trim((string)$protocol));
        if($protocol === ''){
            $protocol = 'imap';
        }

        return in_array($protocol, array('imap', 'imap4', 'imap4rev1'));
    }

    private function buildConfig($mailingList){
        $imapClass = 'Webklex\\PHPIMAP\\IMAP';
        $validateCert = (stripos((string)$mailingList->mail_in_params, '/novalidate-cert') === false);
        $authConfig = $this->resolveAuthConfig($mailingList);
        if($authConfig === false){
            return false;
        }

        return array(
            'default' => 'default',
            'accounts' => array(
                'default' => array(
                    'host' => trim($mailingList->mail_in_host),
                    'port' => intval($mailingList->mail_in_port),
                    'protocol' => $this->normalizeProtocol($mailingList->mail_in_protocol),
                    'encryption' => $this->normalizeEncryption($mailingList->mail_in_use_secure),
                    'validate_cert' => $validateCert,
                    'username' => $authConfig['username'],
                    'password' => $authConfig['password'],
                    'authentication' => $authConfig['authentication'],
                    'timeout' => intval(MstFactory::getConfig()->getMailboxOpenTimeout()),
                    'extensions' => array()
                )
            ),
            'options' => array(
                'fetch' => constant($imapClass . '::FT_PEEK'),
                'sequence' => constant($imapClass . '::ST_MSGN'),
                'fetch_body' => true,
                'fetch_flags' => true,
                'soft_fail' => false,
                'rfc822' => true,
                'debug' => false,
                'uid_cache' => true,
                'message_key' => 'number',
                'fetch_order' => 'asc',
                'open' => array()
            )
        );
    }

    private function resolveAuthConfig($mailingList){
        if(!MstMailingListUtils::requiresModernInboxAuth($mailingList)){
            return array(
                'username' => $mailingList->mail_in_user,
                'password' => $mailingList->mail_in_pw,
                'authentication' => null,
            );
        }

        $server = $this->getInboxServer($mailingList);
        $oauthProviderKey = $server && isset($server->oauth_provider) ? trim(strtolower((string)$server->oauth_provider)) : MstConsts::OAUTH_PROVIDER_NONE;
        $oauthProvider = MstFactory::getOAuthProvider($oauthProviderKey);
        if(!$server || !$oauthProvider){
            $this->lastErrorMessage = __('OAuth 2.0 is selected for this inbox, but the inbox server is not configured for a supported OAuth provider.', 'wp-mailster');
            return false;
        }

        if(!$oauthProvider->isServerConfigured($server)){
            $this->lastErrorMessage = sprintf(__('%s OAuth is selected for this inbox server, but the OAuth client ID / secret are incomplete.', 'wp-mailster'), $oauthProvider->getProviderLabel());
            return false;
        }

        $accessToken = $oauthProvider->getValidAccessToken($mailingList, $server);
        if($accessToken === false || trim((string)$accessToken) === ''){
            $this->lastErrorMessage = isset($mailingList->mail_in_oauth_last_error) && trim((string)$mailingList->mail_in_oauth_last_error) !== ''
                ? $mailingList->mail_in_oauth_last_error
                : sprintf(__('Could not obtain a %s OAuth access token for this mailbox.', 'wp-mailster'), $oauthProvider->getProviderLabel());
            return false;
        }

        return array(
            'username' => $oauthProvider->getMailboxAddress($mailingList),
            'password' => $accessToken,
            'authentication' => 'oauth',
        );
    }

    private function getInboxServer($mailingList){
        if(!$mailingList || !isset($mailingList->server_inb_id) || intval($mailingList->server_inb_id) < 1){
            return false;
        }

        global $wpdb;
        return $wpdb->get_row('SELECT * FROM ' . $wpdb->prefix . 'mailster_servers WHERE id = ' . intval($mailingList->server_inb_id));
    }

    private function normalizeProtocol($protocol){
        $protocol = strtolower(trim((string)$protocol));
        if($protocol === ''){
            return 'imap';
        }
        return $protocol;
    }

    private function normalizeEncryption($encryption){
        $encryption = strtolower(trim((string)$encryption));
        if($encryption === '' || $encryption === 'none'){
            return false;
        }
        if(in_array($encryption, array('ssl', 'tls', 'starttls', 'notls'))){
            return $encryption;
        }
        return false;
    }

    private function refreshUidMap(){
        if(!$this->client || !$this->folder){
            return false;
        }

        try{
            $this->client->openFolder($this->folder->path);
            $uidMap = $this->client->getConnection()->getUid();
            $this->uidMap = (is_array($uidMap) ? $uidMap : array());
            ksort($this->uidMap, SORT_NUMERIC);
            return true;
        } catch (Exception $e){
            $this->lastErrorMessage = $e->getMessage();
        }

        return false;
    }

    private function getMessageByNumber($nr, $fetchBody, $fetchFlags){
        if(!$this->folder){
            return false;
        }

        $query = $this->folder->query();
        if(method_exists($query, 'setFetchBodyOption')){
            $query->setFetchBodyOption($fetchBody);
        } elseif(method_exists($query, 'setFetchBody')){
            $query->setFetchBody($fetchBody);
        }
        if(method_exists($query, 'setFetchFlagsOption')){
            $query->setFetchFlagsOption($fetchFlags);
        } elseif(method_exists($query, 'setFetchFlags')){
            $query->setFetchFlags($fetchFlags ? 1 : 0);
        }

        return $query->getMessageByMsgn(intval($nr));
    }

    private function getCachedMessageByNumber($nr, $fetchBody, $fetchFlags){
        $nr = intval($nr);
        if(!array_key_exists($nr, $this->messageCache)){
            $message = $this->getMessageByNumber($nr, $fetchBody, $fetchFlags);
            if(!$message){
                return false;
            }
            $this->messageCache[$nr] = array(
                'message' => $message,
                'fetch_body' => (bool)$fetchBody,
                'fetch_flags' => (bool)$fetchFlags
            );
            return $message;
        }

        $cacheEntry = $this->messageCache[$nr];
        $message = $cacheEntry['message'];

        if($fetchBody && !$cacheEntry['fetch_body']){
            $message->parseBody();
            $this->messageCache[$nr]['fetch_body'] = true;
        }

        if($fetchFlags && !$cacheEntry['fetch_flags']){
            $message = $this->getMessageByNumber($nr, $fetchBody, $fetchFlags);
            if(!$message){
                return false;
            }
            $this->messageCache[$nr] = array(
                'message' => $message,
                'fetch_body' => (bool)$fetchBody,
                'fetch_flags' => (bool)$fetchFlags
            );
        }

        return $this->messageCache[$nr]['message'];
    }

    private function normalizeHeaderInfo($headerInfo, $fromLength = 0, $subjectLength = 0){
        if(is_object($headerInfo) && method_exists($headerInfo, 'getAttributes')){
            $headerInfo = $headerInfo->getAttributes();
        } elseif(is_object($headerInfo)){
            $headerInfo = get_object_vars($headerInfo);
        }

        if(!is_array($headerInfo)){
            return $headerInfo;
        }

        $normalizedHeaderInfo = array();
        foreach($headerInfo as $key => $value){
            if(is_object($value) && method_exists($value, 'toArray')){
                $value = $value->toArray();
            } elseif(is_object($value) && method_exists($value, 'all')){
                $value = $value->all();
            }

            if($key === 'subject'){
                $value = $this->normalizeHeaderTextValue($value, $subjectLength);
            } elseif($key === 'date'){
                $value = $this->normalizeDateValue($value);
            } elseif($key === 'from'){
                $value = $this->normalizeAddressValue($value, $fromLength);
            } elseif($key === 'to' || $key === 'cc' || $key === 'bcc' || $key === 'reply_to' || $key === 'sender'){
                $value = $this->normalizeAddressValue($value, 0);
            } else {
                $value = $this->normalizeHeaderTextValue($value, 0);
            }

            $normalizedHeaderInfo[$key] = $value;
        }

        if(!array_key_exists('udate', $normalizedHeaderInfo)){
            $udateSource = (array_key_exists('date', $normalizedHeaderInfo) ? $normalizedHeaderInfo['date'] : null);
            $udate = $this->normalizeUdateValue($udateSource);
            if($udate === false){
                $udate = time();
            }
            $normalizedHeaderInfo['udate'] = $udate;
        }

        return (object)$normalizedHeaderInfo;
    }

    private function normalizeHeaderTextValue($value, $maxLength){
        if(is_array($value)){
            $textParts = array();
            foreach($value as $item){
                if(is_object($item) && method_exists($item, 'first')){
                    $textParts[] = $item->first();
                } elseif(is_scalar($item)) {
                    $textParts[] = $item;
                }
            }
            $value = implode(', ', $textParts);
        } elseif(is_object($value) && method_exists($value, 'first')){
            $value = $value->first();
        }

        if(is_string($value) && $maxLength > 0 && strlen($value) > $maxLength){
            $value = substr($value, 0, $maxLength);
        }

        return $value;
    }

    private function normalizeDateValue($value){
        if(is_object($value) && method_exists($value, 'format')){
            return $value->format('r');
        }

        return $this->normalizeHeaderTextValue($value, 0);
    }

    private function normalizeUdateValue($value){
        if(is_numeric($value)){
            return intval($value);
        }

        $timestamp = strtotime((string)$value);
        if($timestamp !== false){
            return $timestamp;
        }

        return false;
    }

    private function normalizeAddressValue($value, $fromLength){
        if(is_object($value) && method_exists($value, 'toArray')){
            $value = $value->toArray();
        } elseif(is_object($value) && method_exists($value, 'all')){
            $value = $value->all();
        }

        if(!is_array($value)){
            return $this->normalizeHeaderTextValue($value, $fromLength);
        }

        $addresses = array();
        foreach($value as $addressEntry){
            if(is_object($addressEntry) && method_exists($addressEntry, 'toArray')){
                $addressEntry = $addressEntry->toArray();
            } elseif(is_object($addressEntry)){
                $addressEntry = get_object_vars($addressEntry);
            }

            if(is_array($addressEntry)){
                if(isset($addressEntry['mail'])) {
                    $mailAddress = $addressEntry['mail'];
                    $mailbox = (strpos($mailAddress, '@') !== false ? strstr($mailAddress, '@', true) : $mailAddress);
                    $host = (strpos($mailAddress, '@') !== false ? ltrim(strstr($mailAddress, '@'), '@') : '');
                    $address = array(
                        'personal' => (isset($addressEntry['personal']) ? $addressEntry['personal'] : ''),
                        'mailbox' => $mailbox,
                        'host' => $host
                    );
                    $addresses[] = $address;
                } elseif(isset($addressEntry['mailbox']) || isset($addressEntry['host'])) {
                    $addresses[] = $addressEntry;
                }
            } elseif(is_string($addressEntry)) {
                $addresses[] = array('mailbox' => $addressEntry, 'host' => '');
            }
        }

        if($fromLength > 0){
            $textValue = $this->getAddressText($addresses);
            if(strlen($textValue) > $fromLength){
                return substr($textValue, 0, $fromLength);
            }
        }

        return $addresses;
    }

    private function getAddressText($addresses){
        $addressTexts = array();

        for($i = 0; $i < count($addresses); $i++){
            $address = $addresses[$i];
            $mailbox = (isset($address['mailbox']) ? $address['mailbox'] : '');
            $host = (isset($address['host']) ? $address['host'] : '');
            $personal = (isset($address['personal']) ? $address['personal'] : '');

            $mailAddress = $mailbox;
            if($host !== ''){
                $mailAddress .= '@' . $host;
            }

            if($personal !== ''){
                $addressTexts[] = $personal . ' <' . $mailAddress . '>';
            } else {
                $addressTexts[] = $mailAddress;
            }
        }

        return implode(', ', $addressTexts);
    }

    private function normalizeMessageStructure($message){
        $structureData = $this->buildNormalizedStructureData($message);
        return $structureData['structure'];
    }

    private function buildNormalizedStructureData($message){
        $structure = $message->getStructure();
        $header = $message->getHeader();
        if(!$structure || !$header){
            return array(
                'structure' => false,
                'part_map' => array()
            );
        }

        $rawBody = $message->getRawBody();
        $contentType = $this->getHeaderStringValue($header, 'content_type');
        $subtype = $this->extractMimeSubtype($contentType);

        $normalizedStructure = array(
            'type' => $this->mapMimeTypeToMailsterType($contentType),
            'encoding' => $this->mapTransferEncoding($this->getHeaderStringValue($header, 'content_transfer_encoding')),
            'ifsubtype' => ($subtype !== null ? 1 : 0),
            'subtype' => $subtype,
            'ifdescription' => 0,
            'ifid' => 0,
            'ifdisposition' => 0,
            'ifparameters' => 0,
            'parameters' => array(),
            'ifdparameters' => 0,
            'dparameters' => array(),
            'bytes' => strlen($rawBody),
            'parts' => array()
        );
        $partMap = array();

        $parameters = $this->buildParameterListFromHeader($header);
        if(count($parameters) > 0){
            $normalizedStructure['ifparameters'] = 1;
            $normalizedStructure['parameters'] = $parameters;
        }

        if(is_array($structure->parts)){
            $normalizedStructure['parts'] = $this->normalizeStructureParts($structure->parts, '', $partMap);
        }

        if(!$normalizedStructure['bytes'] && count($normalizedStructure['parts']) > 0){
            $normalizedStructure['bytes'] = $this->sumPartBytes($normalizedStructure['parts']);
        }

        if($normalizedStructure['type'] === MstConsts::MAIL_TYPE_PLAIN && count($normalizedStructure['parts']) === 0){
            $normalizedStructure['lines'] = $this->countContentLines($rawBody);
        }

        return array(
            'structure' => $normalizedStructure,
            'part_map' => $partMap
        );
    }

    private function normalizeStructureParts($parts, $partPrefix, &$partMap){
        $normalizedParts = array();
        $nextPartIndex = 1;

        for($i = 0; $i < count($parts); $i++){
            $part = $parts[$i];
            if($this->shouldSkipStructurePart($part)){
                continue;
            }

            $normalizedPart = $this->normalizeStructurePart($part, $nextPartIndex, $partPrefix, $partMap);
            if($normalizedPart !== false){
                $normalizedParts[] = $normalizedPart;
                $nextPartIndex++;
            }
        }

        return $normalizedParts;
    }

    private function normalizeStructurePart($part, $partIndex = null, $partPrefix = '', &$partMap = array()){
        $contentType = (isset($part->content_type) ? $part->content_type : null);
        $subtype = (isset($part->subtype) && $part->subtype !== null ? strtoupper($part->subtype) : $this->extractMimeSubtype($contentType));
        $parameters = $this->buildParameterListFromPart($part);
        $dparameters = $this->buildDispositionParameterListFromPart($part);
        $id = (isset($part->id) && $part->id !== null ? trim($part->id, '<>') : null);
        $partString = null;
        if($partIndex !== null){
            $partString = ($partPrefix !== '' ? $partPrefix . '.' . $partIndex : (string)$partIndex);
        }

        $normalizedPart = array(
            'type' => $this->mapMimeTypeToMailsterType($contentType),
            'encoding' => (isset($part->encoding) ? intval($part->encoding) : 5),
            'ifsubtype' => ($subtype !== null ? 1 : 0),
            'subtype' => $subtype,
            'ifparameters' => (count($parameters) > 0 ? 1 : 0),
            'parameters' => $parameters,
            'ifdparameters' => (count($dparameters) > 0 ? 1 : 0),
            'dparameters' => $dparameters,
            'bytes' => (isset($part->bytes) ? intval($part->bytes) : strlen(isset($part->content) ? $part->content : '')),
            'ifdisposition' => (!empty($part->disposition) ? 1 : 0),
            'disposition' => (!empty($part->disposition) ? strtoupper($part->disposition) : null),
            'ifdescription' => (!empty($part->description) ? 1 : 0),
            'description' => (isset($part->description) ? $part->description : null),
            'ifid' => ($id !== null && $id !== '' ? 1 : 0),
            'id' => $id,
            'partstring' => $partString
        );
        if($partString !== null){
            $partMap[$partString] = $part;
        }

        if(isset($part->parts) && is_array($part->parts) && count($part->parts) > 0){
            $normalizedPart['parts'] = $this->normalizeStructureParts($part->parts, $partString, $partMap);

            if(!$normalizedPart['bytes']){
                $normalizedPart['bytes'] = $this->sumPartBytes($normalizedPart['parts']);
            }
        }

        if(
            $normalizedPart['type'] === MstConsts::MAIL_TYPE_PLAIN
            && (!isset($normalizedPart['parts']) || !is_array($normalizedPart['parts']) || count($normalizedPart['parts']) === 0)
        ){
            $partContent = '';
            if(isset($part->content)){
                $partContent = $part->content;
            } elseif(isset($part->raw)){
                $partContent = $part->raw;
            }
            $normalizedPart['lines'] = $this->countContentLines($partContent);
        }

        return $normalizedPart;
    }

    private function shouldSkipStructurePart($part){
        if(!is_object($part) && !is_array($part)){
            return true;
        }

        if(isset($part->parts) && is_array($part->parts) && count($part->parts) > 0){
            return false;
        }

        $contentType = strtolower(trim((string)$this->getPartAttributeValue($part, 'content_type')));
        $subtype = strtolower(trim((string)$this->getPartAttributeValue($part, 'subtype')));
        $disposition = strtolower(trim((string)$this->getPartAttributeValue($part, 'disposition')));
        $id = trim((string)$this->getPartAttributeValue($part, 'id'));
        $description = trim((string)$this->getPartAttributeValue($part, 'description'));
        $name = $this->normalizeParameterValue($this->getPartAttributeValue($part, 'name'));
        $filename = $this->normalizeParameterValue($this->getPartAttributeValue($part, 'filename'));
        $boundary = $this->normalizeParameterValue($this->getPartAttributeValue($part, 'boundary'));
        $bytes = intval($this->getPartAttributeValue($part, 'bytes'));
        $raw = (string)$this->getPartAttributeValue($part, 'raw');
        $content = (string)$this->getPartAttributeValue($part, 'content');

        if(
            $contentType !== ''
            || $subtype !== ''
            || $disposition !== ''
            || $id !== ''
            || $description !== ''
            || $name !== ''
            || $filename !== ''
            || $boundary !== ''
            || $bytes > 0
        ){
            return false;
        }

        if(trim($raw) !== '' || trim($content) !== ''){
            return false;
        }

        return true;
    }

    private function sumPartBytes($parts){
        $bytes = 0;

        for($i = 0; $i < count($parts); $i++){
            if(is_array($parts[$i]) && array_key_exists('bytes', $parts[$i])){
                $bytes += intval($parts[$i]['bytes']);
            }
            if(is_array($parts[$i]) && array_key_exists('parts', $parts[$i]) && is_array($parts[$i]['parts'])){
                $bytes += $this->sumPartBytes($parts[$i]['parts']);
            }
        }

        return $bytes;
    }

    private function countContentLines($content){
        $content = (string)$content;
        if($content === ''){
            return 0;
        }

        $normalizedContent = str_replace(array("\r\n", "\r"), "\n", $content);
        return count(explode("\n", $normalizedContent));
    }

    private function buildParameterListFromHeader($header){
        $parameters = array();

        $charset = $this->normalizeParameterValue($this->getHeaderStringValue($header, 'charset'));
        if($charset !== ''){
            $parameters[] = array('attribute' => 'CHARSET', 'value' => $charset);
        }
        $method = $this->normalizeParameterValue($this->getHeaderStringValue($header, 'method'));
        if($method !== ''){
            $parameters[] = array('attribute' => 'METHOD', 'value' => $method);
        }

        $boundary = null;
        if(method_exists($header, 'getBoundary')){
            $boundary = $header->getBoundary();
        }
        $boundary = $this->normalizeParameterValue($boundary);
        if(!empty($boundary)){
            $parameters[] = array('attribute' => 'BOUNDARY', 'value' => $boundary);
        }

        return $parameters;
    }

    private function buildParameterListFromPart($part){
        $parameters = array();

        $boundary = $this->normalizeParameterValue($this->getPartAttributeValue($part, 'boundary'));
        if($boundary !== ''){
            $parameters[] = array('attribute' => 'BOUNDARY', 'value' => $boundary);
        }
        $charset = $this->normalizeParameterValue($this->getPartAttributeValue($part, 'charset'));
        if($charset !== ''){
            $parameters[] = array('attribute' => 'CHARSET', 'value' => $charset);
        }
        $method = $this->normalizeParameterValue($this->getPartAttributeValue($part, 'method'));
        if($method !== ''){
            $parameters[] = array('attribute' => 'METHOD', 'value' => $method);
        }
        $name = $this->normalizeParameterValue($this->getPartAttributeValue($part, 'name'));
        if($name !== ''){
            $parameters[] = array('attribute' => 'NAME', 'value' => $name);
        }
        $nameStar = $this->normalizeParameterValue($this->getPartAttributeValue($part, 'name*'));
        if($nameStar !== ''){
            $parameters[] = array('attribute' => 'NAME*', 'value' => $nameStar);
        }

        return $parameters;
    }

    private function buildDispositionParameterListFromPart($part){
        $parameters = array();

        $filename = $this->normalizeParameterValue($this->getPartAttributeValue($part, 'filename'));
        if($filename !== ''){
            $parameters[] = array('attribute' => 'FILENAME', 'value' => $filename);
        }
        $filenameStar = $this->normalizeParameterValue($this->getPartAttributeValue($part, 'filename*'));
        if($filenameStar !== ''){
            $parameters[] = array('attribute' => 'FILENAME*', 'value' => $filenameStar);
        }

        return $parameters;
    }

    private function getPartAttributeValue($part, $attributeName){
        if(is_object($part)){
            if(isset($part->$attributeName) || property_exists($part, $attributeName)){
                return $part->$attributeName;
            }
            if(method_exists($part, 'getAttribute')){
                return $part->getAttribute($attributeName);
            }
        }

        if(is_array($part) && array_key_exists($attributeName, $part)){
            return $part[$attributeName];
        }

        return '';
    }

    private function normalizeParameterValue($value){
        if(is_object($value) && method_exists($value, 'toArray')){
            $value = $value->toArray();
        } elseif(is_object($value) && method_exists($value, 'all')){
            $value = $value->all();
        } elseif(is_object($value) && method_exists($value, 'getAttributes')){
            $value = $value->getAttributes();
        }

        if(is_array($value)){
            $normalizedValues = array();
            foreach($value as $item){
                $normalizedItem = $this->normalizeParameterValue($item);
                if($normalizedItem !== ''){
                    $normalizedValues[] = $normalizedItem;
                }
            }

            if(count($normalizedValues) === 0){
                return '';
            }

            return implode(', ', $normalizedValues);
        }

        if(is_object($value) && method_exists($value, 'first')){
            $value = $value->first();
        }

        if(is_bool($value)){
            return ($value ? '1' : '0');
        }

        if(is_scalar($value)){
            return trim((string)$value);
        }

        if(is_object($value) && method_exists($value, '__toString')){
            return trim((string)$value);
        }

        return '';
    }

    private function findNormalizedStructurePartByPartString($message, $nr, $partString){
        $nr = intval($nr);
        if(!array_key_exists($nr, $this->normalizedPartMaps)){
            $structureData = $this->buildNormalizedStructureData($message);
            $this->normalizedPartMaps[$nr] = $structureData['part_map'];
        }

        if(array_key_exists($partString, $this->normalizedPartMaps[$nr])){
            return $this->normalizedPartMaps[$nr][$partString];
        }

        return false;
    }

    private function findStructurePartByPartString($message, $partString){
        $structure = $message->getStructure();
        if(!$structure || !is_array($structure->parts)){
            return false;
        }

        $partString = trim((string)$partString);
        if($partString === ''){
            return false;
        }

        return $this->findNestedStructurePart($structure->parts, $partString, '');
    }

    private function findNestedStructurePart($parts, $targetPartString, $partPrefix){
        if(!is_array($parts)){
            return false;
        }

        for($i = 0; $i < count($parts); $i++){
            $partString = ($partPrefix !== '' ? $partPrefix . '.' . ($i + 1) : (string)($i + 1));
            if($partString === $targetPartString){
                return $parts[$i];
            }

            if(isset($parts[$i]->parts) && is_array($parts[$i]->parts)){
                $foundPart = $this->findNestedStructurePart($parts[$i]->parts, $targetPartString, $partString);
                if($foundPart !== false){
                    return $foundPart;
                }
            }
        }

        return false;
    }

    private function getHeaderStringValue($header, $key){
        $value = null;

        if(is_object($header) && method_exists($header, 'get')){
            $value = $header->get($key);
        } elseif(is_array($header) && array_key_exists($key, $header)){
            $value = $header[$key];
        }

        return $this->normalizeHeaderTextValue($value, 0);
    }

    private function extractMimeSubtype($contentType){
        if(!is_string($contentType) || strpos($contentType, '/') === false){
            return null;
        }

        $contentTypeParts = explode(';', $contentType);
        $mimeType = trim($contentTypeParts[0]);
        $mimeTypeParts = explode('/', $mimeType, 2);
        if(count($mimeTypeParts) !== 2){
            return null;
        }

        return strtoupper(trim($mimeTypeParts[1]));
    }

    private function mapTransferEncoding($encoding){
        $encoding = strtolower(trim((string)$encoding));

        switch($encoding){
            case '7bit':
                return 0;
            case '8bit':
                return 1;
            case 'binary':
                return 2;
            case 'base64':
                return 3;
            case 'quoted-printable':
                return 4;
            default:
                return 5;
        }
    }

    private function mapMimeTypeToMailsterType($contentType){
        $contentType = strtolower(trim((string)$contentType));
        if($contentType === ''){
            return MstConsts::MAIL_TYPE_OTHER;
        }

        $mimeType = explode(';', $contentType);
        $mimeType = trim($mimeType[0]);

        switch(true){
            case strpos($mimeType, 'text/') === 0:
                return MstConsts::MAIL_TYPE_PLAIN;
            case strpos($mimeType, 'multipart/') === 0:
                return MstConsts::MAIL_TYPE_MULTIPART;
            case strpos($mimeType, 'message/') === 0:
                return MstConsts::MAIL_TYPE_MESSAGE;
            case strpos($mimeType, 'application/') === 0:
                return MstConsts::MAIL_TYPE_APPLICATION;
            case strpos($mimeType, 'audio/') === 0:
                return MstConsts::MAIL_TYPE_AUDIO;
            case strpos($mimeType, 'image/') === 0:
                return MstConsts::MAIL_TYPE_IMAGE;
            case strpos($mimeType, 'video/') === 0:
                return MstConsts::MAIL_TYPE_VIDEO;
            default:
                return MstConsts::MAIL_TYPE_OTHER;
        }
    }

    private function changeFlag($sequence, $flag, $setFlag){
        $messageNumbers = $this->expandSequence($sequence);
        $success = true;

        for($i = 0; $i < count($messageNumbers); $i++){
            try{
                $message = $this->getMessageByNumber($messageNumbers[$i], false, true);
                if(!$message){
                    $success = false;
                    continue;
                }
                $normalizedFlag = $this->normalizeFlag($flag);
                $result = ($setFlag ? $message->setFlag($normalizedFlag) : $message->unsetFlag($normalizedFlag));
                $success = ($success && $result);
            } catch (Exception $e){
                $this->lastErrorMessage = $e->getMessage();
                $success = false;
            }
        }

        return $success;
    }

    private function normalizeFlag($flag){
        return ucfirst(strtolower(ltrim((string)$flag, '\\')));
    }

    private function expandSequence($sequence){
        $sequence = trim((string)$sequence);
        if($sequence === ''){
            return array();
        }

        if(strpos($sequence, ':') !== false){
            $parts = explode(':', $sequence);
            $from = intval($parts[0]);
            $to = intval($parts[1]);
            if($to < $from){
                $to = $from;
            }
            return range($from, $to);
        }

        if(strpos($sequence, ',') !== false){
            $parts = explode(',', $sequence);
            $numbers = array();
            for($i = 0; $i < count($parts); $i++){
                $numbers[] = intval($parts[$i]);
            }
            return $numbers;
        }

        return array(intval($sequence));
    }
}
