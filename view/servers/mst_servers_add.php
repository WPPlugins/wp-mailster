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

if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( __('You do not have sufficient permissions to manage mail servers.', 'wp-mailster'), '', array('response' => 403) );
}

require_once $this->WPMST_PLUGIN_DIR."/models/MailsterModelList.php";
include_once $this->WPMST_PLUGIN_DIR."/models/MailsterModelServer.php";

$sid   = (isset($_GET['sid']) && $_GET['sid']!=''?intval($_GET['sid']):'');

if ( ! $sid ) {
	if ( isset( $_POST['sid'] ) ) {
		$sid = intval($_POST['sid']);
	}
}

$title  = __("New Mail Server", 'wp-mailster');
$button = __('Add Mail Server', 'wp-mailster');
$action = 'add';
$message = "";
$options = array();

// add-server_

$Server = null;
if($sid) {
	$Server = new MailsterModelServer($sid);
} else {
	$Server = new MailsterModelServer();
	}
	$log = MstFactory::getLogger();
    $supportedOAuthProviderKeys = array(MstConsts::OAUTH_PROVIDER_GOOGLE, MstConsts::OAUTH_PROVIDER_MICROSOFT);

	if( isset( $_POST['server_action'] ) ) { //if form is submitted
	if ( isset( $_POST['add_server'] ) ) {
        $nonce = sanitize_text_field( $_REQUEST['_wpnonce'] );
        if ( ! wp_verify_nonce( $nonce, 'mst_add_server' ) ) {
            die( 'Stop CSRF!' );
        }
        $log->debug('mst_servers_add->add_server nonce: '.$nonce.' ok');
		if( $_POST['sid'] ) {
			$server_options['id'] = intval($_POST['sid']);
		}
		if( isset( $_POST['server_type'] ) ) {
			$server_options['server_type'] = intval($_POST['server_type']);
		} else {
			$server_options['server_type'] = "";
		}
		if( isset( $_POST['server_name'] ) ) {
			$server_options['name'] = sanitize_text_field($_POST['server_name']);
		} else {
			$server_options['name'] = "New server";
		}
		if( isset( $_POST['server_host'] ) ) {
			$server_options['server_host'] = sanitize_text_field($_POST['server_host']);
		} else {
			$server_options['server_host'] = "";
		}
		if( isset( $_POST['server_port'] ) ) {
			$server_options['server_port'] = intval($_POST['server_port']);
		} else {
			$server_options['server_port'] = "";
		}
		if( isset( $_POST['protocol'] ) ) {
			$server_options['protocol'] = sanitize_text_field($_POST['protocol']);
		} else {
			$server_options['protocol'] = "SMTP";
		}
		if( isset( $_POST['secure_protocol'] ) && $_POST['secure_protocol'] != 'none') {
			$server_options['secure_protocol'] = sanitize_text_field($_POST['secure_protocol']);
            if ($server_options['server_type'] === MstConsts::SERVER_TYPE_SMTP && $server_options['secure_protocol'] === 'starttls') {
                $server_options['secure_protocol'] = 'tls';
            }
		} else {
			$server_options['secure_protocol'] = "none";
		}
		if( isset( $_POST['secure_authentication'] ) ) {
			$server_options['secure_authentication'] = intval($_POST['secure_authentication']);
		} else {
			$server_options['secure_authentication'] = 0;
		}
		if( isset( $_POST['connection_parameter'] ) ) {
			$server_options['connection_parameter'] = sanitize_text_field($_POST['connection_parameter']);
		} else {
			$server_options['connection_parameter'] = "";
		}
			if( isset( $_POST['oauth_provider'] ) ) {
	            $oauthProvider = sanitize_text_field($_POST['oauth_provider']);
            if($server_options['server_type'] != MstConsts::SERVER_TYPE_MAIL_INBOX || !in_array($oauthProvider, $supportedOAuthProviderKeys)){
	                $oauthProvider = MstConsts::OAUTH_PROVIDER_NONE;
	            }
	            $server_options['oauth_provider'] = $oauthProvider;
        } else {
            $server_options['oauth_provider'] = MstConsts::OAUTH_PROVIDER_NONE;
        }
        if( isset( $_POST['oauth_client_id'] ) ) {
            $server_options['oauth_client_id'] = sanitize_text_field($_POST['oauth_client_id']);
        } else {
            $server_options['oauth_client_id'] = "";
        }
        if( isset( $_POST['oauth_client_secret'] ) ) {
            $server_options['oauth_client_secret'] = sanitize_text_field($_POST['oauth_client_secret']);
        } else {
            $server_options['oauth_client_secret'] = "";
        }
        if( isset( $_POST['oauth_auth_uri'] ) ) {
            $server_options['oauth_auth_uri'] = esc_url_raw($_POST['oauth_auth_uri']);
        } else {
            $server_options['oauth_auth_uri'] = "";
        }
        if( isset( $_POST['oauth_token_uri'] ) ) {
            $server_options['oauth_token_uri'] = esc_url_raw($_POST['oauth_token_uri']);
        } else {
            $server_options['oauth_token_uri'] = "";
        }
	        $oauthProviderInstance = MstFactory::getOAuthProvider($server_options['oauth_provider']);
	        if($oauthProviderInstance){
	            $server_options['server_host'] = $oauthProviderInstance->getDefaultInboxHost();
	            $server_options['server_port'] = $oauthProviderInstance->getDefaultInboxPort();
	            $server_options['protocol'] = $oauthProviderInstance->getDefaultInboxProtocol();
	            $server_options['secure_protocol'] = $oauthProviderInstance->getDefaultInboxSecureProtocol();
	            $server_options['secure_authentication'] = $oauthProviderInstance->getDefaultInboxSecureAuthentication();
	            $server_options['connection_parameter'] = $oauthProviderInstance->getDefaultInboxConnectionParameter();
	            $server_options['oauth_auth_uri'] = $oauthProviderInstance->getDefaultAuthorizationUri();
	            $server_options['oauth_token_uri'] = $oauthProviderInstance->getDefaultTokenUri();
	        } else {
            $server_options['oauth_client_id'] = '';
            $server_options['oauth_client_secret'] = '';
            $server_options['oauth_auth_uri'] = '';
            $server_options['oauth_token_uri'] = '';
        }
        if(trim((string)$server_options['name']) === ''){
	            if($server_options['server_type'] == MstConsts::SERVER_TYPE_MAIL_INBOX){
	                if($oauthProviderInstance){
	                    $server_options['name'] = $oauthProviderInstance->getServerDisplayName();
	                } elseif(trim((string)$server_options['server_host']) !== ''){
                    $server_options['name'] = $server_options['server_host'].' ('.strtoupper((string)$server_options['protocol']).')';
                } else {
                    $server_options['name'] = 'New inbox server';
                }
            } else {
                if(trim((string)$server_options['server_host']) !== ''){
                    $server_options['name'] = $server_options['server_host'].' (SMTP)';
                } else {
                    $server_options['name'] = 'New SMTP server';
                }
            }
        }
		$server_options['published'] = 1;
        $server_options['user_edited'] = 1; // if we save it here, it has to be edited by user
		$Server->saveData($server_options, sanitize_text_field($_POST['add_server']));
		$sid = $Server->getId();
	}
}	
$values = null;
if($sid) {
	$title = __("Edit Mail Server", 'wp-mailster');
	$button = __('Update Mail Server', 'wp-mailster');
	$action = 'edit'; 
}
$options = $Server->getFormData();
if( ! isset($options->id) ) {
	$options->id = "";
}
	$optionsOAuthProvider = isset($options->oauth_provider) ? MstFactory::getOAuthProvider($options->oauth_provider) : false;
	if($optionsOAuthProvider){
	    $options->server_host = $optionsOAuthProvider->getDefaultInboxHost();
	    $options->server_port = $optionsOAuthProvider->getDefaultInboxPort();
	    $options->protocol = $optionsOAuthProvider->getDefaultInboxProtocol();
	    $options->secure_protocol = $optionsOAuthProvider->getDefaultInboxSecureProtocol();
	    $options->secure_authentication = $optionsOAuthProvider->getDefaultInboxSecureAuthentication();
	    $options->connection_parameter = $optionsOAuthProvider->getDefaultInboxConnectionParameter();
	    if(trim((string)$options->oauth_auth_uri) === ''){
	        $options->oauth_auth_uri = $optionsOAuthProvider->getDefaultAuthorizationUri();
	    }
	    if(trim((string)$options->oauth_token_uri) === ''){
	        $options->oauth_token_uri = $optionsOAuthProvider->getDefaultTokenUri();
	    }
	}
	$googleOAuthCallbackUrl = admin_url('admin-post.php?action=wpmst_google_oauth_callback');
	$microsoftOAuthCallbackUrl = plugins_url('oauth/microsoft/callback.php', dirname(dirname(dirname(__FILE__))) . '/wp-mailster.php');
$serverAuthMethod = $sid ? ($optionsOAuthProvider ? 'oauth' : 'password') : '';
$serverAuthChoicePending = ($options->server_type == MstConsts::SERVER_TYPE_MAIL_INBOX && $serverAuthMethod === '');

?>
<div class="mst_container">
	<div class="wrap">
		<h2><?php echo $title; ?></h2>
		<?php echo (isset($message) && $message!=''?$message:'');?>
		<form action="" method="post" id="mst_server_form" class="<?php echo $serverAuthChoicePending ? 'mst-server-choice-pending' : ''; ?>">
			<?php wp_nonce_field( 'mst_add_server' ); ?>
			<table class="form-table">
				<tbody>
					<?php
					$this->mst_display_hidden_field("sid", $options->id);
					$serverTypes = array( MstConsts::SERVER_TYPE_MAIL_INBOX => __("Inbox Server", 'wp-mailster'), MstConsts::SERVER_TYPE_SMTP => __("SMTP Server", 'wp-mailster') ) ;
					$this->mst_display_select_field(__("Server Type", 'wp-mailster'), "server_type", $serverTypes, $options->server_type, null, false, null);
					?>
                    <tr id="server_auth_choice_row"<?php if($options->server_type == MstConsts::SERVER_TYPE_SMTP){ echo ' style="display:none;"'; } ?>>
                        <th scope="row"><?php _e('Authentication', 'wp-mailster'); ?></th>
                        <td>
                            <fieldset>
                                <legend class="screen-reader-text"><?php _e('Choose how this inbox server signs in', 'wp-mailster'); ?></legend>
                                <div class="mst-server-auth-choices">
                                    <label class="mst-server-auth-choice">
                                        <input type="radio" name="server_auth_method" value="password" <?php checked($serverAuthMethod, 'password'); ?>>
                                        <span><strong><?php _e('Username / Password', 'wp-mailster'); ?></strong>
                                        <span class="description"><?php _e('Enter your mail server connection settings. Mailbox credentials are set on each mailing list.', 'wp-mailster'); ?></span></span>
                                    </label>
                                    <label class="mst-server-auth-choice">
                                        <input type="radio" name="server_auth_method" value="oauth" <?php checked($serverAuthMethod, 'oauth'); ?>>
                                        <span><strong><?php _e('OAuth 2.0', 'wp-mailster'); ?></strong>
                                        <span class="description"><?php _e('Connect a Google or Microsoft mailbox using an OAuth app instead of a mailbox password.', 'wp-mailster'); ?></span></span>
                                    </label>
                                </div>
                            </fieldset>
                        </td>
                    </tr>
                    <?php
                    $this->mst_display_select_field(__('OAuth Provider', 'wp-mailster'), 'oauth_provider',
                        array(
                            MstConsts::OAUTH_PROVIDER_NONE => __('Choose a provider', 'wp-mailster'),
                            MstConsts::OAUTH_PROVIDER_GOOGLE => __('Google', 'wp-mailster'),
                            MstConsts::OAUTH_PROVIDER_MICROSOFT => __('Microsoft', 'wp-mailster')
                        ),
                        $options->oauth_provider, null, false,
                        __('Choose the provider that hosts your mailbox.', 'wp-mailster')
                    );
					$this->mst_display_hidden_field('server_name', $options->name);
					$this->mst_display_input_field( __("Host/Server", 'wp-mailster'), 'server_host', $options->server_host, null, false, false, __("Domain/IP of the mail server", 'wp-mailster') );
					$this->mst_display_input_field( __("Port", 'wp-mailster'), 'server_port', $options->server_port, null, false, true, __("Port number of the mail service (depends on the protocol)", 'wp-mailster') );
					$this->mst_display_select_field( __("Secure setting", 'wp-mailster'), 'secure_protocol',
						array(
							"" => __("None", 'wp-mailster'),
							"ssl" => __("SSL", 'wp-mailster'),
							"tls" => __("TLS", 'wp-mailster'),
							"starttls" => __("STARTTLS", 'wp-mailster')
						),
						$options->secure_protocol,
						null,
						false,
						__("Security settings related to the communication between WP Mailster and the mail server", 'wp-mailster')
					);
					$this->mst_display_truefalse_field( __("Use secure authentication", 'wp-mailster'), 'secure_authentication', $options->secure_authentication, false, __("Secure authentication = send encrypted password, must be supported by the mail server", 'wp-mailster') );
					// Render both methods so switching server type also works when editing SMTP servers.
						$this->mst_display_select_field( __("Protocol", 'wp-mailster'), 'protocol',
							array(
								"pop3" => __("POP3", 'wp-mailster'),
								"imap" => __("IMAP", 'wp-mailster'),
								"nntp" => __("NNTP", 'wp-mailster')
							),
							$options->protocol,
							null,
							false,
							__("Protocol of the mail server", 'wp-mailster')
						);
						$this->mst_display_input_field( __("Special Parameters", 'wp-mailster'), 'connection_parameter', $options->connection_parameter, null, false, false, __("Special Parameters (optional), not needed for all mail servers. For example when you use a server with a self signed certificate you have to use the parameter /novalidate-cert to deactivate the certificate check during the connection start.", 'wp-mailster') );
	                        $this->mst_display_input_field( __("OAuth Client ID", 'wp-mailster'), 'oauth_client_id', $options->oauth_client_id, null, false, false, __("Client ID from your OAuth application. Reused by all mailing lists referencing this inbox server.", 'wp-mailster') );
	                        $this->mst_display_password_field( __("OAuth Client Secret", 'wp-mailster'), 'oauth_client_secret', $options->oauth_client_secret, null, false, false, __("Client secret from your OAuth application.", 'wp-mailster') );
                        $this->mst_display_hidden_field('oauth_auth_uri', $options->oauth_auth_uri);
                        $this->mst_display_hidden_field('oauth_token_uri', $options->oauth_token_uri);
                        ?>
                        <tr id="oauth_provider_callback">
                            <th scope="row">
	                                <?php _e("OAuth Redirect URI", 'wp-mailster'); ?>
	                            </th>
	                            <td>
	                                <code class="oauth-provider-detail" data-provider="<?php echo esc_attr(MstConsts::OAUTH_PROVIDER_GOOGLE); ?>"><?php echo esc_html($googleOAuthCallbackUrl); ?></code>
	                                <code class="oauth-provider-detail" data-provider="<?php echo esc_attr(MstConsts::OAUTH_PROVIDER_MICROSOFT); ?>"><?php echo esc_html($microsoftOAuthCallbackUrl); ?></code>
	                                <span class="hTip" title="<?php echo esc_attr__("Use this as the authorized redirect URI in your OAuth web application.", 'wp-mailster'); ?>">
	                                    <span class="dashicons dashicons-info"></span>
	                                </span>
                            </td>
                        </tr>
                        <tr id="oauth_provider_hint">
                            <td colspan="2">
	                                <em class="oauth-provider-detail" data-provider="<?php echo esc_attr(MstConsts::OAUTH_PROVIDER_GOOGLE); ?>"><?php _e("When Google OAuth is selected, WP Mailster uses Gmail IMAP defaults automatically (`imap.gmail.com`, port `993`, SSL, protocol `IMAP`) and stores Google's standard OAuth endpoints in the background.", 'wp-mailster'); ?></em>
	                                <em class="oauth-provider-detail" data-provider="<?php echo esc_attr(MstConsts::OAUTH_PROVIDER_MICROSOFT); ?>"><?php _e("When Microsoft OAuth is selected, WP Mailster uses Microsoft IMAP defaults automatically (`outlook.office365.com`, port `993`, SSL, protocol `IMAP`) and stores Microsoft's standard OAuth endpoints in the background.", 'wp-mailster'); ?></em>
	                            </td>
	                        </tr>
	                        <tr id="oauth_provider_setup_hint">
	                            <td colspan="2">
	                                <div class="oauth-provider-detail" data-provider="<?php echo esc_attr(MstConsts::OAUTH_PROVIDER_GOOGLE); ?>">
	                                    <strong><?php _e("Google setup checklist", 'wp-mailster'); ?></strong>
	                                    <p><?php _e("Create an OAuth client of type Web application in Google Cloud, add the redirect URI shown above as an authorized redirect URI, and enable Gmail IMAP access for the connected mailbox.", 'wp-mailster'); ?></p>
	                                    <p><?php echo esc_html__("Required OAuth scope:", 'wp-mailster') . ' '; ?><code>https://mail.google.com/</code></p>
	                                    <p><?php _e("For personal test apps Google may show an unverified-app warning. A production app needs Google's verification process if it is used by users outside the configured test audience.", 'wp-mailster'); ?></p>
	                                </div>
	                                <div class="oauth-provider-detail" data-provider="<?php echo esc_attr(MstConsts::OAUTH_PROVIDER_MICROSOFT); ?>">
	                                    <strong><?php _e("Microsoft setup checklist", 'wp-mailster'); ?></strong>
	                                    <p><?php _e("Create an app registration in Microsoft Entra, add the redirect URI shown above for a Web platform, and configure delegated IMAP mailbox access.", 'wp-mailster'); ?></p>
	                                    <p><?php echo esc_html__("Required OAuth scope:", 'wp-mailster') . ' '; ?><code>https://outlook.office.com/IMAP.AccessAsUser.All</code> <code>offline_access</code></p>
	                                    <p><?php _e("For optional mailbox sending, add the delegated Exchange Online SMTP.Send permission and allow authenticated SMTP for the mailbox. Depending on the Microsoft 365 tenant, an administrator may need to grant consent before the mailbox can be connected.", 'wp-mailster'); ?></p>
	                                </div>
	                            </td>
	                        </tr>
					<tr id="server_settings_help">
						<td colspan="2" >
							<a href="https://wpmailster.com/doc/mail-provider-settings?utm_source=wpmst&utm_medium=provider&utm_campaign=list-settings" target="_blank">
								<?php _e("Not sure which settings you need? Have a look at what other WP Mailster users have used!", 'wp-mailster'); ?>
							</a>
						</td>
					</tr>
				</tbody>
			</table>
		    <input type="hidden" name="add_server" value="<?php echo $action; ?>" />
		    <input type="hidden" name="sid" value="<?php echo $sid; ?>" />
            <input type="submit" class="button-primary" name="server_action" value="<?php echo $button; ?>" <?php disabled($serverAuthChoicePending); ?>>
            <noscript><p><?php _e('Please enable JavaScript to choose the authentication method and configure this server.', 'wp-mailster'); ?></p></noscript>
        </form>

	<?php 
	$lists = $Server->getLists();		
	if ( $lists ) {
	?>
	<h4 id="mst-server-lists-heading"><?php _e("Server used for the following mailing lists", 'wp-mailster'); ?></h4>
	<table class="widefat striped mst-server-lists" aria-labelledby="mst-server-lists-heading">
		<thead>
		<tr>
			<th scope="col" class="mst-server-lists-number"><?php _e("Number", 'wp-mailster'); ?></th>
			<th scope="col" class="mst-server-lists-name"><?php _e("List Name", 'wp-mailster'); ?></th>
			<th scope="col"><?php _e("Inbox account", 'wp-mailster'); ?></th>
		</tr>
		</thead>
		<tbody>
		<?php
		$i = 1;
		foreach ( $lists as $list ) { 
			$edit_nonce = wp_create_nonce( 'mst_edit_list' );
		?>
		<tr>
			<td><?php echo $i; ?></td>
			<td>
				<a href="?page=mst_mailing_list_add&amp;list_action=edit&amp;lid=<?php echo $list->id; ?>&amp;_wpnonce=<?php echo $edit_nonce; ?>">
					<?php echo $list->name; ?>
				</a>
			</td>
			<td><?php echo esc_html($list->mail_in_user); ?></td>
		</tr>
			<?php 
			$i++;
		}
		?>
		</tbody>
	</table>
	<?php } else { ?>
	<p><?php echo $sid ? __("Not used in any lists.", 'wp-mailster') : ""; ?></p>
	<?php } ?>
	
	</div>
</div>
