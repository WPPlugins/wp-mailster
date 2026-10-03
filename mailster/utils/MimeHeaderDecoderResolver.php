<?php
/**
 * @copyright (C) 2016 - 2026 Holger Brandt IT Solutions
 * @license GNU/GPL, see license.txt
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Not the droids
}

class MstMimeHeaderDecoderResolver
{
    public function resolveBackendKey($backendKey = null){
        $mailboxBackendResolver = MstFactory::getMailboxBackendResolver();

        if(is_null($backendKey) || $backendKey === ''){
            return $mailboxBackendResolver->getResolvedBackendKey();
        }

        return $mailboxBackendResolver->resolveBackendKey($backendKey);
    }

    public function createDecoder($backendKey = null){
        $backendKey = $this->resolveBackendKey($backendKey);

        if($backendKey === MstConsts::MAILBOX_BACKEND_PHP_IMAP){
            $decoder = MstFactory::createClassInstance('PhpImapMimeHeaderDecoder');
            if($decoder->isAvailable()){
                return $decoder;
            }
        }

        return MstFactory::createClassInstance('NativeMimeHeaderDecoder');
    }
}
