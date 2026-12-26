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

/**
 * Mailing List Model
 *
 */
class MailsterModelServer extends MailsterModel
{
	var $_id = null;
	var $_data = null;

    private static function isPlaceholderServerRecord($serverData) {
        if(is_array($serverData)) {
            $serverData = (object)$serverData;
        }
        if(!is_object($serverData)) {
            return false;
        }

        $name = property_exists($serverData, 'name') ? trim((string)$serverData->name) : '';
        $oauthProvider = property_exists($serverData, 'oauth_provider') ? trim((string)$serverData->oauth_provider) : MstConsts::OAUTH_PROVIDER_NONE;
        $serverHost = property_exists($serverData, 'server_host') ? trim((string)$serverData->server_host) : '';
        $serverPort = property_exists($serverData, 'server_port') ? intval($serverData->server_port) : 0;

        return ($name === '' && $oauthProvider === MstConsts::OAUTH_PROVIDER_NONE && $serverHost === '' && $serverPort <= 0);
    }

    public static function getDisplayName($serverData) {
        if(is_array($serverData)) {
            $serverData = (object)$serverData;
        }
        if(!is_object($serverData)) {
            return "";
        }

        $name = property_exists($serverData, 'name') ? trim((string)$serverData->name) : '';
        if($name !== '') {
            return $name;
        }

        $serverType = property_exists($serverData, 'server_type') ? intval($serverData->server_type) : MstConsts::SERVER_TYPE_MAIL_INBOX;
        $oauthProvider = property_exists($serverData, 'oauth_provider') ? trim((string)$serverData->oauth_provider) : MstConsts::OAUTH_PROVIDER_NONE;
        $serverHost = property_exists($serverData, 'server_host') ? trim((string)$serverData->server_host) : '';
        $serverPort = property_exists($serverData, 'server_port') ? intval($serverData->server_port) : 0;
        $protocol = property_exists($serverData, 'protocol') ? strtoupper(trim((string)$serverData->protocol)) : '';

	        if($serverType === MstConsts::SERVER_TYPE_MAIL_INBOX) {
	            $provider = MstFactory::getOAuthProvider($oauthProvider);
	            if($provider) {
	                return $provider->getServerDisplayName();
	            }
            if($serverHost !== '' && $serverPort > 0 && $protocol !== '') {
                return $serverHost . ':' . $serverPort . ' ' . $protocol;
            }
            if($serverHost !== '' && $protocol !== '') {
                return $serverHost . ' ' . $protocol;
            }
            if($serverHost !== '') {
                return $serverHost;
            }
            return __("New inbox server", 'wp-mailster');
        }

        if($serverHost !== '' && $serverPort > 0) {
            return $serverHost . ':' . $serverPort . ' SMTP';
        }
        if($serverHost !== '') {
            return $serverHost . ' SMTP';
        }
        return __("New SMTP server", 'wp-mailster');
    }

	function __construct($id = null){			
		parent::__construct((int)$id);
	}

	function _initData()
	{
		if (empty($this->_data))
		{
			$item = new stdClass();
			
			$item->name				= "";
			$item->server_type		= 0;
            $item->oauth_provider   = MstConsts::OAUTH_PROVIDER_NONE;
            $item->oauth_client_id  = "";
            $item->oauth_client_secret = "";
            $item->oauth_auth_uri   = "";
            $item->oauth_token_uri  = "";
			$item->server_host		= "";
			$item->server_port		= 0;
			$item->secure_protocol	= "";
			$item->secure_authentication	= false;
			$item->protocol			= "";
			$item->connection_parameter		= "";
			$item->api_key1			= "";
			$item->api_key2			= "";
			$item->api_endpoint		= "";
			
			$this->_data = $item;
			return (boolean) $this->_data;
		}
		return true;
	}
	
	public function getInboxServers() {
		global $wpdb;
        $query = 'SELECT id, name, server_type, oauth_provider, server_host, server_port, protocol'
			. ' FROM ' . $this->getTable()
			. ' WHERE server_type = '.MstConsts::SERVER_TYPE_MAIL_INBOX;
		$results = $wpdb->get_results( $query );
		$items = array(0 => '----- ' . __("New Server", 'wp-mailster') . ' -----');
		foreach($results as $item) {
            if(self::isPlaceholderServerRecord($item)) {
                continue;
            }
			$items[$item->id] = self::getDisplayName($item);
		}
		return $items;
	}

    public function getPreferredInboxServerIdForNewMailingList() {
        global $wpdb;

        $query = 'SELECT s.id, s.name, s.server_type, s.oauth_provider, s.server_host, s.server_port, s.protocol, s.user_edited, COUNT(l.id) AS usage_count'
            . ' FROM ' . $this->getTable() . ' s'
            . ' LEFT JOIN ' . $wpdb->prefix . 'mailster_lists l ON (l.server_inb_id = s.id)'
            . ' WHERE s.server_type = ' . MstConsts::SERVER_TYPE_MAIL_INBOX
            . ' AND s.user_edited = 1'
            . ' GROUP BY s.id, s.name, s.server_type, s.oauth_provider, s.server_host, s.server_port, s.protocol, s.user_edited'
            . ' ORDER BY usage_count DESC, s.id ASC';
        $results = $wpdb->get_results($query);
        if(!$results){
            return 0;
        }

        foreach($results as $item) {
            if(self::isPlaceholderServerRecord($item)) {
                continue;
            }
            return intval($item->id);
        }

        return 0;
    }

    public function getServerForEmailDomain($domain, $side) {
        global $wpdb;
        $inbox = $side === 'in';
        $column = $inbox ? 'server_inb_id' : 'server_out_id';
        $type = $inbox ? MstConsts::SERVER_TYPE_MAIL_INBOX : MstConsts::SERVER_TYPE_SMTP;
        $usable = $inbox ? "(TRIM(s.server_host) <> '' OR TRIM(s.oauth_provider) <> '')" : "TRIM(s.server_host) <> ''";
        $sql = 'SELECT s.id, s.oauth_provider FROM ' . $wpdb->prefix . 'mailster_lists l'
            . ' JOIN ' . $this->getTable() . ' s ON s.id = l.' . $column
            . ' WHERE LOWER(TRIM(l.list_mail)) LIKE %s AND s.server_type = %d AND ' . $usable
            . ($inbox ? '' : ' AND l.use_cms_mailer = 0 AND l.mail_out_oauth <> ' . MstConsts::OAUTH_SENDING_ACTIVE)
            . ' GROUP BY s.id, s.oauth_provider ORDER BY COUNT(*) DESC, s.id ASC LIMIT 1';
        return $wpdb->get_row($wpdb->prepare($sql, '%@' . $wpdb->esc_like(strtolower($domain)), $type));
    }

    function getSMTPServers() {
        global $wpdb;
        $query = 'SELECT id, name, server_type, oauth_provider, server_host, server_port, protocol'
			. ' FROM ' . $this->getTable()
			. ' WHERE server_type = '.MstConsts::SERVER_TYPE_SMTP;
		$results = $wpdb->get_results( $query );
		$items = array(0 => '----- ' . __("New Server", 'wp-mailster') . ' -----');
		foreach($results as $item) {
            if(self::isPlaceholderServerRecord($item)) {
                continue;
            }
			$items[$item->id] = self::getDisplayName($item);
		}
		return $items;
    }

	public function getTable($type = 'mailster_servers', $prefix = '', $config = array()){
		global $wpdb;
		$table_name = $wpdb->prefix . "mailster_servers";
		return $table_name;
	}
	
	public function checkIfExists($server_host) {
		global $wpdb;
		$tablename = $this->getTable();
		$existinghost = $wpdb->get_var( $wpdb->prepare( 
			"SELECT 'server_host' FROM  $tablename WHERE 'server_host' = %s",
				$server_host
			)
		);

		return $existinghost;
	}

	//returns the lists that are using this server
	public function getLists() {
		$Lists = new MailsterModelList();
		return $Lists->getServerLists($this->_id);
	}

    /**
     * @param int $id Server ID
     * @return stdClass
     */
    function getServer($id){
		$this->setId($id);
		return $this->getData();
	}

	function &getData($id = null) {
		if ($this->_loadData())
		{

		}
		else  $this->_initData();

		return $this->_data;
	}

	function getProviderTypeSettings($providerType){
		global $wpdb;
		$query = 'SELECT *'
			.' FROM ' . $wpdb->prefix . 'mailster_servers'
			.' WHERE provider_type =\''.$providerType.'\'';
		return $wpdb->get_results( $query, ARRAY_A );
	}
}
