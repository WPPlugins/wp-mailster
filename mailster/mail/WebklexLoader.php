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

class MstWebklexLoader
{
    private $lastErrorMessage = '';

    public function getAutoloadPath(){
        return dirname(__FILE__) . '/../lib/webklex-php-imap/vendor/autoload.php';
    }

    public function isPhpVersionSupported(){
        return version_compare(PHP_VERSION, '7.4.0', '>=');
    }

    public function getMissingRequirements(){
        $missingRequirements = array();

        if(!$this->isPhpVersionSupported()){
            $missingRequirements[] = sprintf(__('requires PHP %s or newer', 'wp-mailster'), '7.4');
        }
        if(!extension_loaded('openssl')){
            $missingRequirements[] = 'ext-openssl';
        }
        if(!extension_loaded('mbstring')){
            $missingRequirements[] = 'ext-mbstring';
        }
        if(!extension_loaded('iconv')){
            $missingRequirements[] = 'ext-iconv';
        }
        if(!extension_loaded('fileinfo')){
            $missingRequirements[] = 'ext-fileinfo';
        }
        if(!function_exists('json_encode')){
            $missingRequirements[] = 'ext-json';
        }
        if(!file_exists($this->getAutoloadPath())){
            $missingRequirements[] = __('bundled Webklex autoloader missing', 'wp-mailster');
        }

        return $missingRequirements;
    }

    public function isAvailable(){
        return (count($this->getMissingRequirements()) === 0);
    }

    public function load(){
        $this->lastErrorMessage = '';

        $missingRequirements = $this->getMissingRequirements();
        if(count($missingRequirements) > 0){
            $this->lastErrorMessage = implode(', ', $missingRequirements);
            return false;
        }

        if(!class_exists('Webklex\\PHPIMAP\\ClientManager', false)){
            require_once $this->getAutoloadPath();
        }

        if(!class_exists('Webklex\\PHPIMAP\\ClientManager')){
            $this->lastErrorMessage = __('Webklex PHP-IMAP library could not be loaded', 'wp-mailster');
            return false;
        }

        return true;
    }

    public function getAvailabilityMessage(){
        if($this->lastErrorMessage !== ''){
            return $this->lastErrorMessage;
        }

        if($this->isAvailable()){
            return __('Bundled Webklex PHP-IMAP library is available', 'wp-mailster');
        }

        $missingRequirements = $this->getMissingRequirements();
        if(count($missingRequirements) > 0){
            return implode(', ', $missingRequirements);
        }

        return __('Bundled Webklex PHP-IMAP library is not available', 'wp-mailster');
    }

    public function getLastErrorMessage(){
        return $this->lastErrorMessage;
    }
}
