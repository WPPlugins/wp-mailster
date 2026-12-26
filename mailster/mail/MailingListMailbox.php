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
							

class MstMailingListMailbox
{
	private $mailboxAdapter;
	private $mList;
    private $mailboxOpened = false;

    function __construct(){
        $this->mailboxAdapter = null;
    }

    private function log($level, $message, $typeNr=0){
        $logger = MstFactory::getLogger();
        if(!$logger || !method_exists($logger, $level)){
            return false;
        }
		if(is_array($message)){
			$message = print_r($message, true);
		}
		if(is_object($message)){
			$message = serialize($message);
		}
        $message = (string)$message;

        return $logger->{$level}($this->prefixLogMessage($message), $typeNr);
    }

    private function prefixLogMessage($message){
        $prefix = ($this->mailboxAdapter && method_exists($this->mailboxAdapter, 'getLogPrefix'))
            ? $this->mailboxAdapter->getLogPrefix()
            : '';

        if($prefix === ''){
            return $message;
        }
        return $prefix . ' ' . $message;
    }
		
	function open($mailingList){
		$this->mList	= $mailingList;
        $this->mailboxAdapter = MstFactory::createMailboxAdapterForMailingList($mailingList);

		if(!$this->mailboxAdapter){
			$this->log('error', 'No mailbox adapter could be created', MstConsts::LOGENTRY_MAIL_RETRIEVE);
			return false;
		}

        $this->mailboxOpened = (bool)$this->mailboxAdapter->open($mailingList);
        return $this->mailboxOpened;
	}
	
    function close(){
        $adapter = $this->mailboxAdapter;
        $opened = $this->mailboxOpened;
        $this->mailboxAdapter = null;
        $this->mailboxOpened = false;
        if(!$adapter){ return; }
        $failure = null;
        try {
            if($opened){ $adapter->expunge(); }
            $this->log('debug', 'Cleared errors before closing: ' . $adapter->getErrors(), MstConsts::LOGENTRY_MAIL_RETRIEVE);
        } catch (Throwable $e){
            $failure = $e;
        } finally {
            try { $adapter->close(); }
            catch (Throwable $e){
                if($failure === null){ $failure = $e; }
                else { $this->log('error', 'Mailbox close also failed.', MstConsts::LOGENTRY_MAIL_RETRIEVE); }
            }
        }
        if($failure !== null){ throw $failure; }
    }

	function getErrors(){
        if($this->mailboxAdapter){
            return $this->mailboxAdapter->getErrors();
        }
		return __( 'No error messages available', 'wp-mailster' );
	}
	
	function removeFirstMailFromMailbox(){		
		$this->log('debug', 'Remove first mail from mailbox ' . $this->mList->name . ' (id: ' . $this->mList->id . ')', MstConsts::LOGENTRY_MAIL_RETRIEVE);
		$nMsgs = ($this->mailboxAdapter ? $this->mailboxAdapter->getMessageCount() : 0); // number of messages in mailbox
		if($nMsgs > 0) {
			$this->log('debug', 'Mailbox OK (id ' . $this->mList->id . '), #New mails: ' . $nMsgs, MstConsts::LOGENTRY_MAIL_RETRIEVE);
		}else{
			$this->log('debug', 'Mailbox OK (id ' . $this->mList->id . '), No new mails', MstConsts::LOGENTRY_MAIL_RETRIEVE);
		}
		$nr = 1;
		if($nMsgs > 0){
			$this->log('debug', 'Deleting mail ' . $nr . ' from mailbox', MstConsts::LOGENTRY_MAIL_RETRIEVE);
			$res = $this->markOrDeleteOrMoveMail($nr, false, '', true, false, '');
		}else{
			$this->log('debug', 'No mail to remove from mailbox', MstConsts::LOGENTRY_MAIL_RETRIEVE);
            $nr = 0;
		}
        return $nr;
	}
	
	function removeAllMailsFromMailbox(){		
		$this->log('debug', 'Remove all mail from mailbox ' . $this->mList->name . ' (id: ' . $this->mList->id . ')', MstConsts::LOGENTRY_MAIL_RETRIEVE);
		$nMsgs = ($this->mailboxAdapter ? $this->mailboxAdapter->getMessageCount() : 0); // number of messages in mailbox
		if($nMsgs > 0) {
			$this->log('debug', 'Mailbox OK (id ' . $this->mList->id . '), #New mails: ' . $nMsgs, MstConsts::LOGENTRY_MAIL_RETRIEVE);
		}else{
			$this->log('debug', 'Mailbox OK (id ' . $this->mList->id . '), No new mails', MstConsts::LOGENTRY_MAIL_RETRIEVE);
		}
		$nr = 1; // mail nr 		
		while ($nr <= $nMsgs) {
			$this->log('debug', 'Deleting mail ' . $nr . ' from mailbox', MstConsts::LOGENTRY_MAIL_RETRIEVE);
			$res = $this->markOrDeleteOrMoveMail($nr, false, '', true, false, '');
			$nr++;
		}
        return ($nr-1);
	}
	
	function getInboxStatus(){		
		$this->log('debug', 'getInboxStatus() Get Inbox Status for ' . $this->mList->name . ' (id: ' . $this->mList->id . ')');
		$mailboxStatus = ($this->mailboxAdapter ? $this->mailboxAdapter->getInboxStatus() : false);
        if(!$mailboxStatus){
            return false;
        }
		$nMsgs = $mailboxStatus->Nmsgs; // number of messages in mailbox
		$this->log('debug', 'Mailbox OK (id ' . $this->mList->id . '), Status: ' .print_r($mailboxStatus, true));
        for($i=1; $i<=$nMsgs; $i++){
            $message = $mailboxStatus->messages[$i-1];
            $this->log('debug', 'UID of message no '.$i.': '.$message->UID);
        }
		$this->log('debug', 'getInboxStatus() Result: '.print_r($mailboxStatus, true));
		return $mailboxStatus;
	}
		
	function retrieveAllMessages($minDuration, $execEnd){			
		$mailingListUtils = MstFactory::getMailingListUtils();
		$timeout = false;
		$nMsgs = ($this->mailboxAdapter ? $this->mailboxAdapter->getMessageCount() : 0); // number of messages in mailbox
		if($nMsgs > 0){
			$this->log('info', 'Mailbox OK (id ' . $this->mList->id . '), #New Mails: ' . $nMsgs, MstConsts::LOGENTRY_MAIL_RETRIEVE);
		}else{
			$this->log('debug', 'Mailbox OK (id ' . $this->mList->id . '), No new mails', MstConsts::LOGENTRY_MAIL_RETRIEVE);
		}
		$nr = 1; // mail nr (index within IMAP/POP inbox, starts with 1)
        $nrRetrievedMessages = 0; // counter of actual retrieved messages (not including emails being dropped before retrieved fully)
		while ($nr <= $nMsgs && $timeout == false) {
			$timeLeft = $execEnd - time();
			$this->log('debug', 'Time left: ' .  $timeLeft
						. ' for retrieving mails (execEnd: ' . $execEnd 
						. ', minDuration: ' . $minDuration . ')', MstConsts::LOGENTRY_MAIL_RETRIEVE);				
			if(($execEnd - time()) > $minDuration){	
				$dropMail = $this->isMailToBeDroppedUnretrieved($nr);
				if($dropMail){
					$this->log('debug', 'Drop mail, deleting mail from mailbox', MstConsts::LOGENTRY_MAIL_RETRIEVE);
					$res = $this->markOrDeleteOrMoveMail($nr, false, '', true, false, '');
					$this->log('info', 'Mail to drop was removed from mailbox: ' . ($res ? 'Yes' : 'No'), MstConsts::LOGENTRY_MAIL_RETRIEVE);
					$nr++;
					continue;
				}
				$mail = $this->getMessage($nr);
				$mail = $this->preprocessMessage($mail);
				if($this->storeMessageAndAttachments($mail)){	
					$this->log('debug', 'Deleting mail from mailbox', MstConsts::LOGENTRY_MAIL_RETRIEVE);
					$res = $this->markOrDeleteOrMoveMail($nr, false, '', true, false, '');
					$this->log('info', 'Mail removed from mailbox: ' . ($res ? 'Yes' : 'No'), MstConsts::LOGENTRY_MAIL_RETRIEVE);
					$mailingListUtils->setLastMailRetrieved($this->mList->id);
				}else{
					$this->log('error', 'Could not store mail: '.print_r($mail, true), MstConsts::LOGENTRY_MAIL_RETRIEVE);
				}
                $mail = null;
                unset($mail); // object not needed anymore
                $nrRetrievedMessages++;
			}else{
				$this->log('info', 'Timeout while retrieving mails...', MstConsts::LOGENTRY_MAIL_RETRIEVE);	
				$timeout = true;
			}
            $nr++;
        }
        return $nrRetrievedMessages; // return number of retrieved emails
	}
	
	function isMailToBeDroppedUnretrieved($nr){
		$this->log('debug', 'isMailToBeDroppedUnretrieved() for mail no '.$nr);
		$convUtils 	= MstFactory::getConverterUtils();
		$mailUtils = MstFactory::getMailUtils();
		$dropMail = false;
		$rawHeader = ($this->mailboxAdapter ? $this->mailboxAdapter->getRawHeader($nr) : false);
	
        if(!$rawHeader || strlen(trim($rawHeader)) <= 10){
            // Header was blank or close to blank, we will try this once again
            $this->log('error', 'isMailToBeDroppedUnretrieved Failed to receive raw header, result returned was: '.$rawHeader);
            $rawHeader = ($this->mailboxAdapter ? $this->mailboxAdapter->getRawHeader($nr) : false);
            $this->log('error', 'isMailToBeDroppedUnretrieved 2nd try for raw header yielded: '.$rawHeader);
        }

		$headers = $mailUtils->getHeaderFieldsAndContents($rawHeader);
		$this->log('debug', 'Converted Raw Header: '.print_r($headers, true));
				
		$header = $convUtils->object2Array($this->mailboxAdapter ? $this->mailboxAdapter->getHeaderInfo($nr, 255, 255) : false); 
		$subject = $convUtils->getStringAsNativeUtf8($header['subject']);

		$msgIdValue = $mailUtils->getHeaderValue($rawHeader, MstConsts::MAIL_HEADER_MSG_ID);
		if($mailUtils->arraySearchWithVariations($headers->headerFields, MstConsts::MAIL_HEADER_MSG_ID) !== false){
			$dropMail = true;		
			$this->log('debug', 'Found ' . MstConsts::MAIL_HEADER_MSG_ID . ' (value: '.$msgIdValue.') in header of mail: ' . $subject, MstConsts::LOGENTRY_MAIL_RETRIEVE);
		}
		
		$senderValue = $mailUtils->getHeaderValue($rawHeader, MstConsts::MAIL_HEADER_SENDER);
		if($senderValue && !is_null($senderValue)){
			if(strtolower(trim($senderValue)) === strtolower(trim($this->mList->list_mail))){
				$dropMail = true;
				$this->log('debug', 'Found ' . MstConsts::MAIL_HEADER_SENDER . ' (value: '.$senderValue.') in header of mail: ' . $subject, MstConsts::LOGENTRY_MAIL_RETRIEVE);
			}
		}
		
		$returnPathValue = $mailUtils->getHeaderValue($rawHeader, MstConsts::MAIL_HEADER_RETURN_PATH);
		if($returnPathValue && !is_null($returnPathValue)){
			if(strtolower(trim($returnPathValue)) === strtolower(trim($this->mList->list_mail))){
				$dropMail = true;
				$this->log('debug', 'Found ' . MstConsts::MAIL_HEADER_RETURN_PATH . ' (value: '.$returnPathValue.') in header of mail: ' . $subject, MstConsts::LOGENTRY_MAIL_RETRIEVE);
			}
		}
				
		if(!$dropMail){
			$mailSizeLimit = $this->mList->mail_size_limit;
			if(trim($mailSizeLimit) === ''){
				$mailSizeLimit = 0;
			}
			if($mailSizeLimit > 0){
				$this->log('debug', 'Mail size limit defined for this list: ' . $mailSizeLimit . 'kByte');
				// we have defined an email size limit
				$structure 	= $convUtils->object2Array($this->mailboxAdapter ? $this->mailboxAdapter->getStructure($nr) : false); // get complete mail structure				
				$mailSize = $mailUtils->getMailSize($structure);
				if($mailSize > 0){
					// we know the mail size
					$mailSize = floor($mailSize/1024); // bytes to kBytes
					$this->log('debug', 'We have an email size available for size check: ' . $mailSize . 'kByte');
					if($mailSize > $mailSizeLimit){
						$this->log('info', 'Email has ' . $mailSize . 'kByte -> larger than allowed maximum of ' . $mailSizeLimit . 'kByte, will be dropped');
						$dropMail = true; // mail too large, will be dropped	

                        list($senderName, $senderEmail) = $this->getNameAndEmailFromHeader($header, 'from');
						$emailTooLarge = true;

                        $allowPrecedenceBulkMessages = ($this->mList->allow_bulk_precedence > 0 ? true : false);
						$isBouncedMail 	= $mailUtils->isBouncedMail($rawHeader, $allowPrecedenceBulkMessages);
						if(!$isBouncedMail){ // only fire event if it is not a bounced email	
							// ####### TRIGGER NEW EVENT #######
							$mstEvents = MstFactory::getEvents();
							$mstEvents->mailIsNotForwarded($this->mList->id, $subject, $senderName, $senderEmail, false, false, $emailTooLarge);
							// #################################
						}					
					}else{
						$this->log('debug', 'Email has ' . $mailSize . 'kByte -> smaller than allowed maximum of ' . $mailSizeLimit . 'kByte');
					}
				}
			}
		}
		return $dropMail;
	}
	
	/*
	 * Example for header given to getOriginalRecipientsOfMail
	 * [to] => Array
        (
            [0] => Array
                (
                    [personal] => John Doe
                    [mailbox] => john.doe
                    [host] => example.com
                )

        )
	 */
	function getOriginalRecipientsOfMail($header, $toOrCC){
		$convUtils 	= MstFactory::getConverterUtils();
		$recips = array();
		if(array_key_exists($toOrCC, $header)){
			$headerRecipArr = $header[$toOrCC];
			foreach ($headerRecipArr AS $headerRecip){
				$recipEmail = $convUtils->imapUtf8($headerRecip['mailbox'] . '@' . $headerRecip['host']);
				$recipName = '';
				if(array_key_exists('personal', $headerRecip)){
					$recipName = $convUtils->imapUtf8($headerRecip['personal']);
				}
				$recipObj = new stdClass();
				$recipObj->email = $recipEmail;
				$recipObj->name = $recipName;
				$recips[] = $recipObj;
			}
		}
		$this->log('debug', 'getOriginalRecipientsOfMail for "'.$toOrCC.'": '.print_r($recips, true));
		return $recips;
	}

    function getNameAndEmailFromHeader($headerArray, $arrayKey = 'to', $default = ''){
        $convUtils 	= MstFactory::getConverterUtils();
        $name = $default;
        $email = $default;
        if(array_key_exists($arrayKey, $headerArray) && count($headerArray[$arrayKey])){
            $theHeader = $headerArray[$arrayKey][0];
            $name = array_key_exists('personal', $theHeader) ? $convUtils->imapUtf8($theHeader['personal']) : $default;
            $email = (array_key_exists('mailbox', $theHeader) && array_key_exists('host', $theHeader)) ? $convUtils->imapUtf8($theHeader['mailbox'] . '@' . $theHeader['host']) : $default;
        }
        return array($name, $email);
    }
	
	function getMessage($nr){					
		$dbUtils	= MstFactory::getDBUtils();
		$mstUtils 	= MstFactory::getUtils();
		$mailUtils 	= MstFactory::getMailUtils();
		$hashUtils 	= MstFactory::getHashUtils();
		$convUtils 	= MstFactory::getConverterUtils();

		$mail = new stdClass;
		$mail->isBouncedMail 	= false;
		$mail->isFilteredMail 	= false;
		$mail->hasUnauthSender 	= false;
		
		$header 	= $convUtils->object2Array($this->mailboxAdapter ? $this->mailboxAdapter->getHeaderInfo($nr, 255, 255) : false); // get most important mail header fields
		$rawHeader	= ($this->mailboxAdapter ? $this->mailboxAdapter->getRawHeader($nr) : false); // get raw header
		$structure 	= $convUtils->object2Array($this->mailboxAdapter ? $this->mailboxAdapter->getStructure($nr) : false); // get complete mail structure		
		
		$this->log('debug', ' ################## NEW_MAIL_START ################## ', MstConsts::LOGENTRY_MAIL_RETRIEVE);
		$this->log('debug', 'Working on mail #No ' . $nr, MstConsts::LOGENTRY_MAIL_RETRIEVE);
		$this->log('debug', 'Mail Header:', MstConsts::LOGENTRY_MAIL_RETRIEVE);
		$this->log('debug', print_r($header, true), MstConsts::LOGENTRY_MAIL_RETRIEVE);
		$this->log('debug', 'Raw Mail Header:', MstConsts::LOGENTRY_MAIL_RETRIEVE);
		$this->log('debug', $rawHeader, MstConsts::LOGENTRY_MAIL_RETRIEVE);
		$this->log('debug', 'Mail Structure:', MstConsts::LOGENTRY_MAIL_RETRIEVE);
		$this->log('debug', print_r($structure, true), MstConsts::LOGENTRY_MAIL_RETRIEVE);

        $this->log('debug', 'Now '.time());
		$mail = new stdClass;			
		$mail->udate_timestamp		= $this->getHeaderUnixTimestamp($header, $rawHeader);
        $dateTimeObj = DateTime::createFromFormat('U', (string)$mail->udate_timestamp); // convert to object (knowing we keep this in UTC TZ)
        if($dateTimeObj){
            $mail->receive_timestamp	= $dateTimeObj->format('Y-m-d H:i:s');
            $this->log('debug', 'From udate '.$mail->udate_timestamp.' to UTC date '.$mail->receive_timestamp); // prior v1.8.7, we had localized dates in the DB :-/
        }else{
            $mail->receive_timestamp = gmdate('Y-m-d H:i:s', $mail->udate_timestamp);
            $this->log('warning', 'Could not build DateTime from udate '.$mail->udate_timestamp.', using gmdate fallback '.$mail->receive_timestamp, MstConsts::LOGENTRY_MAIL_RETRIEVE);
        }
		$mail->subject				= (array_key_exists('subject', $header) ? $convUtils->getStringAsNativeUtf8($header['subject']) : '');

        list($mail->to_name, $mail->to_email) = $this->getNameAndEmailFromHeader($header, 'to');
        list($mail->from_name, $mail->from_email) = $this->getNameAndEmailFromHeader($header, 'from');

		$mail->orig_to_recips		= $mstUtils->jsonEncode($this->getOriginalRecipientsOfMail($header, 'to'));
		$mail->orig_cc_recips		= $mstUtils->jsonEncode($this->getOriginalRecipientsOfMail($header, 'cc'));
		$mail->rawHeader			= $rawHeader;	
		$mail->structure			= $structure;	
		$mail->message_id			= array_key_exists('message_id', $header) ? $header['message_id'] : null;
		$mail->in_reply_to 			= array_key_exists('in_reply_to', $header) ? $header['in_reply_to'] : null;
		$mail->references_to		= array_key_exists('references', $header) ? $header['references'] : null;
		$mail->size_in_bytes		= $mailUtils->getMailSize($structure);
		$mail->hashkey 				= $hashUtils->getMailHashkey();
		$mail->listId				= $this->mList->id;
		
		$mail->type 		= $structure['type'];
		$mail->encoding 	= $structure['encoding'];
		$mail->parameters 	= $structure['parameters'];
		$mail->charset	 	= $mailUtils->extractCharset($mail->parameters);
		$mail->hasSubtype 	= $structure['ifsubtype'] == 1 ? true : false;
		$mail->subtype 		= $mail->hasSubtype ? $structure['subtype'] : null;

        $mail->content_type = $mailUtils->extractContentType($mailUtils->getHeaderValue($rawHeader, MstConsts::MAIL_HEADER_CONTENT_TYPE));
		
		if($mail->size_in_bytes > 0){ // Make notes about the size before actually retrieving the body part(s)
			$mailSizeInKBytes = floor($mail->size_in_bytes/1024); // bytes to kBytes
			if($mailSizeInKBytes >= 1024){ // larger than 1 MB
				$mailSizeInMegaBytes = floor($mailSizeInKBytes/1024);
                $logMsg = 'Mail (list ID: ' . $this->mList->id . ') "'.$mail->subject.'" has a size of '.$mailSizeInMegaBytes.' MB!';
				$this->log('debug', $logMsg);
				if($mailSizeInMegaBytes >= 3){ // larger than 3 MB
					$this->log('info', $logMsg);
				}
				if($mailSizeInMegaBytes >= 10){ // larger than 10 MB
					$this->log('warning', $logMsg);
				}
                if($mailSizeInMegaBytes >= 20){ // larger than 20 MB
                    $this->log('error', $logMsg);
                }
			}else{
				$this->log('debug', 'Mail (list ID: ' . $this->mList->id . ') "'.$mail->subject.'" is small with a size of '.$mailSizeInKBytes.' kBytes');
			}
		}else{
			$this->log('debug', 'No size info for mail "'.$mail->subject.'" (list ID: ' . $this->mList->id . ')');
		}
		
		$content = $this->getBodyAndAttachmentsOfMail($nr, $mail);
        $mail->body = array_key_exists('body', $content) ? $content['body'] : null;
        $mail->html = array_key_exists('html', $content) ? $content['html'] : null;
        $mail->attachments = array_key_exists('attachments', $content) ? $content['attachments'] : array();
		$mail->has_attachments = ( (is_array($mail->attachments) && count($mail->attachments) > 0) ? '1' : '0');
		
		return $mail;
	}

    function getHeaderUnixTimestamp($header, $rawHeader = ''){
        if(is_array($header) && array_key_exists('udate', $header) && is_numeric($header['udate'])){
            return intval($header['udate']);
        }

        if(is_array($header) && array_key_exists('date', $header)){
            $headerDate = $header['date'];
            if(is_object($headerDate) && method_exists($headerDate, 'format')){
                $headerDate = $headerDate->format('r');
            }
            $timestamp = strtotime((string)$headerDate);
            if($timestamp !== false){
                return $timestamp;
            }
        }

        if(is_string($rawHeader) && strlen(trim($rawHeader)) > 0){
            $mailUtils = MstFactory::getMailUtils();
            $rawDate = $mailUtils->getHeaderValue($rawHeader, 'Date');
            if($rawDate){
                $timestamp = strtotime((string)$rawDate);
                if($timestamp !== false){
                    return $timestamp;
                }
            }
        }

        $fallbackTimestamp = time();
        $this->log('warning', 'No usable message date found, using current timestamp '.$fallbackTimestamp, MstConsts::LOGENTRY_MAIL_RETRIEVE);
        return $fallbackTimestamp;
    }
	
	function preprocessMessage($mail){			
		$mailUtils 	= MstFactory::getMailUtils();
        $subscrUtils = MstFactory::getSubscribeUtils();
		$threadUtils = MstFactory::getThreadUtils();
		
		$this->log('debug', 'preprocessMessage()');
        $allowPrecedenceBulkMessages = ($this->mList->allow_bulk_precedence > 0 ? true : false);
        $mail->sendUnauthSenderNotification = true; // default
		$mail->isBouncedMail 	= $mailUtils->isBouncedMail($mail->rawHeader, $allowPrecedenceBulkMessages);
		$mail->hasUnauthSender 	= !($this->isAllowed2Send($mail->from_email));
		
		$this->log('debug', 'Unauth. Sender: ' . ($mail->hasUnauthSender ? 'Yes' : 'No') 
					. ', is bounced mail: ' . ($mail->isBouncedMail ? 'Yes' : 'No'), MstConsts::LOGENTRY_MAIL_RETRIEVE);

        // The from address might be among the blocked email address in the configuration (no matter whether from address might be blocked already or not)
        // We check this here and not earlier as we do not want to trigger an event should it be an unauthorized/blocked email address.
        // The reason is that this functionality is primarily used to weed out bounce emails.
        $globalBlockedEmailAddress = $mailUtils->isBlockedEmailAddress($mail->from_email);
        if($globalBlockedEmailAddress){
            $mail->hasUnauthSender = true; // is unauthorized sender
            $mail->sendUnauthSenderNotification = false; // we do not want to send events / notifications to sender
            $mstConf = MstFactory::getConfig();
            $this->log('info', 'Unauth. Sender through the fact that FROM address '.$mail->from_email.' is among blocked email addresses: '.print_r($mstConf->getBlockedEmailAddresses(), true), MstConsts::LOGENTRY_MAIL_RETRIEVE);
        }

        if($mail->hasUnauthSender && !$mail->isBouncedMail && !$globalBlockedEmailAddress){
            $senderBlocked = true;
            // ####### TRIGGER NEW EVENT #######
            $mstEvents = MstFactory::getEvents();
            $mstEvents->mailIsNotForwarded($this->mList->id, $mail->subject, $mail->from_name, $mail->from_email, $senderBlocked, false, false);
            // #################################
        }
		
		$mail->isFilteredMail = false;
		
		$filterMails = ($this->mList->filter_mails == 1 ? true : false);
		if($filterMails){
			$mail->isFilteredMail = $mailUtils->checkMailWithWordsToFilter($mail);
			$this->log('info', 'Mail filtering active for this list, mail blocked because of word filter: '
				. ($mail->isFilteredMail ? 'yes' : 'no'), MstConsts::LOGENTRY_MAIL_RETRIEVE);	
				
			if($mail->isFilteredMail && !$mail->isBouncedMail){
				$emailFilteredByWords = true;	
				// ####### TRIGGER NEW EVENT #######
				$mstEvents = MstFactory::getEvents();
				$mstEvents->mailIsNotForwarded($this->mList->id, $mail->subject, $mail->from_name, $mail->from_email, false, $emailFilteredByWords, false);
				// #################################						
			}	
		}else{
			$this->log('debug', 'Mail filtering not active');
		}

        $mail->sender_user_id = 0;
        $mail->sender_is_core_user = 0;
        $senderInfo = $subscrUtils->getUserByEmail($mail->from_email, true);
        if($senderInfo && $senderInfo->user_found){
            $mail->sender_user_id = $senderInfo->user_id;
            $mail->sender_is_core_user = $senderInfo->is_core_user;
            $this->log('debug', 'Was able to identify sender in DB, user_id: '.$mail->sender_user_id. ', is_core_user: '.$mail->sender_is_core_user);
        }else{
            $this->log('debug', 'Was NOT able to identify sender in DB, getUserByEmail returned: '.print_r($senderInfo, true));
        }

        $mail->needsModeration = $this->isMailToBeModerated($senderInfo);

        if($mail->needsModeration){
            $this->log('info', 'Mail "'.$mail->subject.'" of list '.$this->mList->name . ' (id: ' . $this->mList->id . ') needs to be put into moderation');
        }

		$mail->sender_dmarc_relevant = 0;
        if($mailUtils->isSentFromDMARC_PolicyRejectProvider($mail->from_email)){
            $mail->sender_dmarc_relevant = 1;
        }
		
		// try to remove all mail modifications that were applied previously
		// -> only when this is an answer to a mail that was processed with Mailster 			
		$mail 	= $mailUtils->undoSubjectModifications($mail, $this->mList);			  
		$mail 	= $mailUtils->undoMailBodyModifications($mail, $this->mList);

        $mail->subject = $mailUtils->shortenSubjectIfNeeded($mail->subject);

		$mail->references_to_orig = $mail->references_to; // backup references
		// Clean up empty or incomplete references
		$mail->references_to = $threadUtils->cleanUpReferencesString($mail->references_to);
		// Remove Mailster Message Reference
		$mail->references_to = $threadUtils->removeMailsterThreadReference($mail->references_to);
		// Shorten references if too long
		$mail->references_to = $threadUtils->shortenReferencesIfNeeded($mail->references_to);

        $this->log('debug', 'preprocessMessage() Mail after all modifications: '.print_r($mail, true));

		return $mail;
	}
	
	function storeMessageAndAttachments($mail){		
		$mstUtils 		= MstFactory::getUtils();
		$mstQueue 		= MstFactory::getMailQueue();
		$threadUtils 	= MstFactory::getThreadUtils();
		$insertId = 0;
		$this->log('debug', 'storeMessageAndAttachments()');
				
        $attachUtils = MstFactory::getAttachmentsUtils();
        $saved = $attachUtils->storeAttachments('', $mail->attachments);
        $mail->has_attachments = empty($saved) ? '0' : '1';
        $registered = false;
        $beforePublish = function($storedMail) use ($attachUtils, $saved, &$registered){
            $attachUtils->saveAttachmentsInDB($storedMail->id, $saved);
            $registered = true;
        };
        try {
            if(!$mail->isBouncedMail && !$mail->hasUnauthSender && !$mail->isFilteredMail && !$mail->needsModeration){
                $insertId = $mstQueue->saveAndEnqueueMail($mail, $this->mList, $beforePublish);
            }else{
                $insertId = $mstQueue->saveNonQueueMail($mail, $this->mList, $mail->hasUnauthSender,
                    $mail->isBouncedMail, $mail->isFilteredMail, $mail->needsModeration, $beforePublish);
            }
        } finally {
            if(!$registered){ $attachUtils->discardStoredAttachments($saved); }
        }
        if($insertId <= 0){ return false; }
        $mail->id = $insertId;

		$this->log('debug', 'Need to assign a thread to the mail...', MstConsts::LOGENTRY_MAIL_RETRIEVE);
		$threadId = $threadUtils->getThreadIdOfMail($mail);
		if(!$threadId){
			if($mail->isBouncedMail == false){
				$threadId = $threadUtils->createNewThread($mail); // we have to create a new thread
			}else{
				$threadId = 0;
				$this->log('debug', 'No thread ID found for bounced mail, no new thread will be assigned to the email', MstConsts::LOGENTRY_MAIL_RETRIEVE);
			}
		}
		
		$mail->thread_id = $threadId;
		if($threadId){
			$threadUtils->updateMailWithThreadId($mail->id, $threadId);
		}

		if($mail->needsModeration) {
			if (($mail->isBouncedMail == false) && ($mail->hasUnauthSender == false) && ($mail->isFilteredMail == false)) {
				$this->log('debug', 'Email ID '.$mail->id.' requires moderation, send request for moderation');
				$moderationUtils = MstFactory::getModerationUtils();
				$moderationUtils->sendRequestForModeration($mail->id);
			}else{
				$this->log('debug', 'Email ID '.$mail->id.': skip moderation, because is a bounced/blocked/filtered email');
			}
		}

		if ($insertId > 0) {
            $mailUtils = MstFactory::getMailUtils();
            $mailObj2Check = $mailUtils->getMail($insertId);
            $this->log('debug', 'Email ID '.$insertId.' check-loaded from DB: '.print_r($mailObj2Check, true));
			return true;
		}

		return false;
	}
	
	function storeAttachments($mail){
		$mstConfig 		= MstFactory::getConfig();
		$attachUtils 	= MstFactory::getAttachmentsUtils();
		$this->log('debug', 'storeAttachments()');
		
		$this->log('debug', 'Has attachments to save: ' . ((count($mail->attachments) > 0) ? 'Yes' : 'No'), MstConsts::LOGENTRY_MAIL_RETRIEVE);
		$baseDir = "";
		$savedAttachs = $attachUtils->storeAttachments($baseDir, $mail->attachments); // Save attachments to files
        try {
            $attachUtils->saveAttachmentsInDB($mail->id, $savedAttachs);
        } catch (Throwable $e){
            $attachUtils->discardStoredAttachments($savedAttachs);
            throw $e;
        }
		$mail->has_attachments = ( count($mail->attachments) > 0 ? '1' : '0');
		
		return $mail;
	}
	
	
	function markOrDeleteOrMoveMail($nr, $markIt, $markType, $deleteIt, $moveIt, $moveTarget){
		$res = false;

		if($markIt){				
		    switch($markType) {
		      case 'unread':
		        $res = ($this->mailboxAdapter ? $this->mailboxAdapter->clearFlag($nr.':'.$nr, '\\SEEN') : false);
		      break;
		      case 'read':
		        $res = ($this->mailboxAdapter ? $this->mailboxAdapter->setFlag($nr.':'.$nr, '\\SEEN') : false);
		      break;
		      case 'flagged':
		        $res = ($this->mailboxAdapter ? $this->mailboxAdapter->setFlag($nr.':'.$nr, '\\FLAGGED') : false);
		      break;
		      case 'unflagged':
		        $res = ($this->mailboxAdapter ? $this->mailboxAdapter->clearFlag($nr.':'.$nr, '\\FLAGGED') : false);
		      break;
		      case 'answered':
		        $res = ($this->mailboxAdapter ? $this->mailboxAdapter->setFlag($nr.':'.$nr, '\\Answered') : false);
		      break;
		    }										
		}
		if($deleteIt){
			$res = ($this->mailboxAdapter ? $this->mailboxAdapter->deleteMessage($nr) : false);
			$this->log('debug', 'markOrDeleteOrMoveMail -> delete with imap_delete of nr '.$nr.': '.($res ? 'okay':'NOT OKAY'));
			$setFlagRes = ($this->mailboxAdapter ? $this->mailboxAdapter->setFlag($nr.':'.$nr, '\\Deleted') : false);
			$this->log('debug', 'markOrDeleteOrMoveMail -> delete with imap_setflag_full of nr '.$nr.': '.($setFlagRes ? 'okay':'NOT OKAY'));
		}
		if($moveIt){
			$res = ($this->mailboxAdapter ? $this->mailboxAdapter->moveMessage($nr, $moveTarget) : false);	
		}
		
		return $res;
	}
	
	
	function getBodyAndAttachmentsOfMail($nr, $mail){
		$mstConfig = MstFactory::getConfig();
		
		$res = array();
		$this->log('debug', 'getBodyAndAttachmentsOfMail()');
		if($mail->type == MstConsts::MAIL_TYPE_PLAIN) { 
			$this->log('debug', 'Is not a multipart mail', MstConsts::LOGENTRY_MAIL_RETRIEVE);
			$res = $this->getMessageContentOfMail($nr, $mail);
		}elseif($mail->type == MstConsts::MAIL_TYPE_MULTIPART) {  
			$this->log('debug', 'Is multipart mail', MstConsts::LOGENTRY_MAIL_RETRIEVE);
			$res = $this->getMultipartMessageContentOfMail($nr, $mail);
		}
		if($mstConfig->isUndoLineWrapping()){
            $this->log('debug', 'getBodyAndAttachmentsOfMail --> undo line wrapping!');
			$res['html'] = (!is_null($res['html'])) ? str_replace(' '.CHR(13).CHR(10),' ',$res['html']) : $res['html'];
			$res['body'] = (!is_null($res['body'])) ? str_replace(' '.CHR(13).CHR(10),' ',$res['body']) : $res['body'];
		}
		$this->log('debug', 'Plain text (if available) - remove html entities...', MstConsts::LOGENTRY_MAIL_RETRIEVE);
        $res['body'] = isset($res['body']) ? html_entity_decode($res['body']) : null;
		
		return $res;
	}
	
	function getMessageContentOfMail($nr, $mail){
		$mstUtils 	= MstFactory::getUtils();
		$mailUtils 	= MstFactory::getMailUtils();
		$convUtils 	= MstFactory::getConverterUtils();

        $attachs = array();
		$singleContent = array();
		$singleContent['body'] = null;
		$singleContent['html'] = null;
		$singleContent['attachments'] = array();
		
		$this->log('debug', 'getMessageContentOfMail()');
		
		$body = ($this->mailboxAdapter ? $this->mailboxAdapter->getBody($nr, array('internal'=>true)) : false);
		$this->log('debug', 'Single Part Mail Raw Body (Encoding '.$mail->encoding.', Charset '.$mail->charset.'): ' . $body, MstConsts::LOGENTRY_MAIL_RETRIEVE);
		$encBody = $convUtils->encodeText($body, $mail->encoding, $mail->charset);
		$this->log('debug', 'Single Part Mail Encoded Body: ' . $encBody, MstConsts::LOGENTRY_MAIL_RETRIEVE);
		
		if($mail->hasSubtype && (strtoupper($mail->subtype) === 'HTML')){
			$this->log('debug', 'Is HTML single part mail', MstConsts::LOGENTRY_MAIL_RETRIEVE);
			$singleContent['html'] = $encBody; // html text
		}else{
			if(strtoupper($mail->subtype) !== 'CALENDAR'){
				$this->log('debug', 'Is plain text single part mail', MstConsts::LOGENTRY_MAIL_RETRIEVE);
				$singleContent['body'] = $encBody; // plain text
			}else{
				$this->log('debug', 'This mail has subtype CALENDAR, is a an meeting invitation, consider message as attachment...', MstConsts::LOGENTRY_MAIL_RETRIEVE);
				$structure = $mail->structure;
				$fileName = $mailUtils->getAttachmentFilename($structure); // extract attachment filename
				$fileName = $convUtils->imapUtf8($fileName);
				$fileName = rawurlencode($fileName);
				$contentId = $mailUtils->getContentId($structure);
				$type = $structure['type'];
				$disposition = 'ATTACHMENT';
	
				$params = '';						
				if(array_key_exists('parameters', $structure)){
					$parameters = $structure['parameters'];
					$this->log('debug', 'Found ' . count($parameters) . ' parameters for attachment', MstConsts::LOGENTRY_MAIL_RETRIEVE);
					$params = $mailUtils->getAttachmentParameters($parameters, 255);
				}
				$attachs[] = array("filename" => $fileName, "filedata" => $encBody,
									"disposition" => $disposition, "content_id" => $contentId,
									"type" => $type, "subtype" => strtoupper($mail->subtype), "params" => $params);
				$this->log('debug', 'Meeting as attachment: ' . print_r($attachs, true), MstConsts::LOGENTRY_MAIL_RETRIEVE);
			}
		}
		$singleContent['attachments'] = $attachs;
		return $singleContent;			
	}
	
	function getMultipartMessageContentOfMail($nr, $mail){
		$mstUtils 	= MstFactory::getUtils();
		$mailUtils 	= MstFactory::getMailUtils();
		$convUtils 	= MstFactory::getConverterUtils();
		
		$this->log('debug', 'getMultipartMessageContentOfMail()');
		
		$struct = $mail->structure;
		$parts = $struct['parts'];
		$i = 0;
		$endwhile = false;		
		$attachs = array();				
		$stack = array(); // Stack while parsing message
		$body = '';
		$html = '';
		
		$rawBody = ($this->mailboxAdapter ? $this->mailboxAdapter->getBody($nr, array('internal'=>true)) : false);
		$this->log('debug', 'Raw Body: ' . $rawBody, MstConsts::LOGENTRY_MAIL_RETRIEVE);
								
		while (!$endwhile) {
			if (!array_key_exists($i, $parts)) {
                // no more entries in parts array, so we are finished (at least with this parts level)
				if (count($stack) > 0) {
					$this->log('debug', 'next in stack', MstConsts::LOGENTRY_MAIL_RETRIEVE);
					$parts = $stack[count($stack)-1]["p"];
					$i     = $stack[count($stack)-1]["i"] + 1;
					array_pop($stack);
				} else {
					$this->log('debug', 'no more stack content, finished', MstConsts::LOGENTRY_MAIL_RETRIEVE);
					$endwhile = true;
				} 
			}
			if (!$endwhile) {
				$partstring = "";							 
				foreach ($stack as $s) {
					$partstring .= ($s["i"]+1) . ".";
					$this->log('debug', 'new partstring: ' . $partstring, MstConsts::LOGENTRY_MAIL_RETRIEVE);
				}
				$partstring .= ($i+1);
                if(array_key_exists($i, $parts) && is_array($parts[$i]) && array_key_exists('partstring', $parts[$i]) && !empty($parts[$i]['partstring'])){
                    $partstring = $parts[$i]['partstring'];
                }
				
				if(array_key_exists($i, $parts) && !is_null($parts[$i])){
					$disposition 	= (array_key_exists('disposition', $parts[$i]) && !is_null($parts[$i]['disposition'])) ? trim(strtoupper((string)$parts[$i]['disposition'])) : null;
					$subtype 		= (array_key_exists('subtype', $parts[$i]) && !is_null($parts[$i]['subtype'])) ? trim(strtoupper((string)$parts[$i]['subtype'])) : null;
					$encoding 		= $parts[$i]['encoding'];
					$type	 		= $parts[$i]['type'];
					$typeStr = $mailUtils->getContentTypeString($type);
					$this->log('debug', print_r($parts[$i], true), MstConsts::LOGENTRY_MAIL_RETRIEVE);
					$this->log('debug', 'going for part no ' . $i. ' with disposition: ' . $disposition . ', type: ' . $typeStr . ', subtype: ' . $subtype . ', encoding: ' . $encoding, MstConsts::LOGENTRY_MAIL_RETRIEVE);
				}else{
                    $this->log('debug', 'Skip as there is no part '.$i);
					$disposition = null;
					$subtype = null;
					$encoding = null;
					$type = null;
					$typeStr = null;
				}

				if (($subtype == "PLAIN") && ($disposition != "ATTACHMENT")) { // Part is Message
					$charset = $mailUtils->extractCharset($parts[$i]['parameters']);
					$this->log('debug', 'Part no ' . $i . ' (partstr: ' . $partstring . ') is plain text with charset ' . $charset . ' and encoding ' . $encoding, MstConsts::LOGENTRY_MAIL_RETRIEVE);	
						$bodyPart = ($this->mailboxAdapter ? $this->mailboxAdapter->getBodyPart($nr, $partstring, array('internal'=>true)) : false);
						$bodyPart = $convUtils->encodeText($bodyPart, $encoding, $charset);
				//	$this->log('debug', 'Converted Plain Text:<br/>\n'.$bodyPart, MstConsts::LOGENTRY_MAIL_RETRIEVE);	
					$body .= $bodyPart;				
					
				} elseif (($subtype == "HTML") && ($disposition != "ATTACHMENT")) { // Part is HTML Message	
					$charset = $mailUtils->extractCharset($parts[$i]['parameters']);
					$this->log('debug', 'Part no ' . $i . ' (partstr: ' . $partstring . ') is HTML text with charset ' . $charset . ' and encoding ' . $encoding, MstConsts::LOGENTRY_MAIL_RETRIEVE);	
						$htmlPart = ($this->mailboxAdapter ? $this->mailboxAdapter->getBodyPart($nr, $partstring, array('internal'=>true)) : false);	
						$htmlPart = $convUtils->encodeText($htmlPart, $encoding, $charset);
				//	$this->log('debug', 'Converted HTML Text:<br/>\n'.$htmlPart, MstConsts::LOGENTRY_MAIL_RETRIEVE);	
				//	$htmlPart = htmlentities($htmlPart, ENT_NOQUOTES);
				//	$this->log('debug', 'After htmlentities:<br/>\n'.$htmlPart, MstConsts::LOGENTRY_MAIL_RETRIEVE);						
					$html .= $htmlPart;						
				} elseif ($type == MstConsts::MAIL_TYPE_MULTIPART && ($subtype == "MIXED")){
                    $this->log('debug', 'Part no ' . $i . ' (partstr: ' . $partstring . ') is multipart/mixed, thus there is nothing to do besides going to the sublevel', MstConsts::LOGENTRY_MAIL_RETRIEVE);
                }else{
					$contentId = array_key_exists($i, $parts) ? $mailUtils->getContentId($parts[$i]) : null;
					$this->log('debug', 'Part no ' . $i . ' is no message part, content id: ' . $contentId, MstConsts::LOGENTRY_MAIL_RETRIEVE);
					$hasDisposition = (!is_null($disposition)) 	&& (strlen($disposition) > 0);
					$hasSubtype 	= (!is_null($subtype)) 		&& (strlen($subtype) > 0);
					$isAlternative 	= ($subtype === 'ALTERNATIVE');
					$isRelated	 	= ($subtype === 'RELATED');
					$this->log('debug', 'PART INFO disposition: ' . $hasDisposition . ', subtype: ' . $hasSubtype . ', alternative: '. $isAlternative . ', related: '. $isRelated . '', MstConsts::LOGENTRY_MAIL_RETRIEVE);
					if(!$hasDisposition && $hasSubtype && !$isAlternative && !$isRelated){
						$this->log('debug', 'Part no ' . $i . ' with subtype ' . $subtype . ' has no disposition', MstConsts::LOGENTRY_MAIL_RETRIEVE);
						if( (!is_null($contentId)) && (strlen(trim($contentId))>0) ){
							$this->log('debug', 'Assuming part with subtype ' . $subtype . ' is INLINE attachment, has content id: ' . $contentId, MstConsts::LOGENTRY_MAIL_RETRIEVE);
							$disposition = "INLINE";
						}else{
							$this->log('debug', 'Assuming part with subtype ' . $subtype . ' is an ATTACHMENT, has NO content id', MstConsts::LOGENTRY_MAIL_RETRIEVE);
							$disposition = "ATTACHMENT";
						}
					}
					if($disposition === "ATTACHMENT" || $disposition === "INLINE") { // Part is attachment
						$this->log('debug', 'Part no ' . $i . ' is attachment', MstConsts::LOGENTRY_MAIL_RETRIEVE);
						$fileName = $mailUtils->getAttachmentFilename($parts[$i]); // extract attachment filename
						$fileName = $convUtils->imapUtf8($fileName);
						$fileName = rawurlencode($fileName);
						$this->log('debug', 'Attachment (part ' . $i . ') filename: ' . $fileName. ' has content id: ' . ($contentId?$contentId:'No'), MstConsts::LOGENTRY_MAIL_RETRIEVE);	
						$attachPart = ($this->mailboxAdapter ? $this->mailboxAdapter->getBodyPart($nr, $partstring) : false);
						if(($subtype != "PLAIN") && ($subtype != "CALENDAR") && ($encoding != 0) && ($encoding != 1)){	// encoding 0 und 1 hier? Oder lieber mit subtypes arbeiten?
							$this->log('debug', 'Binary attachment, encoding: ' . $encoding, MstConsts::LOGENTRY_MAIL_RETRIEVE);
							if($encoding == 3){ // BASE64 encoding
								$this->log('debug', 'Do base64 decoding', MstConsts::LOGENTRY_MAIL_RETRIEVE);
								$attachPart = base64_decode($attachPart);
							}elseif($encoding == 4){ // QUOTED-PRINTABLE encoding
								$this->log('debug', 'Do quoted-printable decoding', MstConsts::LOGENTRY_MAIL_RETRIEVE);
								$attachPart = quoted_printable_decode($attachPart);
							}else{
								$this->log('warning', 'Binary attachment with unknown encoding: ' . $encoding, MstConsts::LOGENTRY_MAIL_RETRIEVE);
							}
							$this->log('debug', 'Attachment after binary decoding: '.$attachPart);
							
							$doPdfWorkaround = true;
							if($doPdfWorkaround){
								$this->log('debug', 'Do PDF Workaround if applicable');
								if($disposition === "INLINE" && !$contentId){
									$this->log('debug', 'Inline attachment but no content ID...');
									if(trim(strtoupper($typeStr)) === 'APPLICATION' && $subtype === 'PDF'){
										$this->log('info', 'Do PDF Workaround: INLINE Attachment is PDF - convert disposition to ATTACHMENT...');
										$disposition = "ATTACHMENT";
									}
								}
							}
							
						}else{	
							$this->log('debug', 'Plain text attachment, encoding: ' . $encoding, MstConsts::LOGENTRY_MAIL_RETRIEVE);	
							$attachPart = $convUtils->encodeText($attachPart, $encoding, '');
						}
						
						$params = '';						
						if(array_key_exists('parameters', $parts[$i])){
							$parameters = $parts[$i]['parameters'];
							$this->log('debug', 'Found ' . count($parameters) . ' parameters for attachment', MstConsts::LOGENTRY_MAIL_RETRIEVE);
							$params = $mailUtils->getAttachmentParameters($parameters, 255);
						}
						
						$newAttach = array("filename" => $fileName, "filedata" => $attachPart,
											"disposition" => $disposition, "content_id" => $contentId,
											"type" => $type, "subtype" => $subtype, "params" => $params);
						$this->log('debug', 'NEW_ATTACH_READY: ' . print_r($newAttach, true));
						$attachs[] = $newAttach;
						
					}																			
				}			
			}
			if( is_array($parts) && array_key_exists($i, $parts) && is_array($parts[$i]) && array_key_exists('parts', $parts[$i]) ){
                $this->log('debug', 'Sub parts detected, next on same level', MstConsts::LOGENTRY_MAIL_RETRIEVE);
                $this->log('debug', 'Stack before: '.print_r($stack, true));
				$stack[] = array("p" => $parts, "i" => $i);
                $this->log('debug', 'Put this parts array on stack, stack after: '.print_r($stack, true));
				$parts = $parts[$i]['parts'];
                $this->log('debug', 'Now deal with sub parts array: '.print_r($parts, true));
				$i = 0;
			} else {
				$i++;
				$this->log('debug', 'no sub parts detected, next on same level', MstConsts::LOGENTRY_MAIL_RETRIEVE);
			}
		}
		$multiContent = array();
		$multiContent['body'] = $body;
		$multiContent['html'] = $this->buildHTML($html);
		$multiContent['attachments'] = $attachs;
		$this->log('debug', '######################### Main_Body_Parts ############################ ' . print_r($multiContent, true), MstConsts::LOGENTRY_MAIL_RETRIEVE);
		return $multiContent;
	}
	
	
	function buildHTML($str) {	
		if(!is_null($str) && strlen($str)>0){ 	
		   	if (strpos(strtolower($str),"<html") === false){
		  		$header = "<html><head></head>\n";
			   	if (strpos(strtolower($str),"<body") === false){
			   		$body = "\n<body>\n";
			   		$str = $header . $body . $str ."\n</body></html>";
			   	} else {
			   		$str = $header . $str ."\n</html>";
			   	}
		   	}
			$this->log('debug', 'HTML after tag insertion: ' . $str, MstConsts::LOGENTRY_MAIL_RETRIEVE);
		}
	   	return $str;
	}
	
	function isAllowed2Send($sender, $gmailCompatible=true){
		$sender = strtolower(trim($sender));
		$this->log('debug', 'Checking whether ' . $sender . ' is allowed to send...', MstConsts::LOGENTRY_MAIL_RETRIEVE);
		$allowed = false;

		
		if($this->mList->sending_public == 1){ // everybody is allowed to send
			$this->log('debug', 'isAllowed2Send: everybody', MstConsts::LOGENTRY_MAIL_RETRIEVE);
			return true;
		}else{
			$this->log('debug', 'isAllowed2Send: restricted', MstConsts::LOGENTRY_MAIL_RETRIEVE);
		}
		
		if($this->mList->sending_admin == 1){ // only admins are allowed to send
			$adminMail = strtolower(trim($this->mList->admin_mail));
			$this->log('debug', 'isAllowed2Send: admin only (' . $adminMail . ')', MstConsts::LOGENTRY_MAIL_RETRIEVE);
			$allowed = (($sender === $adminMail) ? true : false);
			$allowed = $allowed || ($gmailCompatible && (str_replace('@gmail.com','@googlemail.com', $adminMail) === str_replace('@gmail.com','@googlemail.com', $sender)));
			if($allowed) return true;
		}
		if($this->mList->sending_recipients == 1){ // only recipients are allowed to send
			$this->log('debug', 'isAllowed2Send: recipients only', MstConsts::LOGENTRY_MAIL_RETRIEVE);
			$mstRecipients = MstFactory::getRecipients();
			$allowed = $mstRecipients->isRecipient($this->mList->id, $sender, $gmailCompatible);
			if($allowed) return true;
		}	
		if($this->mList->sending_group == 1){ // only members of certain group are allowed to send
			$this->log('debug', 'isAllowed2Send: group only', MstConsts::LOGENTRY_MAIL_RETRIEVE);
			$groupusersModel = MstFactory::getGroupUsersModel();
			$groupUsers = $groupusersModel->getData($this->mList->sending_group_id);
			$this->log('debug', 'isAllowed2Send: groupUsers: '.print_r($groupUsers, true));
			for($i=0; $i<count($groupUsers); $i++){
				$groupUser = &$groupUsers[$i];
				$guMail = strtolower(trim($groupUser->email));
				if(($guMail === $sender)
					|| ($gmailCompatible && (str_replace('@gmail.com','@googlemail.com', $guMail) === str_replace('@gmail.com','@googlemail.com', $sender)))){
					$this->log('debug', 'isAllowed2Send: '.$guMail.' is within sending group, is allowed');
					$allowed = true;
					break;
				}
			}
			if($allowed) return true;
		}
		return $allowed;
	}

    function isMailToBeModerated($senderInfo){
        /** @var MailsterModelUserGroups $userGroupsModel */
        $userGroupsModel = MstFactory::getModel('usergroups');
        /*
        The following properties are always present
        $senderInfo->user_found [TRUE / FALSE]
        $senderInfo->email
        $senderInfo->name
        $senderInfo->description
        if user_found is true, there are two more properties:
        $senderInfo->user_id
        $senderInfo->is_core_user
         */

        if((!MstFactory::getV()->getFtSetting(MstVersionMgmt::MST_FT_ID_MODERATE)) || ($this->mList->mod_mode == MstConsts::MODERATION_MODE_NO_MODERATION)){
            $this->log('debug', 'Moderation mode NOT active');
            return false;
        }

        $moderationNeeded = false;
        if($this->mList->mod_mode == MstConsts::MODERATION_MODE_ALL_MESSAGES){
            $this->log('debug', 'isMailToBeModerated: All messages need to be moderated');
            $moderationNeeded = true;
        }elseif($this->mList->mod_mode == MstConsts::MODERATION_MODE_MEMBERS_OF_GROUP){
            $this->log('debug', 'isMailToBeModerated: Only messages of group '. $this->mList->mod_moderated_group .' need to be moderated');
            if($senderInfo->user_found){
                if($userGroupsModel->isUserInGroup($senderInfo->user_id, $senderInfo->is_core_user, $this->mList->mod_moderated_group)){
                    $this->log('debug', 'isMailToBeModerated: User (user_id: '.$senderInfo->user_id.', is_core_user: '.$senderInfo->is_core_user.') is member of group ID '.$this->mList->mod_moderated_group.' -> needs to be moderated');
                    $moderationNeeded = true;
                }else{
                    $this->log('debug', 'isMailToBeModerated: User (user_id: '.$senderInfo->user_id.', is_core_user: '.$senderInfo->is_core_user.') is NOT a member of group ID '.$this->mList->mod_moderated_group.', no moderation needed');
                }
            }else{ // $senderInfo->user_found == false
                $this->log('debug', 'No user found for email '.$senderInfo->email.', as such cannot be a member of the group...');
            }
        }else{
            $this->log('warning', 'isMailToBeModerated: Moderation mode is unknown: '.$this->mList->mod_mode);
        }

        if($moderationNeeded){
            $modUtils = MstFactory::getModerationUtils();
            $isEmailAddressFromModerator = $modUtils->isEmailAddressOneOfTheModerators($senderInfo->email, $this->mList);
            if($isEmailAddressFromModerator){
                $this->log('debug', 'isMailToBeModerated: Sender is (one of the) moderator(s), no moderation necessary');
                $moderationNeeded = false;
            }

            if($moderationNeeded && ($this->mList->mod_approve_recipients > 0)){
                $this->log('debug', 'isMailToBeModerated: Auto-approve recipients, check whether sender is a recipient...');
                $mstRecipients = MstFactory::getRecipients();
                $isRecipient = $mstRecipients->isRecipient($this->mList->id, $senderInfo->email);
                if($isRecipient){
                    $this->log('debug', 'isMailToBeModerated: Sender is a recipient, auto-approve this message, no moderation necessary');
                    $moderationNeeded = false;
                }else{
                    $this->log('debug', 'isMailToBeModerated: Sender is NOT a recipient, we cannot auto-approve this message');
                }
            }

            if($moderationNeeded && ($this->mList->mod_approve_group > 0)){
                $this->log('debug', 'isMailToBeModerated: Auto-approve members of group ID '.$this->mList->mod_approve_group_id.', check whether sender is a member...');
                if($senderInfo->user_found){
                    if($userGroupsModel->isUserInGroup($senderInfo->user_id, $senderInfo->is_core_user, $this->mList->mod_approve_group_id)){
                        $this->log('debug', 'isMailToBeModerated: User (user_id: '.$senderInfo->user_id.', is_core_user: '.$senderInfo->is_core_user.') is member of group ID '.$this->mList->mod_approve_group_id.' -> auto-approve this message, no moderation necessary');
                        $moderationNeeded = false;
                    }else{
                        $this->log('debug', 'isMailToBeModerated: User (user_id: '.$senderInfo->user_id.', is_core_user: '.$senderInfo->is_core_user.') is NOT a member of group ID '.$this->mList->mod_approve_group_id.', we cannot auto-approve this message');
                    }
                }else{ // $senderInfo->user_found == false
                    $this->log('debug', 'No user found for email '.$senderInfo->email.', as such cannot be a member of the group...');
                }
            }
        }

        return $moderationNeeded;
    }

}
