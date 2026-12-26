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


if(!current_user_can('manage_options')){
    wp_die(__('You do not have sufficient permissions to import or export users.', 'wp-mailster'), '', array('response' => 403));
}

$mstUtils = MstFactory::getUtils();
if(isset($_POST['exportsource'])) {
    $exportSource = sanitize_text_field($_POST['exportsource']);
} else {
    $exportSource = 'list';
}
if(isset($_POST['sourcelist'])) {
    $sourcelist = intval($_POST['sourcelist']);
} else {
    $sourcelist = 0;
}
if(isset($_POST['sourcegroup'])) {
    $sourcegroup = intval($_POST['sourcegroup']);
} else {
    $sourcegroup = 0;
}
if(isset($_POST['delimiter'])) {
    $delimiter = sanitize_text_field($_POST['delimiter']);
} else {
    $delimiter = ";";
}
if(isset($_POST['dataorder'])) {
    $dataorder = sanitize_text_field($_POST['dataorder']);
} else {
    $dataorder = "name_del_email";
}

$groupsModel = MstFactory::getGroupModel();
$listsModel = MstFactory::getListsModel();
$groupUsersModel = MstFactory::getGroupUsersModel();

$groups = $groupsModel->getAllGroups();
$mailingLists = $listsModel->getData();


$log = MstFactory::getLogger();
$userModel = MstFactory::getUserModel();
$downloadLink = "";

//do the actual export
if(isset($_POST['task'])) {
    $nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( $_REQUEST['_wpnonce'] ) : '';
    if ( ! wp_verify_nonce( $nonce, 'mst_export_' . sanitize_text_field($_POST['task']) ) ) {
        die( 'Stop CSRF!' );
    }
    if(function_exists('random_int')){
        try {
            $randInt = random_int(0, 65535);
        } catch (Exception $e) {
            $randInt = rand(0, 65535);
        }
    }else{
        $randInt = rand(0, 65535);
    }

    $randomHex = str_pad(strtoupper(dechex($randInt)), 4, '0', STR_PAD_LEFT);
    $timestamp = date('YmdHis');
    $extension = '.csv';
    $filename= 'file';
    $recips = array();
    if($exportSource === 'group'){
        $filename = 'group'.$sourcegroup;
        $groupModel = MstFactory::getGroupUsersModel();
        $recips = $groupModel->getData($sourcegroup);
    }elseif($exportSource === 'list'){
        $filename = 'list'.$sourcelist;
        $recipUtils = MstFactory::getRecipients();
        $recips = $recipUtils->getRecipients($sourcelist);
    }

    $log->debug('export recips: '.print_r($recips, true));

    $orderedRecips = array();

    foreach($recips AS $recip){
        if(!property_exists($recip, 'notes')){
            $userObj = $userModel->getUserData($recip->user_id, $recip->is_core_user);
            $recip->notes = property_exists($userObj, 'description') ? $userObj->description : '';
        }
        $third = $recip->notes;
        if(strtolower($dataorder) == 'name_del_email'){
            $first = $recip->name;
            $second = $recip->email;
        }else{
            $first = $recip->email;
            $second = $recip->name;
        }
        $orderedRecips[] = array($first, $second, $third);
    }
    $secureFilename = sprintf('%s-%s-%s%s', $filename, $timestamp, $randomHex, $extension);

    $downloadLink = outputCSVFileDownload($orderedRecips, $secureFilename, $delimiter); //show it as a link!
}

function outputCSVLineToFile(&$vals, $key, $csvProps) {
    fputcsv($csvProps->filehandler, $vals, $csvProps->delimiter); // add parameters if you want
}

function outputCSVFileDownload($arr, $filename='file.csv', $delimiter=','){
    $url = plugin_dir_url( __FILE__);
    $outStream = fopen(plugin_dir_path(__FILE__).$filename, "w");
    $csvProps = new stdClass();
    $csvProps->filehandler = $outStream;
    $csvProps->delimiter = $delimiter;
    array_walk($arr, 'outputCSVLineToFile', $csvProps);
    fclose($outStream); //save to file
    return $url.$filename; //return file url
}
?>

<div class="mst_container">
	<div class="wrap">
		<h2><?php _e("Export users", 'wp-mailster'); ?></h2>
		<?php echo (isset($message) && $message!=''?$message:'');?>

		<div id="mst_list_members" class="mst_listing mst_list_members">
			<div class="wptl_container">
				<div class="wrap">
					<form enctype="multipart/form-data" method="post" name="adminForm" id="adminForm">
						<table class="adminform">
							<tr><th colspan="2"><?php _e( 'Export Options', 'wp-mailster' ); ?></th><th></th><th>&nbsp;</th></tr>
							<tr>
								<td width="100px" style="text-align:right;" colspan="2">
									<label for="delimiter" title="<?php _e( 'Character/letter separating name and email column', 'wp-mailster' );?>">
										<?php _e( 'Delimiter', 'wp-mailster' ); ?>:
									</label>
								</td>
								<td width="200px">
									<input class="inputbox" name="delimiter" value="<?php echo $delimiter; ?>" size="3" maxlength="5" id="delimiter" title="<?php _e( 'Character/letter separating name and email column', 'wp-mailster');?>"/>
								</td>
								<td>&nbsp;</td>
							</tr>
                            <!--
							<tr>
								<td width="100px" style="text-align:right;" colspan="2">
									<label for="dataorder" title="<?php _e( 'Order of the columns (name, email) in the CSV file', 'wp-mailster' );?>">
										<?php _e( 'Data order in CSV File', 'wp-mailster' ); ?>:
									</label>
								</td>
								<td width="200px">
									<input type="radio" name="dataorder" value="name_del_email" id="name_del_email" <?php if($dataorder == "name_del_email") echo 'checked="checked"'; ?> />
									<label for="name_del_email"><?php _e( 'Name [delimiter] Email', 'wp-mailster' ); ?></label>
								</td>
								<td>&nbsp;</td>
							</tr>
							<tr>
								<td width="100px" colspan="2">&nbsp;</td>
								<td width="200px">
									<input type="radio" name="dataorder" value="email_del_name" id="email_del_name" <?php if($dataorder == "email_del_name") echo 'checked="checked"'; ?> />
									<label for="email_del_name"><?php _e( 'Email [delimiter] Name', 'wp-mailster' ); ?></label>
								</td>
								<td>&nbsp;</td>
							</tr>
							-->
							<tr><th colspan="2"><?php _e( 'Export source', 'wp-mailster' ); ?></th><th></th><th>&nbsp;</th></tr>
							<tr>
								<td width="100px" style="text-align:right;" colspan="2">
									<label for="exportsource">
										<?php _e( 'Export users of', 'wp-mailster' ); ?>:
									</label>
								</td>
								<td width="200px">&nbsp;</td>
								<td>&nbsp;</td>
							</tr>
							<tr>
								<td width="100px" colspan="2">&nbsp;</td>
								<td width="200px">
									<input type="radio" name="exportsource" value="list" id="list"  <?php echo $exportSource == 'list' ? 'selected="selected"' : ''; ?>/>
									<?php _e( 'Mailing list', 'wp-mailster' ); ?>
								</td>
								<td width="200px" rowspan="3"><?php _e( 'Choose a mailing list', 'wp-mailster' ); ?><br/>
									<select id="sourcelist" name="sourcelist" style="width:180px" disabled="disabled">
										<?php
											for($i=0, $n=count( $mailingLists ); $i < $n; $i++) {
												$mailingList = &$mailingLists[$i];
												//autoselect the first list if no list is selected
												if($i==0) {
													if ( $sourcelist == 0 ) {
														$sourcelist = $mailingList->id;
													}
												}
												$selected = ($mailingList->id == $sourcelist ? 'selected="selected"' : '');
												?>
												<option value="<?php echo $mailingList->id; ?>" <?php echo $selected; ?>><?php echo $mailingList->name; ?></option>
												<?php
											}
										?>
									</select>
								</td>
								<td>&nbsp;</td>
							</tr>
							<tr><td width="100px" colspan="2">&nbsp;</td></tr>
							<tr><td width="100px" colspan="2">&nbsp;</td></tr>
							<tr><td width="100px" colspan="2">&nbsp;</td></tr>
							<tr>
								<td width="100px" colspan="2">&nbsp;</td>
								<td width="200px">
									<input type="radio" name="exportsource" value="group" id="group" <?php echo $exportSource == 'group' ? 'selected="selected"' : ''; ?> />
									<?php _e( 'Group', 'wp-mailster' ); ?>
								</td>
								<td width="200px" rowspan="3"><?php _e( 'Choose a group', 'wp-mailster' ); ?><br/>
									<select id="sourcegroup" name="sourcegroup" style="width:180px" disabled="disabled">
										<?php
											for($i=0, $n=count( $groups ); $i < $n; $i++) {
												$group = &$groups[$i];
												$selected = ($group->id == $sourcegroup ? 'selected="selected"' : '');
												?>
												<option value="<?php echo $group->id; ?>" <?php echo $selected; ?>><?php echo $group->name; ?></option>
												<?php
											}
										?>
									</select>
								</td>
								<td>&nbsp;</td>
							</tr>
							<tr><td colspan="2">&nbsp;</td></tr>
							<tr><td colspan="2">&nbsp;</td></tr>
							<tr><td colspan="2">&nbsp;</td></tr>
							<tr>
								<td colspan="3">&nbsp;</td>
								<td width="100px" style="text-align:right;">
									<input type="submit" name="submitbutton" value="<?php _e( 'Export now', 'wp-mailster' ); ?>" id="submitbutton" class="submitButton" />
								</td>
								<td>&nbsp;</td>
							</tr>
						</table>
                        <?php wp_nonce_field( 'mst_export_startexport' ); ?>
						<input type="hidden" name="task" value="startexport" />
					</form>
					<?php if ($downloadLink != "" ) { ?>
						<a href="<?php echo $downloadLink; ?>" target="_blank"><?php _e("Download exported file by clicking here", 'wp-mailster'); ?></a>
					<?php } ?>
				</div>
			</div>
		</div>
	</div>
</div>
<script type="text/javascript">
	var $j = jQuery.noConflict();
	var exportSource;
	$j(document).ready(
		function () {
			exportSource = '<?php echo $exportSource; ?>';
			if(exportSource == ''){
				exportSource = 'list';
			}
			if(exportSource == 'group'){
				$j('#group').attr('checked', 'checked');
			}else if(exportSource == 'list'){
				$j('#list').attr('checked', 'checked');
			}
			$j('input[name=exportsource]').change(function(){
				exportSource = $j('input[name=exportsource]:checked').val();
				toggleExportSource();
			});
			toggleExportSource();
		});

	function toggleExportSource(){
		if(exportSource == 'list'){
			$j('#sourcegroup').attr('disabled',  'disabled');
			$j('#sourcelist').removeAttr('disabled');
		}
		if(exportSource == 'group'){
			$j('#sourcelist').attr('disabled',  'disabled');
			$j('#sourcegroup').removeAttr('disabled');
		}
	}

	function submitbutton(task)
	{
		var form = document.adminForm;
		if (task == 'cancel') // check we aren't cancelling
		{	// no need to validate, we are cancelling
			submitform( task );
			return;
		}else{
			submitform( task );
		}
	}
</script>