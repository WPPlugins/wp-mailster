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

class MstPhpImapMailboxAdapter implements MstMailboxAdapter
{
    private $mBox;
    private $mList;
    private $lastErrorMessage;

    public function getKey(){
        return MstConsts::MAILBOX_BACKEND_PHP_IMAP;
    }

    public function getLabel(){
        return 'PHP IMAP';
    }

    public function getLogPrefix(){
        return '[PHP-IMAP]';
    }

    public function isAvailable(){
        return (extension_loaded('imap') && function_exists('imap_open'));
    }

    public function getAvailabilityMessage(){
        if($this->isAvailable()){
            return __('PHP IMAP extension is available', 'wp-mailster');
        }
        return __('PHP IMAP extension is not installed or cannot be used', 'wp-mailster');
    }

    public function open($mailingList){
        $this->mList = $mailingList;
        $this->lastErrorMessage = '';
        if(MstMailingListUtils::requiresModernInboxAuth($mailingList)){
            $this->lastErrorMessage = __('OAuth 2.0 inbox authentication requires the Webklex PHP-IMAP backend. The legacy PHP IMAP backend does not support it.', 'wp-mailster');
            return false;
        }
        if(!$this->isAvailable()){
            return false;
        }

        $log = MstFactory::getLogger();
        $mstConfig = MstFactory::getConfig();
        $host = $this->buildMailboxHostString($mailingList);
        $log->debug($mailingList->name . ': ' . $host . '   user: ' . $mailingList->mail_in_user, MstConsts::LOGENTRY_MAIL_RETRIEVE);

        $openTimeoutOld = $this->getOpenTimeout();
        $chgTimeoutSuccess = $this->setOpenTimeout($mstConfig->getMailboxOpenTimeout());
        if($chgTimeoutSuccess){
            $log->debug('Changed default IMAP_OPENTIMEOUT '.$openTimeoutOld.' to ' . $mstConfig->getMailboxOpenTimeout());
        }else{
            $log->warning('Could NOT change default IMAP_OPENTIMEOUT '.$openTimeoutOld.' to ' . $mstConfig->getMailboxOpenTimeout());
        }

        $this->mBox = @imap_open($host, $mailingList->mail_in_user, $mailingList->mail_in_pw);

        $chgTimeoutSuccess = $this->setOpenTimeout($openTimeoutOld);
        if($chgTimeoutSuccess){
            $log->debug('Changed IMAP_OPENTIMEOUT back to default '.$openTimeoutOld);
        }else{
            $log->warning('Could NOT change IMAP_OPENTIMEOUT back to default '.$openTimeoutOld);
        }

        return ($this->mBox ? true : false);
    }

    public function close(){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }
        $res = imap_close($this->mBox);
        $this->mBox = null;
        return $res;
    }

    public function expunge(){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }
        return imap_expunge($this->mBox);
    }

    public function getErrors(){
        $msg = $this->lastErrorMessage;
        if(!$this->isAvailable()){
            return ($msg !== '' ? $msg : __( 'No error messages available', 'wp-mailster' ));
        }

        $imapErrors = imap_errors();
        if($imapErrors){
            if(count($imapErrors) > 1){
                foreach($imapErrors as $error){
                    $msg = ($msg !== '' ? $msg."\r\n" : '').$error;
                }
            }else{
                $msg = ($msg !== '' ? $msg."\r\n" : '').$imapErrors[0];
            }
        }else{
            $msg = ($msg !== '' ? $msg : __( 'No error messages available', 'wp-mailster' ));
        }
        return $msg;
    }

    public function getMessageCount(){
        $imapCheck = $this->getImapCheck();
        return ($imapCheck && isset($imapCheck->Nmsgs) ? $imapCheck->Nmsgs : 0);
    }

    public function getInboxStatus(){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }

        $mailboxStatus = imap_mailboxmsginfo($this->mBox);
        if(!$mailboxStatus){
            return false;
        }

        $nMsgs = isset($mailboxStatus->Nmsgs) ? $mailboxStatus->Nmsgs : 0;
        $mailboxStatus->messages = array();
        for($i=1; $i<=$nMsgs; $i++){
            $message = new stdClass();
            $message->no = $i;
            $message->UID = $this->getMessageUid($i);
            $message->headerInfo = $this->getHeaderInfo($i, 0, 0);
            $mailboxStatus->messages[] = $message;
        }
        return $mailboxStatus;
    }

    public function getMessageUid($nr){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }
        return imap_uid($this->mBox, $nr);
    }

    public function getHeaderInfo($nr, $fromLength, $subjectLength){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }
        if($fromLength > 0 || $subjectLength > 0){
            return imap_headerinfo($this->mBox, $nr, $fromLength, $subjectLength);
        }
        return imap_headerinfo($this->mBox, $nr);
    }

    public function getRawHeader($nr){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }
        return imap_fetchheader($this->mBox, $nr);
    }

    public function getStructure($nr){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }
        return imap_fetchstructure($this->mBox, $nr);
    }

    public function clearFlag($sequence, $flag){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }
        return imap_clearflag_full($this->mBox, $sequence, $flag);
    }

    public function setFlag($sequence, $flag){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }
        return imap_setflag_full($this->mBox, $sequence, $flag);
    }

    public function deleteMessage($nr){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }
        return imap_delete($this->mBox, $nr);
    }

    public function moveMessage($nr, $target){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }
        return imap_mail_move($this->mBox, $nr, $target);
    }

    public function getBody($nr, $options=array()){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }
        if($this->useInternalFetch($options) && defined('FT_INTERNAL')){
            return imap_body($this->mBox, $nr, FT_INTERNAL);
        }
        return imap_body($this->mBox, $nr);
    }

    public function getBodyPart($nr, $partString, $options=array()){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }
        if($this->useInternalFetch($options) && defined('FT_INTERNAL')){
            return imap_fetchbody($this->mBox, $nr, $partString, FT_INTERNAL);
        }
        return imap_fetchbody($this->mBox, $nr, $partString);
    }

    private function buildMailboxHostString($mailingList){
        $useSecAuth = intval($mailingList->mail_in_use_sec_auth) !== 0 ? '/secure' : '';
        if(is_null($mailingList->mail_in_use_secure) || $mailingList->mail_in_use_secure === ''){
            $useSec = '/notls';
        }else{
            $useSec = $mailingList->mail_in_use_secure === 'starttls' ? '/tls' : '/' . $mailingList->mail_in_use_secure;
        }
        $protocol = $mailingList->mail_in_protocol !== '' ? '/' . $mailingList->mail_in_protocol : '';
        return '{'. trim($mailingList->mail_in_host) . ':'
                . trim($mailingList->mail_in_port)
                . $useSecAuth
                . $protocol
                . $useSec
                . $mailingList->mail_in_params
                . '}' . 'INBOX';
    }

    private function getImapCheck(){
        if(!$this->mBox || !$this->isAvailable()){
            return false;
        }
        return imap_check($this->mBox);
    }

    private function getOpenTimeout(){
        if(!$this->isAvailable() || !function_exists('imap_timeout') || !defined('IMAP_OPENTIMEOUT')){
            return false;
        }
        return imap_timeout(IMAP_OPENTIMEOUT);
    }

    private function setOpenTimeout($timeout){
        if(!$this->isAvailable() || !function_exists('imap_timeout') || !defined('IMAP_OPENTIMEOUT')){
            return false;
        }
        return imap_timeout(IMAP_OPENTIMEOUT, $timeout);
    }

    private function useInternalFetch($options){
        return (is_array($options) && array_key_exists('internal', $options) && $options['internal']);
    }
}
