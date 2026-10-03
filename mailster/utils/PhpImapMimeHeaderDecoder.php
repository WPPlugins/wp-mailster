<?php
/**
 * @copyright (C) 2016 - 2026 Holger Brandt IT Solutions
 * @license GNU/GPL, see license.txt
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Not the droids
}

require_once dirname(__FILE__) . '/MimeHeaderDecoder.php';

class MstPhpImapMimeHeaderDecoder implements MstMimeHeaderDecoder
{
    private $hasImapUtf8UppercaseBug = null;

    public function getKey(){
        return MstConsts::MAILBOX_BACKEND_PHP_IMAP;
    }

    public function isAvailable(){
        return (function_exists('imap_utf8') && function_exists('imap_mime_header_decode'));
    }

    public function getAvailabilityMessage(){
        if($this->isAvailable()){
            return __('PHP IMAP MIME header decoder is available', 'wp-mailster');
        }

        return __('PHP IMAP MIME header decoder is not available', 'wp-mailster');
    }

    public function decodeHeaderToUtf8($str){
        $str = (string)$str;
        if($str === ''){
            return '';
        }

        if(!$this->isAvailable()){
            return $str;
        }

        if($this->hasImapUtf8UppercaseBug()){
            $headerParts = $this->decodeHeaderParts($str);
            $ret = '';
            for($i = 0; $i < count($headerParts); $i++){
                $charset = $headerParts[$i]->charset;
                if($charset === 'default'){
                    $charset = 'ISO-8859-1';
                }
                $ret .= $this->convertToUtf8($charset, $headerParts[$i]->text);
            }
            return $ret;
        }

        $decoded = imap_utf8($str);
        return ($decoded !== false ? $decoded : $str);
    }

    public function decodeHeaderParts($str){
        $str = (string)$str;
        if($str === ''){
            return array();
        }

        if(!$this->isAvailable()){
            return array($this->createPart('default', $str));
        }

        $parts = imap_mime_header_decode($str);
        $normalizedParts = array();
        if(is_array($parts)){
            for($i = 0; $i < count($parts); $i++){
                $part = $parts[$i];
                $charset = (is_object($part) && property_exists($part, 'charset') ? $part->charset : 'default');
                $text = (is_object($part) && property_exists($part, 'text') ? $part->text : '');
                $normalizedParts[] = $this->createPart($charset, $text);
            }
        }

        if(count($normalizedParts) < 1){
            $normalizedParts[] = $this->createPart('default', $str);
        }

        return $normalizedParts;
    }

    private function hasImapUtf8UppercaseBug(){
        if($this->hasImapUtf8UppercaseBug !== null){
            return $this->hasImapUtf8UppercaseBug;
        }

        if(!$this->isAvailable()){
            $this->hasImapUtf8UppercaseBug = false;
            return $this->hasImapUtf8UppercaseBug;
        }

        $testStr = 'h';
        $res = imap_utf8($testStr);
        $this->hasImapUtf8UppercaseBug = ($res !== 'h');
        return $this->hasImapUtf8UppercaseBug;
    }

    private function createPart($charset, $text){
        $part = new stdClass();
        $part->charset = (string)$charset;
        $part->text = (string)$text;
        return $part;
    }

    private function convertToUtf8($charset, $text){
        $charset = trim((string)$charset);
        if($charset === '' || strtoupper($charset) === 'UTF-8'){
            return $text;
        }

        if(class_exists('UConverter')){
            return UConverter::transcode($text, 'UTF-8', $charset);
        }
        if(function_exists('mb_convert_encoding')){
            return mb_convert_encoding($text, 'UTF-8', $charset);
        }
        if(function_exists('iconv')){
            $converted = iconv($charset, 'UTF-8//TRANSLIT', $text);
            if($converted !== false){
                return $converted;
            }
            $converted = iconv($charset, 'UTF-8', $text);
            if($converted !== false){
                return $converted;
            }
        }

        return $text;
    }
}
