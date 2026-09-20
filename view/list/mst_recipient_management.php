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

global $wpdb;
$lid   = (isset($_GET['lid']) && $_GET['lid']!=''?intval($_GET['lid']):'');


include_once $this->WPMST_PLUGIN_DIR."/models/MailsterModelList.php";
include_once $this->WPMST_PLUGIN_DIR."/models/MailsterModelUser.php";
include_once $this->WPMST_PLUGIN_DIR."/models/MailsterModelGroup.php";

$list = null;
if($lid) {
	$list = new MailsterModelList($lid);
} else {
	$list = new MailsterModelList();
}
$User = new MailsterModelUser();
$Group = new MailsterModelGroup();

$all_members  =array();

//list members
$listUsers = $list->getAllListMembers();
if( ! empty( $listUsers ) ) {
	foreach ( $listUsers as $luval ) {
	    $all_members[] = array( $luval->user_id, $luval->is_core_user );
	}		
}

//list groups	
$listGroups = $list->getAllListGroups();
if( ! empty( $listGroups ) ) {
	foreach( $listGroups as $listGroup ) {
		$group_id = $listGroup->group_id;
		$group = new MailsterModelGroup($group_id);
		$groupUsers = $group->getAllUsers();
		foreach( $groupUsers as $groupUser ) {
			$all_members[] = array( $groupUser->user_id, $groupUser->is_core_user );
		}
	}
}

$digestModel = MstFactory::getModel('digest');
$recips = MstFactory::getRecipients();
$allRecipients = $recips->getRecipients($lid, true);
for($i=0, $n=count( $allRecipients ); $i < $n; $i++) {
    $tmpRecip = &$allRecipients[$i];
    if($tmpRecip->digest){
        $digestFreq = $tmpRecip->digest->digest_freq;
    }else{
        $digestFreq = 0; // no digest set
    }
    $tmpRecip->digestChoiceStr = $digestModel->getDigestStr($digestFreq);
}

$listData = $list->getData();
$listName = (!empty($listData) && isset($listData[0]->name)) ? $listData[0]->name : __("Mailing List", 'wp-mailster');
?>
<div class="mst_container">
	<div class="wrap">
		<h2><?php echo esc_html($listName . " - " . __("Mailing List Recipient Management", 'wp-mailster')); ?></h2>
		<?php echo (isset($message) && $message!=''?$message:'');?>
		<div id="tabs">
			<ul>
				<li><a href="#recipient_management"><?php _e("All Recipients", 'wp-mailster'); ?></a></li>
				<li><a href="#list_members"><?php _e("List Members", 'wp-mailster'); ?></a></li>
				<li><a href="#list_groups"><?php _e("List Groups", 'wp-mailster'); ?></a></li>
			</ul>
			
			<div id="recipient_management" class="mst_listing recipient_management">
				<?php require_once($this->WPMST_PLUGIN_DIR.'view/list/recipients-tab1.php'); ?>				
			</div>
			<div id="list_members">
				<?php require_once($this->WPMST_PLUGIN_DIR.'view/list/recipients-tab2.php'); ?>				
			</div>
			<div id="list_groups">
				<?php require_once($this->WPMST_PLUGIN_DIR.'view/list/recipients-tab3.php'); ?>				
			</div>
		</div>
		<a href="?page=mst_mailing_lists"><?php _e("back", 'wp-mailster'); ?></a>
	</div>
</div>
<script>
jQuery(document).ready(function($) {
	if ($.fn.tabs) {
		$( "#tabs" ).tabs();
	}
});
</script>
