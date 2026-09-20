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

if(!class_exists('MstMailingListUtils', false)){
    require_once dirname(__FILE__) . '/MailingListUtils.php';
}

class MstMailboxBackendResolver
{
    public function getSelectableBackends(){
        return array(
            MstConsts::MAILBOX_BACKEND_AUTO => __('Automatic', 'wp-mailster'),
            MstConsts::MAILBOX_BACKEND_PHP_IMAP => __('PHP IMAP (Legacy)', 'wp-mailster'),
            MstConsts::MAILBOX_BACKEND_WEBKLEX => __('Webklex PHP-IMAP', 'wp-mailster'),
        );
    }

    public function getBackendLabel($backendKey){
        $backendOptions = $this->getSelectableBackends();
        if(array_key_exists($backendKey, $backendOptions)){
            return $backendOptions[$backendKey];
        }
        return $backendKey;
    }

    public function getConfiguredBackendKey(){
        $mstConfig = MstFactory::getConfig();
        $backendKey = $mstConfig->getMailboxBackend();
        if(!$backendKey){
            return MstConsts::MAILBOX_BACKEND_AUTO;
        }
        return $backendKey;
    }

    public function resolveBackendKey($backendKey=null){
        if(is_null($backendKey) || $backendKey === '' || $backendKey === MstConsts::MAILBOX_BACKEND_AUTO){
            return $this->resolveAutoBackendKey();
        }

        if($this->isBackendAvailable($backendKey)){
            return $backendKey;
        }

        $log = MstFactory::getLogger();
        $log->warning('Requested mailbox backend "'.$backendKey.'" is not available, falling back to auto resolution');
        return $this->resolveAutoBackendKey();
    }

    public function resolveBackendKeyForMailingList($mailingList, $backendKey=null){
        if(MstMailingListUtils::requiresModernInboxAuth($mailingList)){
            if($this->isBackendAvailable(MstConsts::MAILBOX_BACKEND_WEBKLEX)){
                return MstConsts::MAILBOX_BACKEND_WEBKLEX;
            }

            $log = MstFactory::getLogger();
            $log->warning('Mailing list "' . $mailingList->name . '" requires modern inbox authentication, but Webklex backend is not available');
            return MstConsts::MAILBOX_BACKEND_WEBKLEX;
        }

        return $this->resolveBackendKey($backendKey);
    }

    public function getResolvedBackendKey($backendKey=null){
        return $this->resolveBackendKey($backendKey);
    }

    public function resolveAutoBackendKey(){
        $candidates = array(
            MstConsts::MAILBOX_BACKEND_PHP_IMAP,
            MstConsts::MAILBOX_BACKEND_WEBKLEX,
        );

        for($i=0; $i<count($candidates); $i++){
            if($this->isBackendAvailable($candidates[$i])){
                return $candidates[$i];
            }
        }

        return MstConsts::MAILBOX_BACKEND_PHP_IMAP;
    }

    public function getConfiguredBackendLabel(){
        return $this->getBackendLabel($this->getConfiguredBackendKey());
    }

    public function getResolvedBackendLabel($backendKey=null){
        return $this->getBackendLabel($this->resolveBackendKey($backendKey));
    }

    public function isPhpImapConfiguredOrResolved(){
        $configuredBackendKey = $this->getConfiguredBackendKey();
        return ($configuredBackendKey === MstConsts::MAILBOX_BACKEND_PHP_IMAP
            || $this->resolveBackendKey($configuredBackendKey) === MstConsts::MAILBOX_BACKEND_PHP_IMAP);
    }

    public function isWebklexConfiguredOrResolved(){
        $configuredBackendKey = $this->getConfiguredBackendKey();
        return ($configuredBackendKey === MstConsts::MAILBOX_BACKEND_WEBKLEX
            || $this->resolveBackendKey($configuredBackendKey) === MstConsts::MAILBOX_BACKEND_WEBKLEX);
    }

    public function isBackendAvailable($backendKey){
        $adapter = $this->createAdapter($backendKey, false);
        if(!$adapter){
            return false;
        }
        return $adapter->isAvailable();
    }

    public function getBackendAvailabilityMessage($backendKey){
        $adapter = $this->createAdapter($backendKey, false);
        if(!$adapter){
            return __('Mailbox backend is not implemented', 'wp-mailster');
        }
        return $adapter->getAvailabilityMessage();
    }

    public function createAdapter($backendKey=null, $resolveAuto=true){
        if($resolveAuto){
            if(is_null($backendKey) || $backendKey === ''){
                $backendKey = $this->getConfiguredBackendKey();
            }
            $backendKey = $this->resolveBackendKey($backendKey);
        }

        switch($backendKey){
            case MstConsts::MAILBOX_BACKEND_PHP_IMAP:
                return MstFactory::createClassInstance('PhpImapMailboxAdapter');
            case MstConsts::MAILBOX_BACKEND_WEBKLEX:
                return MstFactory::createClassInstance('WebklexMailboxAdapter');
            default:
                return false;
        }
    }

    public function createAdapterForMailingList($mailingList, $backendKey=null){
        $resolvedBackendKey = $this->resolveBackendKeyForMailingList($mailingList, $backendKey);
        return $this->createAdapter($resolvedBackendKey, false);
    }
}
