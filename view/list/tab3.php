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
        <tr>
            <th scope="row"><label for="list_sender_method"><?php esc_html_e('Send through', 'wp-mailster'); ?></label></th>
            <td>
                <?php $fallback = !empty($options->use_cms_mailer) ? 'wordpress' : 'smtp';
                $method = $oauthProvider && $oauthSending ? 'mailbox' : $fallback; ?>
                <select id="list_sender_method" name="list_sender_method" data-fallback="<?php echo esc_attr($fallback); ?>"
                    data-saved-mode="<?php echo (int)$oauthSending; ?>" data-mailbox-label="<?php echo esc_attr__('Connected mailbox', 'wp-mailster'); ?>">
                    <?php if($oauthProvider){ ?><option value="mailbox" <?php selected($method, 'mailbox'); ?>><?php esc_html_e('Connected mailbox', 'wp-mailster'); ?></option><?php } ?>
                    <option value="wordpress" <?php selected($method, 'wordpress'); ?>><?php esc_html_e('WordPress mailer', 'wp-mailster'); ?></option>
                    <option value="smtp" <?php selected($method, 'smtp'); ?>><?php esc_html_e('Separate SMTP server', 'wp-mailster'); ?></option>
                </select>
                <p class="description oauth-sender-info"><?php esc_html_e('From address', 'wp-mailster'); ?> · <span id="oauth_from_address"
                    data-default="<?php echo esc_attr__('Connected mailbox', 'wp-mailster'); ?>"></span></p>
                <p class="description" id="oauth_from_override" data-global-list="<?php echo MstFactory::getConfig()->useMailingListAddressAsFromField() ? '1' : '0'; ?>">
                    <?php esc_html_e('Mailbox sending overrides the From email address selected under Sending behaviour. Replies follow the list’s Reply-To setting.', 'wp-mailster'); ?>
                </p>
                <?php if($oauthSending === MstConsts::OAUTH_SENDING_PENDING){ ?>
                    <p class="description oauth-sender-info"><?php esc_html_e('Complete authorization to switch from your previous sender.', 'wp-mailster'); ?></p>
                <?php }elseif($oauthSending === MstConsts::OAUTH_SENDING_ACTIVE && !$hasRefreshToken){ ?>
                    <p class="description oauth-sender-info"><?php esc_html_e('Reconnect in Mailbox settings to resume sending.', 'wp-mailster'); ?></p>
                <?php } ?>
                <p class="description oauth-sender-info"><a href="#mailbox_settings" class="mst-list-tab-link"><?php esc_html_e('Mailbox settings', 'wp-mailster'); ?></a></p>
                <p class="description oauth-sender-save-hint"><?php esc_html_e('Save the list to apply your sending choice.', 'wp-mailster'); ?></p>
            </td>
        </tr>
    </tbody>
    <tbody id="smtp_sender_fields"<?php if($method !== 'smtp'){ echo ' style="display:none"'; } ?>>
        <?php
		$this->mst_display_select_field( __("Server", 'wp-mailster'), 'server_out_id',
			$ServerOut->getSMTPServers(),
			(isset($options->server_out_id) ? $options->server_out_id : null), 
			null,
			false,
			 __("SMTP server", 'wp-mailster')
		);
		$this->mst_display_input_field( __("User/Login", 'wp-mailster'), 'mail_out_user', (isset($options->mail_out_user) ? $options->mail_out_user : null), null, false, false, __("User that is used to login to the mailbox. Often the email address or the email address without the domain part.", 'wp-mailster') );
		$passwordExtras = '<span id="mail_out_pw_msg" class="invalidCharMsg"></span>';
		if ($action === 'add') {
			$passwordExtras .= ' <button type="button" class="button button-small" id="use_mailbox_password" style="display:none">'
				. esc_html__('Use mailbox password', 'wp-mailster') . '</button>';
		}
		$this->mst_display_password_field( __("Password", 'wp-mailster'), 'mail_out_pw', (isset($options->mail_out_pw) ? $options->mail_out_pw : null), null, false, false, __("Email Password. Allowed special characters: @!$%&/~*#.:,_", 'wp-mailster'), $passwordExtras);
		
		?>
		<tr>
			<td colspan="2">
				<a href="#outbox_settings" id="show_settings_out"><?php _e("Show / edit server settings"); ?></a>
				<input type="hidden" name="out_edited" value="0" id="out_edited">
			</td>
		</tr>
		<tr id="outbox_settings" class="">
			<td colspan="2">
				<table>
					<?php
					$this->mst_display_hidden_field('server_name_out', $serverOutOptions->name);
					//$this->mst_display_input_field( __("Name", 'wp-mailster'), 'server_name_out', $serverOutOptions->name, null, false, false, __("A friendly name for your server. This will appear in the dropdown menus", 'wp-mailster') );
					$this->mst_display_input_field( __("Host/Server", 'wp-mailster'), 'server_host_out', $serverOutOptions->server_host, null, false, false, __("Domain/IP of the mail server", 'wp-mailster') );
					$this->mst_display_input_field( __("Port", 'wp-mailster'), 'server_port_out', $serverOutOptions->server_port, null, false, true, __("Port number of the mail service (depends on the protocol)", 'wp-mailster') );
					$this->mst_display_select_field( __("Secure setting", 'wp-mailster'), 'secure_protocol_out',
						array(
							"" => __("None", 'wp-mailster'),
							"ssl" => __("SSL", 'wp-mailster'),
							"tls" => __("STARTTLS", 'wp-mailster')
						),
						$serverOutOptions->secure_protocol,
						null,
						false,
						__("Security settings related to the communication between WP Mailster and the mail server", 'wp-mailster')
					);
					$this->mst_display_truefalse_field( __("Use secure authentication", 'wp-mailster'), 'secure_authentication_out', $serverOutOptions->secure_authentication, false, __("Secure authentication = send encrypted password, must be supported by the mail server", 'wp-mailster') );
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
    </tbody>
    <tbody>
        <tr class="form-field">
			<td colspan="2">
				<button type="button" class="button oauth-sender-test" style="display:none"><?php esc_html_e('Send test email to list admin', 'wp-mailster'); ?></button>
                <button type="button" class="button" id="outboxConnectionCheck2"><?php esc_html_e('Send test email to list admin', 'wp-mailster'); ?></button>
				<div id="progressIndicator2" style="display:inline; margin:5px; padding-right:20px;min-height:30px;width:30px;">&nbsp;</div>
			</td>
		</tr>
	</tbody>
</table>
