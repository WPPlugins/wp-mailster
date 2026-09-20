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
?>
<table class="form-table">
	<tbody>
	<?php
	    $selectedInboxOauthProvider = ($serverInOptions && property_exists($serverInOptions, 'oauth_provider') ? trim((string)$serverInOptions->oauth_provider) : MstConsts::OAUTH_PROVIDER_NONE);
	    $effectiveInboxAuthMode = ((isset($options->mail_in_auth_mode) && $options->mail_in_auth_mode !== '') ? $options->mail_in_auth_mode : MstConsts::MAIL_AUTH_MODE_PASSWORD);
	    $oauthProvider = MstFactory::getOAuthProvider($selectedInboxOauthProvider);
	    if($oauthProvider){
	        $effectiveInboxAuthMode = MstConsts::MAIL_AUTH_MODE_OAUTH2;
	    }
	    $dateUtils = MstFactory::getDateUtils();
    $oauthModeSelected = ($effectiveInboxAuthMode === MstConsts::MAIL_AUTH_MODE_OAUTH2);
    $connectedEmail = isset($options->mail_in_oauth_connected_email) ? trim((string)$options->mail_in_oauth_connected_email) : '';
    $hasRefreshToken = (isset($options->mail_in_oauth_refresh_token) && trim((string)$options->mail_in_oauth_refresh_token) !== '');
    $lastRefresh = isset($options->mail_in_oauth_last_refresh) ? trim((string)$options->mail_in_oauth_last_refresh) : '';
    $lastError = isset($options->mail_in_oauth_last_error) ? trim((string)$options->mail_in_oauth_last_error) : '';
    $showOauthConnectedMailbox = ($oauthModeSelected && $hasRefreshToken && $connectedEmail !== '');
	    $oauthConnectionStatus = $oauthProvider ? $oauthProvider->getConnectionStatus($options) : 'not_connected';
	    $oauthConnectionStatusLabel = $oauthProvider ? $oauthProvider->getConnectionStatusLabel($options) : __('Not connected', 'wp-mailster');
    $serverHostIn = $serverInOptions ? $serverInOptions->server_host : null;
    $serverPortIn = $serverInOptions ? $serverInOptions->server_port : null;
    $protocolIn = $serverInOptions ? $serverInOptions->protocol : null;
    $secureProtocolIn = $serverInOptions ? $serverInOptions->secure_protocol : null;
    $secureAuthenticationIn = $serverInOptions ? $serverInOptions->secure_authentication : null;
    $connectionParameterIn = $serverInOptions ? $serverInOptions->connection_parameter : null;
	    $showInlineInboxSettings = (!$oauthProvider);
    $openInboxSettings = ($showInlineInboxSettings && (intval($options->server_inb_id) === 0 || trim((string)$serverHostIn) === ''));
    $showMailboxAuthInputs = (intval($options->server_inb_id) > 0 || trim((string)$serverHostIn) !== '');
	$this->mst_display_select_field( __("Server", 'wp-mailster'), 'server_inb_id',
		$ServerIn->getInboxServers(),
		$options->server_inb_id,
		false,
		false,
		__("Inbox server", 'wp-mailster')
    );
    $this->mst_display_hidden_field('initial_server_inb_id', intval($options->server_inb_id));
    $this->mst_display_hidden_field('selected_inbox_oauth_provider', $selectedInboxOauthProvider);
    $this->mst_display_hidden_field('mail_in_auth_mode', $effectiveInboxAuthMode);
    $this->mst_display_hidden_field('mailbox_oauth_connected_email', $connectedEmail);
    $this->mst_display_hidden_field('mailbox_oauth_is_connected', ($hasRefreshToken ? '1' : '0'));
    ?>
	    <tr id="mail_in_auth_mode_hint"<?php if(!$oauthProvider || !$showMailboxAuthInputs){ echo ' style="display:none;"'; } ?>>
	        <td colspan="2">
	            <em><?php echo esc_html(sprintf(__("This inbox server uses %s OAuth 2.0. Password login is disabled for this mailing list.", 'wp-mailster'), $oauthProvider ? $oauthProvider->getProviderLabel() : __('OAuth', 'wp-mailster'))); ?></em>
	        </td>
	    </tr>
    <tr id="mail_in_user_row"<?php if($showOauthConnectedMailbox || !$showMailboxAuthInputs){ echo ' style="display:none;"'; } ?>>
        <th scope="row">
            <label for="mail_in_user"><?php _e("User/Login", 'wp-mailster'); ?> </label>
        </th>
        <td>
            <input type="text"
                   name="mail_in_user"
                   value="<?php echo esc_attr($options->mail_in_user); ?>"
                   title="<?php echo esc_attr__("User that is used to login to the mailbox. Often the email address or the email address without the domain part.", 'wp-mailster'); ?>"
                   class="regular-text"
                   id="mail_in_user">
            <span class="hTip" title="<?php echo esc_attr__("User that is used to login to the mailbox. Often the email address or the email address without the domain part.", 'wp-mailster'); ?>">
                <span class="dashicons dashicons-info"></span>
            </span>
        </td>
    </tr>
    <?php
    $this->mst_display_hidden_field('initial_mail_in_user', $options->mail_in_user);
    ?>
    <tr id="mailbox_oauth_connected_mailbox_row"<?php if(!$showOauthConnectedMailbox || !$showMailboxAuthInputs){ echo ' style="display:none;"'; } ?>>
        <th scope="row">
            <?php _e("Connected mailbox", 'wp-mailster'); ?>
        </th>
        <td>
	            <label><?php echo ($connectedEmail !== '' ? esc_html($connectedEmail) : esc_html(sprintf(__('Connected %s mailbox', 'wp-mailster'), $oauthProvider ? $oauthProvider->getProviderLabel() : __('OAuth', 'wp-mailster')))); ?></label>
	            <span class="hTip" title="<?php echo esc_attr(sprintf(__("This mailbox address comes from the completed %s OAuth connection. Use Change Mailbox only if you want to authorize a different mailbox.", 'wp-mailster'), $oauthProvider ? $oauthProvider->getProviderLabel() : __('OAuth', 'wp-mailster'))); ?>">
                <span class="dashicons dashicons-info"></span>
            </span>
        </td>
    </tr>
    <?php
	$this->mst_display_password_field( __("Password", 'wp-mailster'), 'mail_in_pw', $options->mail_in_pw, null, false, false, __("Email Password. Allowed special characters: @!$%&/~*#.:,_", 'wp-mailster'), '<span id="mail_in_pw_msg" class="invalidCharMsg"></span>');
	?>
	    <tr id="mailbox_oauth_save_first_hint" style="display:none;">
        <td colspan="2">
            <div class="notice notice-info inline">
	                <p><?php _e("Please save the mailing list first before connecting the OAuth mailbox, so WP Mailster can use the latest inbox server and login settings.", 'wp-mailster'); ?></p>
            </div>
        </td>
    </tr>
    <?php if($oauthModeSelected){ ?>
    <tr id="mailbox_oauth_status_row"<?php if(!$showMailboxAuthInputs){ echo ' style="display:none;"'; } ?>>
        <td colspan="2">
            <div style="padding:10px;border:1px solid #ccd0d4;background:#fff;">
	                <strong><?php echo esc_html(sprintf(__("%s OAuth 2.0", 'wp-mailster'), $oauthProvider ? $oauthProvider->getProviderLabel() : __('OAuth', 'wp-mailster'))); ?></strong><br/>
	                <?php
	                if(!$lid || intval($options->server_inb_id) < 1){
	                    echo esc_html(sprintf(__("Save the mailing list and choose an inbox server first, then connect the mailbox to %s.", 'wp-mailster'), $oauthProvider ? $oauthProvider->getProviderLabel() : __('OAuth', 'wp-mailster')));
	                }elseif(!$oauthProvider || !$oauthProvider->isServerConfigured($serverInOptions)){
	                    echo esc_html(sprintf(__("This inbox server is not configured for %s OAuth yet. Open / edit the server settings and add the OAuth client details first.", 'wp-mailster'), $oauthProvider ? $oauthProvider->getProviderLabel() : __('OAuth', 'wp-mailster')));
	                }else{
	                    $startAction = $oauthProvider->getProviderKey() === MstConsts::OAUTH_PROVIDER_MICROSOFT ? 'wpmst_microsoft_oauth_start' : 'wpmst_google_oauth_start';
	                    $disconnectAction = $oauthProvider->getProviderKey() === MstConsts::OAUTH_PROVIDER_MICROSOFT ? 'wpmst_microsoft_oauth_disconnect' : 'wpmst_google_oauth_disconnect';
	                    $startUrl = wp_nonce_url(admin_url('admin-post.php?action=' . $startAction . '&lid=' . intval($options->id)), 'mst_' . $oauthProvider->getProviderKey() . '_oauth_start_' . intval($options->id));
	                    $disconnectUrl = wp_nonce_url(admin_url('admin-post.php?action=' . $disconnectAction . '&lid=' . intval($options->id)), 'mst_' . $oauthProvider->getProviderKey() . '_oauth_disconnect_' . intval($options->id));

                    echo '<strong>' . esc_html__('Status', 'wp-mailster') . ':</strong> ';
                    echo esc_html($oauthConnectionStatusLabel);
                    if($connectedEmail !== ''){
                        echo ' - ' . esc_html($connectedEmail);
                    }
                    echo '<br/>';
	                    if($hasRefreshToken){
                            echo '<p class="description">' . esc_html__('OAuth authorization and IMAP access are separate. Use Test connection to verify mailbox access.', 'wp-mailster') . '</p>';
                        }
	                    if($oauthConnectionStatus === MstOAuthProvider::STATUS_RECONNECT_REQUIRED){
	                        echo '<strong style="color:#a00;">' . esc_html__('Reconnect required', 'wp-mailster') . ':</strong> ';
	                        echo esc_html(sprintf(__('WP Mailster can no longer refresh this %s mailbox in the background until it is reconnected.', 'wp-mailster'), $oauthProvider->getProviderLabel())) . '<br/>';
                    }
                    if($lastRefresh !== ''){
                        echo '<strong>' . esc_html__('Last refresh', 'wp-mailster') . ':</strong> ' . esc_html($dateUtils->formatDateAsConfigured($lastRefresh)) . '<br/>';
                    }
                    if($lastError !== ''){
                        echo '<strong>' . esc_html__('Last OAuth error', 'wp-mailster') . ':</strong> <span style="color:#a00;">' . esc_html($lastError) . '</span><br/>';
                    }
	                    if(!$hasRefreshToken){
	                        $oauthStartButtonLabel = sprintf(__('Connect %s Mailbox', 'wp-mailster'), $oauthProvider->getProviderLabel());
	                        $oauthStartButtonTitle = sprintf(__('Start %s OAuth authorization for this mailing list.', 'wp-mailster'), $oauthProvider->getProviderLabel());
	                    }elseif($oauthConnectionStatus !== MstOAuthProvider::STATUS_RECONNECT_REQUIRED){
	                        $oauthStartButtonLabel = sprintf(__('Change %s Mailbox', 'wp-mailster'), $oauthProvider->getProviderLabel());
	                        $oauthStartButtonTitle = sprintf(__('Authorize a different %s mailbox for this mailing list.', 'wp-mailster'), $oauthProvider->getProviderLabel());
	                    }else{
	                        $oauthStartButtonLabel = sprintf(__('Reconnect %s Mailbox', 'wp-mailster'), $oauthProvider->getProviderLabel());
	                        $oauthStartButtonTitle = sprintf(__('Run %s OAuth authorization again to repair or renew mailbox access.', 'wp-mailster'), $oauthProvider->getProviderLabel());
	                    }
	                    echo '<a class="button wpmst-oauth-start" title="' . esc_attr($oauthStartButtonTitle) . '" href="' . esc_url($startUrl) . '">' . esc_html($oauthStartButtonLabel) . '</a>';
	                    if($hasRefreshToken){
	                        echo '&nbsp;<a class="button" title="' . esc_attr__('Remove the stored OAuth tokens from this mailing list. WP Mailster will no longer be able to retrieve this mailbox until it is connected again.', 'wp-mailster') . '" href="' . esc_url($disconnectUrl) . '">' . esc_html__('Disconnect', 'wp-mailster') . '</a>';
	                    }
                }
                ?>
            </div>
        </td>
    </tr>
    <?php } ?>
	<?php
	?>
	<tr id="inbox_settings_toggle_row"<?php if(!$showInlineInboxSettings){ echo ' style="display:none;"'; } ?>>
		<td colspan="2">
			<a href="#inbox_settings" id="show_settings_inb"<?php if($openInboxSettings){ echo ' style="display:none;"'; } ?>><?php _e("Show / edit server settings", 'wp-mailster'); ?></a>
			<input type="hidden" name="inb_edited" value="0" id="inb_edited">
		</td>
	</tr>
	<tr id="inbox_settings" class=""<?php if($openInboxSettings){ echo ' style="display:table-row;"'; }else{ echo ' style="display:none;"'; } ?>>
		<td colspan="2">
			<table>
				<?php
				$this->mst_display_input_field( __("Host/Server", 'wp-mailster'), 'server_host_in', $serverHostIn, null, false, false, __("Domain/IP of the mail server", 'wp-mailster') );
				$this->mst_display_input_field( __("Port", 'wp-mailster'), 'server_port_in', $serverPortIn, null, false, true, __("Port number of the mail service (depends on the protocol)", 'wp-mailster') );
				$this->mst_display_select_field( __("Protocol", 'wp-mailster'), 'protocol_in',
					array(
						"pop3" => __("POP3", 'wp-mailster'),
						"imap" => __("IMAP", 'wp-mailster'),
						"nntp" => __("NNTP", 'wp-mailster')
					),
					$protocolIn,
					null,
					false,
					__("Protocol of the mail server", 'wp-mailster')
				);
				$this->mst_display_select_field( __("Secure setting", 'wp-mailster'), 'secure_protocol_in',
					array(
						"" => __("None", 'wp-mailster'),
						"ssl" => __("SSL", 'wp-mailster'),
						"tls" => __("TLS", 'wp-mailster')
					),
					$secureProtocolIn,
					null,
					false,
					__("Security settings related to the communication between WP Mailster and the mail server", 'wp-mailster')
				);
				$this->mst_display_truefalse_field( __("Use secure authentication", 'wp-mailster'), 'secure_authentication_in', $secureAuthenticationIn, false, __("Secure authentication = send encrypted password, must be supported by the mail server", 'wp-mailster') );
				$this->mst_display_input_field( __("Special Parameters", 'wp-mailster'), 'connection_parameter_in', $connectionParameterIn, null, false, false, __("Special Parameters (optional), not needed for all mail servers. For example when you use a server with a self signed certificate you have to use the parameter /novalidate-cert to deactivate the certificate check during the connection start.", 'wp-mailster') );
				?>
				<tr>
					<td colspan="2" >
						<a href="https://wpmailster.com/doc/mail-provider-settings?utm_source=wpmst&utm_medium=provider&utm_campaign=list-settings" target="_blank">
							<?php _e("Not sure which settings you need? Have a look at what other WP Mailster users have used!", 'wp-mailster'); ?>
						</a>
					</td>
				</tr>
			</table>
		</td>
	</tr>
	<tr class="form-field" id="inbox_connection_check_row"<?php if(!$showMailboxAuthInputs){ echo ' style="display:none;"'; } ?>>
		<td colspan="2">
			<a href="#" id="inboxConnectionCheck2">
				<span class="dashicons dashicons-update donotshowlink"></span><span class="donotshowlink">&nbsp;</span><?php _e("Test connection", 'wp-mailster'); ?>
				<div id="progressIndicator1" style="display:inline; margin:5px; padding-right:20px;min-height:30px;width:30px;"></div>
			</a>
		</td>
	</tr>
	</tbody>
</table>
