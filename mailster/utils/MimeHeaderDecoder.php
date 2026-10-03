<?php
/**
 * @copyright (C) 2016 - 2026 Holger Brandt IT Solutions
 * @license GNU/GPL, see license.txt
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Not the droids
}

interface MstMimeHeaderDecoder
{
    public function getKey();

    public function isAvailable();

    public function getAvailabilityMessage();

    public function decodeHeaderToUtf8($str);

    public function decodeHeaderParts($str);
}
