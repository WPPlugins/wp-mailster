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

interface MstMailboxAdapter
{
    public function getKey();

    public function getLabel();

    public function getLogPrefix();

    public function isAvailable();

    public function getAvailabilityMessage();

    public function open($mailingList);

    public function close();

    public function expunge();

    public function getErrors();

    public function getMessageCount();

    public function getInboxStatus();

    public function getMessageUid($nr);

    public function getHeaderInfo($nr, $fromLength, $subjectLength);

    public function getRawHeader($nr);

    public function getStructure($nr);

    public function clearFlag($sequence, $flag);

    public function setFlag($sequence, $flag);

    public function deleteMessage($nr);

    public function moveMessage($nr, $target);

    public function getBody($nr, $options=array());

    public function getBodyPart($nr, $partString, $options=array());
}
