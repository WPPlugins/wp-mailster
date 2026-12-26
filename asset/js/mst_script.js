//
// @copyright (C) 2016 - 2026 Holger Brandt IT Solutions
// @license GNU/GPL, see license.txt
// WP Mailster is free software; you can redistribute it and/or
// modify it under the terms of the GNU General Public License 2
// as published by the Free Software Foundation.
//
// WP Mailster is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with WP Mailster; if not, write to the Free Software
// Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA
// or see http://www.gnu.org/licenses/.
//

jQuery(document).ready(function() {
		function updateServerAddEditFormVisibility() {
			var serverType = jQuery("#server_type").val();
			var oauthProvider = jQuery("#oauth_provider").val();
			var isInboxServer = (String(serverType) === '0');
			var isOauthProvider = (oauthProvider === 'google' || oauthProvider === 'microsoft');
			var isServerAddEditPage = jQuery("#server_type").length && jQuery("#oauth_provider").length;

		if(isServerAddEditPage) {
			var $authChoices = jQuery('input[name="server_auth_method"]');
			var authMethod = $authChoices.filter(':checked').val();
			var showOauth = isInboxServer && authMethod === 'oauth';
			var showPassword = !isInboxServer || authMethod === 'password';
			var hasProvider = showOauth && isOauthProvider;
			jQuery('#mst_server_form').toggleClass('mst-server-choice-pending', isInboxServer && !authMethod);
			jQuery('#server_auth_choice_row').toggle(isInboxServer);
			$authChoices.prop('disabled', !isInboxServer).prop('required', isInboxServer);
			jQuery('#oauth_provider').prop('disabled', !showOauth).prop('required', showOauth);
			jQuery('#protocol, #connection_parameter').prop('disabled', !isInboxServer);
			jQuery('#mst_server_form input[name="server_action"]').prop('disabled', isInboxServer && (!authMethod || (showOauth && !isOauthProvider)));
			jQuery('#server_settings_help').toggle(showPassword);
			var $protocolRow = jQuery("#protocol").closest("tr");
			var $paramsRow = jQuery("#connection_parameter").closest("tr");
			var $oauthProviderRow = jQuery("#oauth_provider").closest("tr");
			var $oauthClientIdRow = jQuery("#oauth_client_id").closest("tr");
			var $oauthClientSecretRow = jQuery("#oauth_client_secret").closest("tr");
			var $oauthCallbackRow = jQuery("#oauth_provider_callback");
			var $oauthHintRow = jQuery("#oauth_provider_hint");
			var $oauthSetupHintRow = jQuery("#oauth_provider_setup_hint");
			var $hostRow = jQuery("#server_host").closest("tr");
			var $portRow = jQuery("#server_port").closest("tr");
			var $secureProtocolRow = jQuery("#secure_protocol").closest("tr");
			var $secureAuthRow = jQuery('input[name="secure_authentication"]').first().closest("tr");

			$protocolRow.toggle(isInboxServer && showPassword);
			$paramsRow.toggle(isInboxServer && showPassword);
			$oauthProviderRow.toggle(showOauth);
			$oauthClientIdRow.toggle(hasProvider);
			$oauthClientSecretRow.toggle(hasProvider);
			$oauthCallbackRow.toggle(hasProvider);
			$oauthHintRow.toggle(hasProvider);
			$oauthSetupHintRow.toggle(hasProvider);
			jQuery(".oauth-provider-detail").hide();
			if(hasProvider){
				jQuery(".oauth-provider-detail[data-provider='" + oauthProvider + "']").show();
			}

			$hostRow.toggle(showPassword);
			$portRow.toggle(showPassword);
			$secureProtocolRow.toggle(showPassword);
			$secureAuthRow.toggle(showPassword);
			// OAuth connection defaults are applied on save; keep manual inputs intact when switching methods.
		} else if(!jQuery("#server_type").length) {
			return;
		} else if(isInboxServer) {
			jQuery("#inbox_settings").addClass("mst_open_setting").css("display", "table-row");
		} else {
			jQuery("#inbox_settings").removeClass("mst_open_setting").css("display", "none");
		}
	}

	var $senderMethod = jQuery('#list_sender_method');
	var wantsMailbox = $senderMethod.val() === 'mailbox';

	function updateMailingListInboxAuthVisibility() {
		if(!jQuery('#mail_in_auth_mode').length){ return; }
		var oauth = isSelectedInboxOauthServer();
		var canTest = canTestInboxConnection();
		var savedServer = jQuery('#server_inb_id').val() === jQuery('#initial_server_inb_id').val();
		var connected = oauth && savedServer && jQuery('#mailbox_oauth_is_connected').val() === '1';
		jQuery('#mail_in_auth_mode').val(oauth ? 'oauth2' : 'password');
		jQuery('#mail_in_pw').closest('tr').toggle(!oauth);
		jQuery('#mail_in_user_row').toggle(!connected);
		jQuery('#mailbox_oauth_status_row').toggle(oauth && savedServer);

		var $serverRow = jQuery('#server_inb_id').closest('tr');
		var $serverHome = jQuery(connected ? '#oauth_server_slot' : '#inbox_server_home');
		if ($serverHome.length && !$serverRow.parent().is($serverHome)) {
			$serverRow.appendTo($serverHome);
		}
		var $controls = jQuery('#inbox_test_controls');
		var $testHome = jQuery(connected ? '#oauth_inbox_test_slot' : '#inbox_test_home');
		if (!$controls.parent().is($testHome)) { $controls.appendTo($testHome); }
		jQuery('#inbox_connection_check_row').toggle(canTest && !oauth);
		$controls.toggle(!oauth || (connected && jQuery('#mailbox_oauth_status_row').attr('data-ready') === '1'));
		jQuery('#oauth_test_help').prop('hidden', !connected);

		updateMailboxSender(oauth, connected);
		updateMailboxOauthSaveFirstHint();
	}

	function updateMailboxSender(oauth, connected) {
		var previousMethod = $senderMethod.val();
		var $option = $senderMethod.find('option[value="mailbox"]');
		var address = connected ? jQuery('#mailbox_oauth_connected_email').val() : '';
		if (oauth) {
			if (!$option.length) { $option = jQuery('<option value="mailbox">').prependTo($senderMethod); }
			$option.text($senderMethod.attr('data-mailbox-label') + (address ? ' · ' + address : ''));
		} else { $option.remove(); }
		var linked = wantsMailbox && oauth;
		$senderMethod.val(linked ? 'mailbox' : $senderMethod.attr('data-fallback'));
		var smtp = $senderMethod.val() === 'smtp';
		jQuery('#smtp_sender_fields').toggle(smtp).find(':input').prop('disabled', !smtp);
		var savedMode = Number($senderMethod.attr('data-saved-mode'));
		jQuery('#oauth_from_address').text(address || jQuery('#oauth_from_address').data('default'));
		var fromMode = jQuery('#mail_from_mode').val();
		var $override = jQuery('#oauth_from_override');
		var listAsFrom = fromMode === '2' || (fromMode === '0' && $override.attr('data-global-list') === '1');
		$override.toggle(linked && (!listAsFrom || (address && address.toLowerCase() !== String(jQuery('#list_mail').val()).trim().toLowerCase())));
		jQuery('.oauth-sender-info').toggle(linked);
		jQuery('.oauth-sender-save-hint').toggle(linked && hasUnsavedMailboxOauthChanges());
		jQuery('.oauth-sender-test').toggle(linked && connected && savedMode === 2 && !hasUnsavedMailboxOauthChanges());
		jQuery('#outboxConnectionCheck2').toggle(!linked);
		if (previousMethod !== $senderMethod.val()) { $senderMethod.trigger('mst-sender-method-changed'); }
	}

	jQuery('#mail_from_mode, #list_mail').on('change', updateMailingListInboxAuthVisibility);
	$senderMethod.on('change', function () {
		wantsMailbox = this.value === 'mailbox';
		if (!wantsMailbox) { $senderMethod.attr('data-fallback', this.value); }
		updateMailingListInboxAuthVisibility();
	});
	jQuery('.mst-list-tab-link').on('click', function(e){
		e.preventDefault();
		var $tab = jQuery('#tabs > ul a[href="' + this.hash + '"]');
		$tab.trigger('click').trigger('focus');
	});

	function canTestInboxConnection() {
		if(!jQuery("#server_inb_id").length){
			return true;
		}

		if(String(jQuery("#server_inb_id").val() || '') !== '0'){
			return true;
		}

		return (jQuery.trim(String(jQuery("#server_host_in").val() || '')) !== '');
	}

	function shouldAutoOpenInboxSettings() {
		if(!jQuery("#inbox_settings").length || !jQuery("#server_inb_id").length){
			return false;
		}

		if(isSelectedInboxOauthServer()){
			return false;
		}

		if(String(jQuery("#server_inb_id").val() || '') === '0'){
			return true;
		}

		return (jQuery.trim(String(jQuery("#server_host_in").val() || '')) === '');
	}

		function isSelectedInboxOauthServer() {
			var selectedProvider = String(jQuery("#selected_inbox_oauth_provider").val() || '');
			return (selectedProvider === 'google' || selectedProvider === 'microsoft');
		}

	function applyInboxSettingsVisibility(shouldOpen) {
		if(!jQuery("#inbox_settings").length){
			return;
		}

		if(isSelectedInboxOauthServer()){
			jQuery("#inbox_settings").hide();
			jQuery("#inbox_settings").removeClass("mst_open_setting");
			jQuery("#inbox_settings_toggle_row").hide();
			return;
		}

		jQuery("#inbox_settings_toggle_row").show();

		if(shouldOpen){
			jQuery("#inbox_settings").css("display", "table-row");
			jQuery("#inbox_settings").addClass("mst_open_setting");
			jQuery("#show_settings_inb").hide();
		}else{
			jQuery("#inbox_settings").hide();
			jQuery("#inbox_settings").removeClass("mst_open_setting");
			jQuery("#show_settings_inb").show();
		}
	}

	function hasUnsavedMailboxOauthChanges() {
		if(!jQuery("#server_inb_id").length){
			return false;
		}

			var selectedInboxOauthProvider = jQuery("#selected_inbox_oauth_provider").val();
			if(selectedInboxOauthProvider !== 'google' && selectedInboxOauthProvider !== 'microsoft'){
				return false;
			}

		var initialServerId = String(jQuery("#initial_server_inb_id").val() || '');
		var currentServerId = String(jQuery("#server_inb_id").val() || '');
		var initialUser = String(jQuery("#initial_mail_in_user").val() || '');
		var currentUser = String(jQuery("#mail_in_user").val() || '');
		var inboxEdited = String(jQuery("#inb_edited").val() || '0');

		return (initialServerId !== currentServerId) || (initialUser !== currentUser) || (inboxEdited !== '0') || (wantsMailbox !== (Number($senderMethod.attr('data-saved-mode')) > 0));
	}

	function updateMailboxOauthSaveFirstHint() {
		if(!jQuery("#mailbox_oauth_save_first_hint").length){
			return;
		}

		jQuery("#mailbox_oauth_save_first_hint").toggle(hasUnsavedMailboxOauthChanges());
	}

	var servernamed = true;
	if( !jQuery("#server_name_in").val() ||  !jQuery("#server_name_out").val() ||  !jQuery("#server_name").val()) {
		servernamed = false;
	}
	applyInboxSettingsVisibility(shouldAutoOpenInboxSettings());

	if( jQuery("#server_out_id").val() == 0 ) {
		jQuery("#outbox_settings").css('display', 'table-row');
		jQuery("#outbox_settings").addClass("mst_open_setting");
	}

	jQuery("#server_host_in").on('input change', function() {
		if( !servernamed ) {
			server_name = jQuery(this).val() + " (" + jQuery("#protocol_in").val() + ")";
			jQuery("#server_name_in").val(server_name);
		}
		updateMailingListInboxAuthVisibility();
		updateMailboxOauthSaveFirstHint();
	});

	jQuery("#protocol_in").change(function() {
		if( !servernamed ) {
			server_name = jQuery("#server_host_in").val() + " (" + jQuery(this).val() + ")";
			jQuery("#server_name_in").val(server_name);
		}
		updateMailingListInboxAuthVisibility();
		updateMailboxOauthSaveFirstHint();
	});

	jQuery("#server_host_out").change(function() {
		if( !servernamed ) {
			server_name = jQuery(this).val() + " (SMTP)";
			jQuery("#server_name_out").val(server_name);
		}
	});

	jQuery("#server_host").change(function() {
		if( !servernamed ) {
			var type = " (SMTP)";
			if( jQuery("#server_type").val() == 0 ) { //inbox
				type = " (" + jQuery("#protocol").val() + ")";
			}
			server_name = jQuery(this).val() + type;
			jQuery("#server_name").val(server_name);
		}
	});


	jQuery("#protocol").change(function() {
		if( !servernamed ) {
			server_name = jQuery("#server_host").val() + " (" + jQuery(this).val() + ")";
			jQuery("#server_name").val(server_name);
		}
	});

	/*  */

	//mailing list tools
	jQuery(".mst_container").on('click','#getInboxStatus', function(e) {
		e.preventDefault();
		var listid = jQuery("#lid").val();
		var data2send = '{ "task": "getInboxStatus", "listId": "' + listid + '" }';
		jQuery('#getInboxStatusProgressIndicator').removeClass('mtrActivityIndicator').addClass('mtrActivityIndicator');
		var data = {
			'action': 'getInboxStatus',
			'_wpnonce': mailster_js_lang.list_tools_nonce,
			'mtrAjaxData': data2send     // We pass php values differently!
		};
	    jQuery.post(ajaxurl, data, function(response) {
			jQuery('#getInboxStatusProgressIndicator').removeClass('mtrActivityIndicator');
			if(response){
				jQuery('#tool_info_display').html(response.mailboxStatusText);
			}else{
				alert("Could not complete ajax request");
			}
		}, 'json');
	});

	jQuery(".mst_container").on('click','#removeFirstMailLink', function(e){
		e.preventDefault();
		var listid = jQuery("#lid").val();
		var data2send = '{ "task": "removeFirstMailFromMailbox", "listId": "' + listid + '"}';
		jQuery('#removeFirstMailLinkProgressIndicator').removeClass('mtrActivityIndicator').addClass('mtrActivityIndicator');	
	   	var data = {
			'action': 'removeFirstMailFromMailbox',
			'_wpnonce': mailster_js_lang.list_tools_nonce,
			'mtrAjaxData': data2send     // We pass php values differently!
		};
	    jQuery.post(ajaxurl, data, function(response) {
			jQuery('#removeFirstMailLinkProgressIndicator').removeClass('mtrActivityIndicator');
			if(response){
				if(response.res == 'true'){
					if(response.nr_removed == 0){
						alert(mailster_js_lang.no_email_deleted);
					}else{
						alert(mailster_js_lang.deleted_first_email);
					}
				}else{
					alert(mailster_js_lang.no_email_deleted);
				}
			}else{
				alert("Could not complete ajax request");
			}
		}, 'json');
	});

	jQuery(".mst_container").on('click','#removeAllMailsLink', function(e){
		e.preventDefault();
		var listid = jQuery("#lid").val();
		var data2send = '{ "task": "removeAllMailsFromMailbox", "listId": "' + listid + '"}';
		jQuery('#removeAllMailsLinkProgressIndicator').removeClass('mtrActivityIndicator').addClass('mtrActivityIndicator');	
	    var data = {
			'action': 'removeAllMailsFromMailbox',
			'_wpnonce': mailster_js_lang.list_tools_nonce,
			'mtrAjaxData': data2send     // We pass php values differently!
		};
	    jQuery.post(ajaxurl, data, function(response){
			jQuery('#removeAllMailsLinkProgressIndicator').removeClass('mtrActivityIndicator');
			if(response){
				if(response.res == 'true'){
					if(response.nr_removed == 0){
						alert(mailster_js_lang.no_email_deleted);
					}else{
						alert(mailster_js_lang.deleted_all_emails);
					}
				}else{
					alert(mailster_js_lang.no_emails_deleted);
				}
			}else{
				alert("Could not complete ajax request");
			}
		});
	});

	jQuery(".mst_container").on('click','#removeAllMailsInSendQueue', function(e){
		var listid = jQuery("#lid").val();
		var data2send = '{ "task": "removeAllMailsInSendQueue", "listId": "' + listid + '"}';
		jQuery('#removeAllMailsInSendQueueProgressIndicator').removeClass('mtrActivityIndicator').addClass('mtrActivityIndicator');	
		var data = {
			'action': 'removeAllMailsInSendQueue',
			'_wpnonce': mailster_js_lang.list_tools_nonce,
			'mtrAjaxData': data2send     // We pass php values differently!
		};
	    jQuery.post(ajaxurl, data, function(response){
			jQuery('#removeAllMailsInSendQueueProgressIndicator').removeClass('mtrActivityIndicator');
			if(response){
				if(response.res == 'true'){
					alert('Removed all emails in the send queue');	
				}else{
					alert('No emails removed from send queue');
				}
			}else{
				alert("Could not complete ajax request");
			}
		});
	});

	jQuery(".mst_container").on('click','#unlockMailingList', function(e){
		var listid = jQuery("#lid").val();
		var data2send = '{ "task": "unlockMailingList", "listId":  "' + listid + '"}';
		jQuery('#unlockMailingListProgressIndicator').removeClass('mtrActivityIndicator').addClass('mtrActivityIndicator');	
	    var data = {
			'action': 'unlockMailingList',
			'_wpnonce': mailster_js_lang.list_tools_nonce,
			'mtrAjaxData': data2send     // We pass php values differently!
		};
	    jQuery.post(ajaxurl, data, function(response){
			jQuery('#unlockMailingListProgressIndicator').removeClass('mtrActivityIndicator');
	    	if(response){
				if(response.res == 'true'){
					alert('Unlocked mailing list');
				}else{
					alert('Mailing list NOT unlocked');
				}
	        } else {
	         	alert("Could not complete ajax request");
	        }
		});
	});


	jQuery("#deleteLog").click( function(e){
		jQuery('#deleteLog').removeClass('mtrActivityIndicator').addClass('mtrActivityIndicator');
	    var data = {
			'action': 'wpmst_deleteLogFile',
			'_wpnonce': mailster_js_lang.list_tools_nonce
		};
	    jQuery.post(ajaxurl, data, function(resultData){
	    	if(resultData){
				alert(resultData);
				jQuery('#deleteLog').removeClass('mtrActivityIndicator');
	        } else {
	         	alert("Could not complete ajax request");
	        }
		});
	});

	//tabs
	var activeTabIndex = 0;
	if(jQuery("#tabs").length){
		var activeTabSelector = '';
		if(window.location.hash){
			activeTabSelector = window.location.hash;
		}else if(typeof URLSearchParams !== 'undefined'){
			var urlParams = new URLSearchParams(window.location.search);
			if(urlParams.has('active_tab')){
				activeTabSelector = '#' + urlParams.get('active_tab');
				}else if(urlParams.has('oauth_google_status') || urlParams.has('oauth_microsoft_status')){
					activeTabSelector = '#mailbox_settings';
				}
		}
		if(activeTabSelector === '' && jQuery("#active_tab").length && jQuery("#active_tab").val() !== ''){
			activeTabSelector = '#' + jQuery("#active_tab").val();
		}

		if(activeTabSelector !== ''){
			var $activeTabLink = jQuery('#tabs > ul a[href="' + activeTabSelector + '"]');
			if($activeTabLink.length){
				activeTabIndex = $activeTabLink.parent().index();
			}
		}
	}
	if(jQuery.fn.tabs) {
		jQuery( "#tabs" ).tabs({
			active: activeTabIndex,
			activate: function(event, ui) {
				if(jQuery("#active_tab").length && ui && ui.newPanel && ui.newPanel.attr('id')){
					jQuery("#active_tab").val(ui.newPanel.attr('id'));
				}
			}
		});
	}

	if(jQuery("#tabs").length && jQuery("#active_tab").length){
		var initialActivePanel = jQuery("#tabs").find(".ui-tabs-panel").eq(activeTabIndex);
		if(initialActivePanel.length && initialActivePanel.attr('id')){
			jQuery("#active_tab").val(initialActivePanel.attr('id'));
		}
	}

	jQuery('.mst-recipient-toggle').on('click', function(){
		var panel = document.getElementById(this.getAttribute('aria-controls'));
		var expand = this.getAttribute('aria-expanded') === 'false';
		jQuery(this).siblings('.mst-recipient-toggle').attr('aria-expanded', 'false');
		this.setAttribute('aria-expanded', String(expand));
		panel.textContent = expand ? this.title : '';
		panel.hidden = !expand;
	});

	//list test inbox connection
	jQuery('#inboxConnectionCheck2').click(function(e){
		e.preventDefault();
		var list_id = jQuery('#lid').val();
		var in_server = jQuery('#server_inb_id').val();
		var in_auth_mode = jQuery('#mail_in_auth_mode').val();
		var in_user = jQuery('#mail_in_user').val();
		var in_pw = jQuery('#mail_in_pw').val();
		var in_host = jQuery('#server_host_in').val();
		var in_port = jQuery('#server_port_in').val();
		var in_secure = jQuery('#secure_protocol_in').val();
		var in_sec_auth = jQuery('input:radio[name=secure_authentication_in]:checked').val();
		var in_protocol = jQuery('#protocol_in').val();
		var in_params = jQuery('#connection_parameter_in').val();
		var data2send = JSON.stringify({
			task: 'inboxConnCheck',
			list_id: list_id,
			in_server: in_server,
			in_auth_mode: in_auth_mode,
			in_user: in_user,
			in_pw: in_pw,
			in_host: in_host,
			in_port: in_port,
			in_secure: in_secure,
			in_sec_auth: in_sec_auth,
			in_protocol: in_protocol,
			in_params: in_params
		});
		
		jQuery('#progressIndicator1').addClass('mtrActivityIndicator');
		var data = {
			'action': 'conncheck',
			'_wpnonce': mailster_js_lang.list_tools_nonce,
			'task': 'inboxConnCheck',
			'mtrAjaxData': data2send     // We pass php values differently!
			};
			// We can also pass the url value separately from ajaxurl for front end AJAX implementations
			jQuery.post(ajaxurl, data, function(response) {
				var resultObject = response;
				if(typeof response === 'string'){
				try{
					resultObject = JSON.parse(response);
				}catch(err){
					jQuery('#progressIndicator1').removeClass('mtrActivityIndicator');
					alert('Connection check returned an unexpected response. Please inspect the debug log.');
					return;
				}
			}
			jQuery('#progressIndicator1').removeClass('mtrActivityIndicator');
			if(resultObject && typeof resultObject.checkresult !== 'undefined'){
	    		alert(resultObject.checkresult);
			}else{
				alert('Connection check returned no result.');
			}
		}).fail(function(){
			jQuery('#progressIndicator1').removeClass('mtrActivityIndicator');
			alert('Could not complete ajax request');
		});
	});
    var $senderTestButtons = jQuery('.oauth-sender-test, #outboxConnectionCheck2');
    $senderTestButtons.on('click', function () {
        var $admin = jQuery('#admin_mail');
        var adminEmail = String($admin.val() || '').trim();
        if (!adminEmail) {
            alert(mailster_js_lang.senderTestMissingAdmin);
            jQuery('#tabs a[href="#mst_general"]').trigger('click');
            $admin.trigger('focus');
            return;
        }

        var connectedMailbox = jQuery(this).hasClass('oauth-sender-test');
        if (connectedMailbox && adminEmail !== $admin.prop('defaultValue').trim()) {
            alert(mailster_js_lang.senderTestSaveAdmin);
            return;
        }
        var task = connectedMailbox ? 'oauthSenderCheck' : 'outboxConnCheck';
        var settings = connectedMailbox ? {listId: jQuery('#lid').val()} : {
            task: task,
            admin_email: adminEmail,
            list_name: jQuery('#name').val(),
            use_cms_mailer: Number($senderMethod.val() === 'wordpress'),
            out_server: jQuery('#server_out_id').val(),
            out_email: jQuery('#list_mail').val(),
            out_user: jQuery('#mail_out_user').val(),
            out_pw: jQuery('#mail_out_pw').val(),
            out_host: jQuery('#server_host_out').val(),
            out_port: jQuery('#server_port_out').val(),
            out_secure: jQuery('#secure_protocol_out').val(),
            out_sec_auth: jQuery('input[name="secure_authentication_out"]:checked').val()
        };

        $senderTestButtons.prop('disabled', true);
        jQuery('#progressIndicator2').addClass('mtrActivityIndicator');
        jQuery.post(ajaxurl, {
            action: 'conncheck',
            _wpnonce: mailster_js_lang.list_tools_nonce,
            task: task,
            mtrAjaxData: JSON.stringify(settings)
        }, function (result) {
            alert(result && result.checkresult ? result.checkresult : mailster_js_lang.senderTestFailed);
        }, 'json').fail(function () {
            alert(mailster_js_lang.senderTestFailed);
        }).always(function () {
            $senderTestButtons.prop('disabled', false);
            jQuery('#progressIndicator2').removeClass('mtrActivityIndicator');
        });
    });

	var $useMailboxPassword = jQuery('#use_mailbox_password');
	function canUseMailboxPassword() {
		return jQuery('#server_inb_id').val() === '0' && jQuery('#mail_in_auth_mode').val() === 'password'
			&& $senderMethod.val() === 'smtp' && jQuery('#server_out_id').val() === '0'
			&& jQuery('#mail_in_pw').val() !== '' && jQuery('#mail_out_pw').val() === '';
	}

	function updateMailboxPasswordButton() {
		if ($useMailboxPassword.length) {
			$useMailboxPassword.toggle(canUseMailboxPassword());
		}
	}

	if ($useMailboxPassword.length) {
		jQuery('#mail_in_pw, #mail_out_pw').on('input change focus', updateMailboxPasswordButton);
		$senderMethod.on('change', updateMailboxPasswordButton);
		jQuery('#tabs').on('tabsactivate', updateMailboxPasswordButton);
		$useMailboxPassword.on('click', function () {
			// Autofill can change either field without an input event.
			if (canUseMailboxPassword()) {
				jQuery('#mail_out_pw').val(jQuery('#mail_in_pw').val()).trigger('input').trigger('focus');
			} else {
				updateMailboxPasswordButton();
			}
		});
		updateMailboxPasswordButton();
	}

	// Each direction owns its selection, pending requests and auto-filled values.
	function setupListServer(side) {
		var inbox = side === 'in';
		var $select = jQuery(inbox ? '#server_inb_id' : '#server_out_id');
		if (!$select.length) {
			return;
		}
		var $email = jQuery('#list_mail');
		var $login = jQuery('#mail_' + side + '_user');
		var $host = jQuery('#server_host_' + side);
		var $port = jQuery('#server_port_' + side);
		var $secure = jQuery('#secure_protocol_' + side);
		var $auth = jQuery('input[name="secure_authentication_' + side + '"]');
		var $name = jQuery('#server_name_' + side);
		var $edited = jQuery(inbox ? '#inb_edited' : '#out_edited');
		var $status = jQuery('<p class="description" role="status"></p>').appendTo($select.closest('td'));
		var initialId = $select.val();
		var newList = jQuery('input[name="add_list"]').val() === 'add';
		var manualChoice = false;
		var manualDetails = false;
		var autoSelected = false;
		var autoFilled = false;
		var autoLogin = null;
		var manualLogin = false;
		var lastEmail;
		var timer;
		var suggestion;
		var details;
		var messages = mailster_js_lang.discovery;
		var $connectionRows = inbox ? jQuery('#inbox_settings, #inbox_settings_toggle_row')
			: jQuery('#outbox_settings').add(jQuery('#show_settings_out').closest('tr'));
		var $cancel = jQuery('<button type="button" class="button button-small mst-discovery-cancel" hidden>').text(messages.cancel).insertAfter($status);
		var cancelTimer;
		var sequence = 0;
		$cancel.on('click', function () {
			cancelLookup();
			$status.text(messages.cancelled);
			$select.trigger('focus');
		});

		function refreshPanel(open) {
			if (inbox) {
				updateMailingListInboxAuthVisibility();
				updateMailboxOauthSaveFirstHint();
				applyInboxSettingsVisibility(open);
			} else {
				jQuery('#outbox_settings').css('display', open ? 'table-row' : 'none').toggleClass('mst_open_setting', open);
				jQuery('#show_settings_out').toggle(!open);
			}
			updateMailboxPasswordButton();
		}

		function clearFields() {
			$host.add($port).add($name).val('');
			$secure.val('');
			$auth.filter('[value="0"]').prop('checked', true);
			if (inbox) {
				jQuery('#selected_inbox_oauth_provider, #connection_parameter_in').val('');
				jQuery('#protocol_in').val('imap');
			}
		}

		function clearAutoLogin() {
			if (autoLogin !== null && $login.val() === autoLogin) {
				$login.val('');
			}
			autoLogin = null;
		}

		function selectServer(id) {
			if (details) {
				details.abort();
			}
			$select.val(id);
			$edited.val(0);
			clearAutoLogin();
			clearFields();
			refreshPanel(id === '0');
			if (id === '0') {
				return;
			}
			jQuery(inbox ? '#show_settings_inb' : '#show_settings_out').hide();
			details = jQuery.ajax({
				url: ajaxurl, type: 'POST', dataType: 'json', timeout: 15000,
				data: { action: 'wpmst_get_server_data', _wpnonce: mailster_js_lang.list_tools_nonce, server_id: id }
			}).done(function (server) {
				if ($select.val() !== id || manualDetails) {
					return;
				}
				if (!server || !server.id) {
					$status.text(messages.loadFailed);
					return;
				}
				$name.val(server.name);
				$host.val(server.server_host);
				$port.val(server.server_port);
				$secure.val(server.secure_protocol || '');
				$auth.filter('[value="' + (Number(server.secure_authentication) ? 1 : 0) + '"]').prop('checked', true);
				if (inbox) {
					jQuery('#protocol_in').val(server.protocol);
					jQuery('#connection_parameter_in').val(server.connection_parameter);
					jQuery('#selected_inbox_oauth_provider').val(server.oauth_provider || '');
				}
				refreshPanel(inbox && shouldAutoOpenInboxSettings());
			}).fail(function (_, reason) {
				if (reason !== 'abort') {
					$status.text(messages.loadFailed);
				}
			});
		}

		function clearProgress() {
			clearTimeout(cancelTimer);
			$connectionRows.removeClass('mst-discovery-pending');
			$cancel.prop('hidden', true);
		}

		function cancelLookup() {
			clearTimeout(timer);
			sequence++;
			clearProgress();
			if (suggestion) {
				suggestion.abort();
				suggestion = null;
			}
			$status.empty();
		}

		function scheduleLookup(immediate) {
			cancelLookup();
			if (!inbox && $senderMethod.val() === 'mailbox') { return; }
			var address = $email.val().trim();
			var check = document.createElement('input');
			check.type = 'email';
			check.value = address;
			var preferSaved = newList && !manualChoice;
			var useCms = !inbox && $senderMethod.val() === 'wordpress';
			var discover = !useCms && $select.val() === '0' && (newList || manualChoice);
			if (!address || !check.validity.valid || !/@[^@]+\.[^@.]+$/.test(address) || manualDetails
				|| (!preferSaved && !discover)) {
				return;
			}
			var lookup = sequence;
			$connectionRows.toggleClass('mst-discovery-pending', discover);
			$status.text(messages.looking);
			timer = setTimeout(function () {
				if (discover) {
					cancelTimer = setTimeout(function () { $cancel.prop('hidden', false); }, 10000);
				}
				suggestion = jQuery.ajax({
					url: ajaxurl, type: 'POST', dataType: 'json', timeout: 35000,
					data: { action: 'wpmst_suggest_list_server', _wpnonce: mailster_js_lang.list_tools_nonce,
						email: address, side: side, prefer_saved: Number(preferSaved), discover: Number(discover) }
				}).done(function (response) {
					if (lookup !== sequence || address !== $email.val().trim() || manualDetails) {
						return;
					}
					if (!response || !response.success) {
						$status.text(messages.failed);
						return;
					}
					var data = response.data || {};
					if (data.id && preferSaved && $select.find('option[value="' + Number(data.id) + '"]').length) {
						autoSelected = true;
						if ($select.val() !== String(data.id)) {
							selectServer(String(data.id));
						}
						$status.text(data.message);
						return;
					}
					var settings = data.settings;
					if (!settings || !discover || $select.val() !== '0') {
						$status.text(discover ? messages.missing : '');
						return;
					}
					if (settings.needsOAuth) {
						$status.text(inbox ? messages.oauthInbox : messages.oauthSmtp);
						return;
					}
					autoFilled = true;
					if (inbox) {
						jQuery('#protocol_in').val(settings.protocol);
					}
					$port.val(settings.port);
					$secure.val(settings.secure);
					$auth.filter('[value="' + settings.auth + '"]').prop('checked', true);
					if (!manualLogin && !$login.val() && settings.username) {
						autoLogin = settings.username;
						$login.val(autoLogin);
					}
					$host.val(settings.host).trigger('change');
					refreshPanel(true);
					$status.text(settings.verified ? messages.verified : messages.unverified);
				}).fail(function (_, reason) {
					if (lookup === sequence && reason !== 'abort') { $status.text(messages.failed); }
				}).always(function () {
					if (lookup === sequence) {
						suggestion = null;
						clearProgress();
					}
				});
			}, immediate === true ? 0 : 550);
		}

		$select.on('change', function () {
			manualChoice = true;
			manualDetails = autoSelected = autoFilled = false;
			selectServer($select.val());
			scheduleLookup($select.val() === '0');
		});
		var $fields = $host.add($port).add($secure).add($auth);
		if (inbox) {
			$fields = $fields.add('#protocol_in, #connection_parameter_in');
		}
		$fields.on('input change', function (e) {
			if (e.originalEvent) {
				manualDetails = true;
				autoFilled = autoSelected = false;
				cancelLookup();
			}
		});
		jQuery(inbox ? '#show_settings_inb' : '#show_settings_out').on('click', function () {
			if ($select.val() !== '0') {
				manualChoice = true;
				autoSelected = false;
				cancelLookup();
			}
		});
		$login.on('input', function () {
			manualLogin = true;
			autoLogin = null;
		});
		$email.on('input change', function () {
			var address = $email.val().trim();
			if (address === lastEmail) {
				return;
			}
			lastEmail = address;
			clearAutoLogin();
			if (autoSelected && $select.val() !== initialId) {
				selectServer(initialId);
			} else if (autoFilled) {
				clearFields();
				refreshPanel(true);
			}
			autoSelected = autoFilled = false;
			scheduleLookup();
		});
		if (!inbox) {
			$senderMethod.on('change mst-sender-method-changed', scheduleLookup);
		}
		lastEmail = $email.val().trim();
		scheduleLookup();
	}
	setupListServer('in');
	setupListServer('out');

	//show hide server settings in server tab in edit list page
	jQuery("#show_settings_inb").click( function(e){
		e.preventDefault();
		jQuery("#inb_edited").val(1);
		updateMailboxOauthSaveFirstHint();
		if(jQuery("#inbox_settings").hasClass("mst_open_setting")) {
			jQuery("#inbox_settings").removeClass("mst_open_setting");
			jQuery("#inbox_settings").hide();
		}else{
			jQuery("#inbox_settings").addClass("mst_open_setting");
			jQuery("#inbox_settings").css("display", "table-row");
		}
	});
	//show hide server settings in server tab in edit list page
	jQuery("#show_settings_out").click( function(e){
		e.preventDefault();
		jQuery("#out_edited").val(1);
		if(jQuery("#outbox_settings").hasClass("mst_open_setting")) {
			jQuery("#outbox_settings").removeClass("mst_open_setting");
			jQuery("#outbox_settings").hide();
		}else{
			jQuery("#outbox_settings").addClass("mst_open_setting");
			jQuery("#outbox_settings").css('display', 'table-row');
		}
	});

	//show hide server settings in server add-edit page
	jQuery("#server_type").on('change', function() {
		updateServerAddEditFormVisibility();
	});

	jQuery("#oauth_provider").on('change', function() {
		updateServerAddEditFormVisibility();
	});
	jQuery('input[name="server_auth_method"]').on('change', function() {
		updateServerAddEditFormVisibility();
	});

	updateServerAddEditFormVisibility();

	updateMailingListInboxAuthVisibility();
	updateMailboxOauthSaveFirstHint();

	jQuery("#mail_in_user").on('input change', function() {
		updateMailboxOauthSaveFirstHint();
	});

	jQuery("#server_port_in, #secure_protocol_in, input[name='secure_authentication_in'], #connection_parameter_in").on('input change', function() {
		updateMailingListInboxAuthVisibility();
		updateMailboxOauthSaveFirstHint();
	});

	var listEdited = false;
	jQuery('#server_inb_id').closest('form').on('input change', ':input', function (e) {
		if (e.originalEvent) { listEdited = true; }
	});
	jQuery('.wpmst-oauth-start, .wpmst-oauth-disconnect, .mst-oauth-edit-server').on('click', function (e) {
		if (jQuery(this).hasClass('wpmst-oauth-start') && hasUnsavedMailboxOauthChanges()) {
			e.preventDefault();
			updateMailboxOauthSaveFirstHint();
			alert(mailster_js_lang.oauthSaveFirst);
			return;
		}
		var warnings = [];
		if (jQuery(this).hasClass('wpmst-oauth-disconnect')) { warnings.push(mailster_js_lang.oauthDisconnect); }
		if (listEdited) { warnings.push(mailster_js_lang.leaveList); }
		if (warnings.length && !window.confirm(warnings.join('\n\n'))) { e.preventDefault(); }
	});

	//multi selects
	jQuery(document).ready(function($) {
		$('#multiselect').multiselect({
			search: {
				left: '<input type="text" name="q" class="form-control mst-multiselect-search" placeholder="Search..." />',
				right: '<input type="text" name="q" class="form-control mst-multiselect-search" placeholder="Search..." />',
			},
			fireSearch: function(value) {
				return value.length > 1;
			},
			keepRenderingSort: true
		});
	});


	jQuery('#resetTimer').click(function(e){
		e.preventDefault();
		jQuery('#progressIndicator1').removeClass('mtrActivityIndicator').addClass('mtrActivityIndicator');
		var data2send = '{ "task": "resetPlgTimer" }';
		var data = {
			'action': 'resetplgtimer',
			'_wpnonce': mailster_js_lang.dashboard_nonce,
			'mtrAjaxData': data2send
		};
		// We can also pass the url value separately from ajaxurl for front end AJAX implementations
		jQuery.post(ajaxurl, data, function(response){
			jQuery('#progressIndicator1').removeClass('mtrActivityIndicator');
			if(response){
				jQuery('#timeResetContainer').text(response.checkresult);
				location.reload();
			}else{ 
				alert('Could not complete ajax request');
			}
		});

		jQuery('#resetTimer').hide();	
		jQuery('#progressIndicator1').show();	      
	});


	//mailing list edit screen
	//tab 5
	function disableFieldsTab5() {
		jQuery("#sending_recipients").attr('disabled', 'disabled');
		jQuery("#sending_admin").attr('disabled', 'disabled');
		jQuery("#sending_group").attr('disabled', 'disabled');
		jQuery("#sending_group_id").attr('disabled', 'disabled');
	}
	function enableFieldsTab5() {
		jQuery("#sending_recipients").removeAttr('disabled');
		jQuery("#sending_admin").removeAttr('disabled');
		jQuery("#sending_group").removeAttr('disabled');
		jQuery("#sending_group_id").removeAttr('disabled');
	}

	if( jQuery("#sending_public1").is(':checked') ) {
		disableFieldsTab5();
	}
	jQuery("#sending_public1").click( function() {
		disableFieldsTab5();
	});
	jQuery("#sending_public0").click( function() {
		enableFieldsTab5();
	});

	//tab6
	function disableFieldsTab61() {
		jQuery("#use_bcc_suboptions input").attr('disabled', 'disabled');
	}
	function enableFieldsTab61() {
		jQuery("#use_bcc_suboptions input").removeAttr('disabled');
	}
	if( jQuery("#use_bcc").is(':checked') ) {
		enableFieldsTab61();
	} else {
		disableFieldsTab61();
	}
	jQuery("#use_bcc").click( function() {
		enableFieldsTab61();
	});
	jQuery("#use_cc").click( function() {
		disableFieldsTab61();
	});
	jQuery("#use_to").click( function() {
		disableFieldsTab61();
	});
	function disableFieldsTab62() {
		jQuery("#bounce_mail").attr('disabled', 'disabled');
	}
	function enableFieldsTab62() {
		jQuery("#bounce_mail").removeAttr('disabled');
	}
	if( jQuery("#useNoBounceAddress").is(':checked') ) {
		disableFieldsTab62();
	} else {
		enableFieldsTab62();
	}
	jQuery("#useNoBounceAddress").click( function() {
		disableFieldsTab62();
	});
	jQuery("#useBounceAddress").click( function() {
		enableFieldsTab62();
	});
	//tab7
	function disableFieldsTab7() {
		jQuery("#public_registrationYes").prop('disabled', true);
		jQuery("#public_registrationNo").prop('disabled', true);
	}
	function enableFieldsTab7() {
		jQuery("#public_registrationYes").prop('disabled', false);
		jQuery("#public_registrationNo").prop('disabled', false);
	}
	if( jQuery("#allow_subscribeYes").is(':checked') ) {
		enableFieldsTab7();
	} else {
		disableFieldsTab7();
	}
	jQuery("#allow_subscribeNo").click( function() {
		disableFieldsTab7();
	});
	jQuery("#allow_subscribeYes").click( function() {
		enableFieldsTab7();
	});


});

function validateSubmittedForm(task)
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
function submitbutton(task){
	validateSubmittedForm(task);
}
function reEvaluateLic(licenseKey, callBack){
	let urlStr = window.location.protocol + "//" + window.location.host;
	let data = {
		key: licenseKey,
		url: urlStr
	};
	jQuery.ajax({
		url: ajaxurl,
		data: jQuery.extend({
			_wpnonce: jQuery('#wpmst-licreavluate-nonce').val(),
			action: 'wpmst_do_lic_reavulation',
		}, data),
		success: function(response) {
			callBack(response);
		},
		error: function(jqXHR, textStatus, errorThrown) {
			console.error('AJAX error:', textStatus, errorThrown);
		}
	});
}
function getLicSubInfo(licenseKey, callBack){
	let urlStr = window.location.protocol + "//" + window.location.host;
	let data = {
		key: licenseKey,
		url: urlStr
	};
	jQuery.ajax({
		url: ajaxurl,
		data: jQuery.extend({
			_wpnonce: jQuery('#wpmst-licsubinfo-nonce').val(),
			action: 'wpmst_get_lic_subinfo'
		}, data),
		success: function(response) {
			callBack(response);
		},
		error: function(jqXHR, textStatus, errorThrown) {
			console.error('AJAX error:', textStatus, errorThrown);
		}
	});
}
function saveLicChkResult(daysLeft, expiryDate, expiryStatus, version){
    var data2send = '{ "daysLeft": "' + daysLeft + '", "expiryDate": "' + expiryDate + '", "expiryStatus": "' + expiryStatus + '", "version": "' + version + '" }';
    //console.log('saveLicChkResult data2send: '+data2send);
    var data = {
        'action': 'saveLicChkResult',
		'_wpnonce': mailster_js_lang.save_lic_chk_nonce,
        'mtrAjaxData': data2send     // We pass php values differently!
    };
    jQuery.post(ajaxurl, data, function(response) {
        // no action based on response needed
    }, 'json');
}
