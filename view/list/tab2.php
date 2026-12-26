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
	<tbody id="inbox_server_home">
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
    $oauthSending = (int)($options->mail_out_oauth ?? 0);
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
    ?>
    </tbody>
    <tbody>
    <?php
    $this->mst_display_hidden_field('initial_server_inb_id', intval($options->server_inb_id));
    $this->mst_display_hidden_field('selected_inbox_oauth_provider', $selectedInboxOauthProvider);
    $this->mst_display_hidden_field('mail_in_auth_mode', $effectiveInboxAuthMode);
    $this->mst_display_hidden_field('mailbox_oauth_connected_email', $connectedEmail);
    $this->mst_display_hidden_field('mailbox_oauth_is_connected', ($hasRefreshToken ? '1' : '0'));
    ?>
    <tr id="mail_in_user_row"<?php if($showOauthConnectedMailbox){ echo ' style="display:none;"'; } ?>>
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
    <?php if($oauthProvider){
        $ready = $oauthProvider->isServerConfigured($serverInOptions);
        $saved = $lid && intval($options->server_inb_id) > 0;
        $providerLabel = $oauthProvider->getProviderLabel();
        $providerKey = $oauthProvider->getProviderKey();
        $pending = $oauthSending === MstConsts::OAUTH_SENDING_PENDING;
        $primary = !$hasRefreshToken || $lastError !== '' || $pending;
        if(!$hasRefreshToken){
            $connectLabel = sprintf(__('Connect %s mailbox', 'wp-mailster'), $providerLabel);
        }elseif($pending && $providerKey === MstConsts::OAUTH_PROVIDER_MICROSOFT){
            $connectLabel = __('Authorize sending with Microsoft', 'wp-mailster');
        }elseif($lastError !== ''){
            $connectLabel = sprintf(__('Reconnect %s mailbox', 'wp-mailster'), $providerLabel);
        }else{
            $connectLabel = sprintf(__('Change %s mailbox', 'wp-mailster'), $providerLabel);
        }
        $actionBase = admin_url('admin-post.php?action=wpmst_' . $providerKey . '_oauth_');
        $nonceBase = 'mst_' . $providerKey . '_oauth_';
        $listId = (int)$lid;
        $startUrl = wp_nonce_url($actionBase . 'start&lid=' . $listId, $nonceBase . 'start_' . $listId);
        $disconnectUrl = wp_nonce_url($actionBase . 'disconnect&lid=' . $listId, $nonceBase . 'disconnect_' . $listId);
        ?>
        <tr id="mailbox_oauth_status_row" data-ready="<?php echo $ready ? '1' : '0'; ?>">
            <td colspan="2">
                <div class="mst-mailbox-summary">
                    <span><?php echo esc_html($providerLabel); ?></span>
                    <?php if($hasRefreshToken && $connectedEmail !== ''){ ?>
                        <strong class="mst-mailbox-address"><?php echo esc_html($connectedEmail); ?></strong>
                    <?php } ?>
                    <p><?php if($oauthConnectionStatus === MstOAuthProvider::STATUS_CONNECTED){ ?><span aria-hidden="true">✓ </span><?php } echo esc_html($oauthConnectionStatusLabel); ?></p>
                    <?php if($lastError !== ''){ ?><p class="notice notice-warning inline"><?php echo esc_html($lastError); ?></p><?php } ?>
                    <div id="oauth_inbox_test_slot"></div>
                    <?php if($pending){ ?><p><?php esc_html_e('Complete mailbox authorization to switch sending. Until then, this list uses its previous sender.', 'wp-mailster'); ?></p><?php } ?>
                    <?php if($hasRefreshToken){ ?>
                        <p><?php if($oauthSending === MstConsts::OAUTH_SENDING_ACTIVE){ esc_html_e('Also used for sending.', 'wp-mailster'); } ?>
                            <a class="mst-list-tab-link" href="#sender_settings"><?php esc_html_e('Sender settings', 'wp-mailster'); ?></a></p>
                    <?php } ?>
                    <?php if(!$saved){ ?>
                        <p><?php esc_html_e('Save the mailing list before connecting the mailbox.', 'wp-mailster'); ?></p>
                    <?php }elseif(!$ready){ ?>
                        <p><?php esc_html_e('Add the OAuth client details in the server settings to connect this mailbox.', 'wp-mailster'); ?></p>
                    <?php }elseif($primary){ ?>
                        <a class="button button-primary wpmst-oauth-start" href="<?php echo esc_url($startUrl); ?>"><?php echo esc_html($connectLabel); ?></a>
                    <?php } ?>
                    <?php if($saved){ ?>
                        <details class="mst-mailbox-settings"<?php if(!$ready){ echo ' open'; } ?>>
                            <summary><?php esc_html_e('Connection settings', 'wp-mailster'); ?></summary>
                            <table class="form-table"><tbody id="oauth_server_slot"></tbody></table>
                            <?php if(current_user_can('manage_options')){ ?>
                                <p><a class="mst-oauth-edit-server" href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=mst_servers&subpage=edit&sid=' . (int)$options->server_inb_id), 'mst_edit_server')); ?>"><?php esc_html_e('Edit server settings', 'wp-mailster'); ?></a></p>
                            <?php } ?>
                            <?php if($ready && !$primary){ ?>
                                <a class="button wpmst-oauth-start" href="<?php echo esc_url($startUrl); ?>"><?php echo esc_html($connectLabel); ?></a>
                            <?php } ?>
                            <?php if($hasRefreshToken){ ?>
                                <a class="button wpmst-oauth-disconnect" href="<?php echo esc_url($disconnectUrl); ?>"><?php esc_html_e('Disconnect', 'wp-mailster'); ?></a>
                                <?php if($lastRefresh !== ''){ ?><p><?php esc_html_e('Last refresh', 'wp-mailster'); ?>: <?php echo esc_html($dateUtils->formatDateAsConfigured($lastRefresh)); ?></p><?php } ?>
                                <?php if($connectedEmail !== '' && strcasecmp((string)$options->list_mail, $connectedEmail) !== 0){ ?>
                                    <p class="description"><?php esc_html_e('The authorized mailbox address differs from the mailing list address.', 'wp-mailster'); ?></p>
                                <?php } ?>
                            <?php } ?>
                        </details>
                    <?php } ?>
                </div>
            </td>
        </tr>
    <?php } ?>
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
						"tls" => __("TLS", 'wp-mailster'),
						"starttls" => __("STARTTLS", 'wp-mailster')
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
		<td colspan="2" id="inbox_test_home">
            <div id="inbox_test_controls">
                <button type="button" class="button" id="inboxConnectionCheck2"><?php esc_html_e('Test connection', 'wp-mailster'); ?></button>
                <span id="progressIndicator1"></span>
                <details id="oauth_test_help" hidden>
                    <summary><?php esc_html_e('About this test', 'wp-mailster'); ?></summary>
                    <p class="description"><?php esc_html_e('This checks whether the authorized mailbox allows IMAP access.', 'wp-mailster'); ?></p>
                </details>
            </div>
		</td>
	</tr>
	</tbody>
</table>
