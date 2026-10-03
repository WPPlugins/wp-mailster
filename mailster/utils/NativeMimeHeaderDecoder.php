<?php
/**
 * @copyright (C) 2016 - 2026 Holger Brandt IT Solutions
 * @license GNU/GPL, see license.txt
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Not the droids
}

require_once dirname(__FILE__) . '/MimeHeaderDecoder.php';

class MstNativeMimeHeaderDecoder implements MstMimeHeaderDecoder
{
    public function getKey(){
        return 'native';
    }

    public function isAvailable(){
        return true;
    }

    public function getAvailabilityMessage(){
        return __('Native MIME header decoder is available', 'wp-mailster');
    }

    public function decodeHeaderToUtf8($str){
        $parts = $this->decodeHeaderParts($str);
        $decoded = '';

        for($i = 0; $i < count($parts); $i++){
            $part = $parts[$i];
            if($part->charset === 'default' || trim($part->charset) === ''){
                $decoded .= $part->text;
            } else {
                $decoded .= $this->convertToUtf8($part->charset, $part->text);
            }
        }

        return $decoded;
    }

    public function decodeHeaderParts($str){
        $str = (string)$str;
        if($str === ''){
            return array();
        }

        $pattern = '/=\?([^?]+)\?([bqBQ])\?([^?]*)\?=/';
        preg_match_all($pattern, $str, $matches, PREG_OFFSET_CAPTURE);

        if(!isset($matches[0]) || count($matches[0]) < 1){
            return array($this->createPart('default', $str));
        }

        $parts = array();
        $cursor = 0;
        $matchCount = count($matches[0]);

        for($i = 0; $i < $matchCount; $i++){
            $fullMatch = $matches[0][$i][0];
            $offset = $matches[0][$i][1];
            $gapText = substr($str, $cursor, $offset - $cursor);

            if($gapText !== ''){
                $prevWasEncodedWord = ($i > 0);
                $nextIsEncodedWord = true;
                if(!(trim($gapText) === '' && $prevWasEncodedWord && $nextIsEncodedWord)){
                    $this->appendDefaultPart($parts, $gapText);
                }
            }

            $charset = $matches[1][$i][0];
            $encoding = strtoupper($matches[2][$i][0]);
            $encodedText = $matches[3][$i][0];
            $decodedText = $this->decodeEncodedWord($encoding, $encodedText);
            $parts[] = $this->createPart($charset, $decodedText);

            $cursor = $offset + strlen($fullMatch);
        }

        if($cursor < strlen($str)){
            $this->appendDefaultPart($parts, substr($str, $cursor));
        }

        return $parts;
    }

    private function appendDefaultPart(&$parts, $text){
        if($text === ''){
            return;
        }

        if(count($parts) > 0){
            $lastIndex = count($parts) - 1;
            if($parts[$lastIndex]->charset === 'default'){
                $parts[$lastIndex]->text .= $text;
                return;
            }
        }

        $parts[] = $this->createPart('default', $text);
    }

    private function decodeEncodedWord($encoding, $encodedText){
        if($encoding === 'B'){
            $decoded = base64_decode($encodedText, true);
            return ($decoded !== false ? $decoded : $encodedText);
        }

        $encodedText = str_replace('_', ' ', $encodedText);
        return quoted_printable_decode($encodedText);
    }

    private function createPart($charset, $text){
        $part = new stdClass();
        $part->charset = (string)$charset;
        $part->text = (string)$text;
        return $part;
    }

    private function convertToUtf8($charset, $text){
        $charset = $this->normalizeCharset($charset);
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

    private function normalizeCharset($charset){
        $charset = trim((string)$charset);
        if($charset === ''){
            return $charset;
        }

        $languagePos = strpos($charset, '*');
        if($languagePos !== false){
            $charset = substr($charset, 0, $languagePos);
        }

        return $charset;
    }
}
