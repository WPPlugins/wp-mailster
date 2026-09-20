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
		} else if(isInboxServer) {
			jQuery("#inbox_settings").addClass("mst_open_setting").css("display", "table-row");
		} else {
			jQuery("#inbox_settings").removeClass("mst_open_setting").css("display", "none");
		}
	}

	function updateMailingListInboxAuthVisibility() {
		if(!jQuery("#mail_in_auth_mode").length){
			return;
		}

			var selectedInboxOauthProvider = jQuery("#selected_inbox_oauth_provider").val();
			var isOauthServer = (selectedInboxOauthProvider === 'google' || selectedInboxOauthProvider === 'microsoft');
		var showMailboxAuthUi = shouldShowMailboxCredentialFields();
		if(isOauthServer){
			jQuery("#mail_in_auth_mode").val("oauth2");
			jQuery("#mail_in_auth_mode_hint").toggle(showMailboxAuthUi);
		}else{
			jQuery("#mail_in_auth_mode").val("password");
			jQuery("#mail_in_auth_mode_hint").hide();
		}

		var isOauthMode = (jQuery("#mail_in_auth_mode").val() === 'oauth2');
		var $passwordRow = jQuery("#mail_in_pw").closest("tr");
		$passwordRow.toggle(showMailboxAuthUi && !isOauthMode);

		var isConnectedOauthMailbox = (String(jQuery("#mailbox_oauth_is_connected").val() || '0') === '1');
		var initialServerId = String(jQuery("#initial_server_inb_id").val() || '');
		var currentServerId = String(jQuery("#server_inb_id").val() || '');
		var showConnectedMailboxRow = (showMailboxAuthUi && isOauthMode && isConnectedOauthMailbox && initialServerId === currentServerId);
		jQuery("#mail_in_user_row").toggle(showMailboxAuthUi && !showConnectedMailboxRow);
		jQuery("#mailbox_oauth_connected_mailbox_row").toggle(showConnectedMailboxRow);
		jQuery("#mailbox_oauth_status_row").toggle(showMailboxAuthUi && isOauthMode);
		jQuery("#inbox_connection_check_row").toggle(showMailboxAuthUi);
	}

	function shouldShowMailboxCredentialFields() {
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
			jQuery("#inbox_settings").css("display", "table-row").show();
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

		return (initialServerId !== currentServerId) || (initialUser !== currentUser) || (inboxEdited !== '0');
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
		jQuery("#outbox_settings").show();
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
	jQuery('#outboxConnectionCheck2').click( function(){
		var list_name = jQuery('#name').val();
		var admin_email = jQuery('#admin_mail').val();
		var use_cms_mailer = jQuery('input:radio[name=use_cms_mailer]:checked').val();
        var out_server = jQuery('#server_out_id').val();
		var out_email = jQuery('#list_mail').val();
		var out_user = jQuery('#mail_out_user').val();
		var out_pw = jQuery('#mail_out_pw').val();
		var out_host = jQuery('#server_host_out').val();
		var out_port = jQuery('#server_port_out').val();
		var out_secure = jQuery('#secure_protocol_out').val();
		var out_sec_auth = jQuery('input:radio[name=secure_authentication_out]:checked').val();
		var data2send = JSON.stringify({
			task: 'outboxConnCheck',
			out_server: out_server,
			out_user: out_user,
			out_pw: out_pw,
			out_email: out_email,
			out_host: out_host,
			out_port: out_port,
			out_secure: out_secure,
			out_sec_auth: out_sec_auth,
			list_name: list_name,
			admin_email: admin_email,
			use_cms_mailer: use_cms_mailer
		});
		var data = {
			'action': 'conncheck',
			'_wpnonce': mailster_js_lang.list_tools_nonce,
			'task': 'outboxConnCheck',
			'mtrAjaxData': data2send     // We pass php values differently!
			};
			jQuery('#progressIndicator2').addClass('mtrActivityIndicator');
			// We can also pass the url value separately from ajaxurl for front end AJAX implementations
			jQuery.post(ajaxurl, data, function(response) {
				var resultObject = response;
				if(typeof response === 'string'){
					try{
						resultObject = JSON.parse(response);
					}catch(err){
						jQuery('#progressIndicator2').removeClass('mtrActivityIndicator');
						alert('Connection check returned an unexpected response. Please inspect the debug log.');
						return;
					}
				}
				jQuery('#progressIndicator2').removeClass('mtrActivityIndicator');
				if(resultObject && typeof resultObject.checkresult !== 'undefined'){
					alert(resultObject.checkresult);
				}else{
					alert('Connection check returned no result.');
				}
			}).fail(function(){
				jQuery('#progressIndicator2').removeClass('mtrActivityIndicator');
				alert('Could not complete ajax request');
			});
		});

	//show hide server settings
	jQuery("#server_inb_id").on('change', function() {
  		//show fields for server edit
		if( jQuery(this).val() == 0 ) {
			jQuery("#selected_inbox_oauth_provider").val('');
			updateMailingListInboxAuthVisibility();
			updateMailboxOauthSaveFirstHint();
			applyInboxSettingsVisibility(true);
  		} else {
			jQuery("#server_inb_id").removeClass('mtrActivityIndicator').addClass('mtrActivityIndicator');
			//change values on all server fields
			jQuery.ajax({
				type: "POST",
				url: ajaxurl,
				data: {
					action: 'wpmst_get_server_data',
					'_wpnonce': mailster_js_lang.list_tools_nonce,
					server_id:  jQuery(this).val()
				},
				timeout: 15000, //Timeout Handling
				success: function(data)
				{
					var response = jQuery.parseJSON(data);
					jQuery("#server_name_in").val(response['name']);
					jQuery("#server_host_in").val(response['server_host']);
					jQuery("#server_port_in").val(response['server_port']);
					jQuery("#protocol_in").val(response['protocol']);
					jQuery("#secure_protocol_in").val(response['secure_protocol']);
					jQuery("#secure_authentication_in").val(response['secure_authentication']);
					jQuery("#connection_parameter_in").val(response['connection_parameter']);
					jQuery("#selected_inbox_oauth_provider").val(response['oauth_provider'] ? response['oauth_provider'] : '');
					updateMailingListInboxAuthVisibility();
					updateMailboxOauthSaveFirstHint();
					applyInboxSettingsVisibility(shouldAutoOpenInboxSettings());
					jQuery("#server_inb_id").removeClass('mtrActivityIndicator');
				},
				error: function(textStatus) //post didnt work
				{
					alert('Error Occurred! Please try again later');
				}
			});
			applyInboxSettingsVisibility(false);
  		}
	});
	jQuery("#server_out_id").on('change', function() {
		//show fields for server edit
		if( jQuery(this).val() == 0 ) {
  			jQuery("#outbox_settings").show();
			jQuery("#outbox_settings").addClass("mst_open_setting");
			jQuery("#show_settings_out").hide();
  		} else {
			jQuery("#show_settings_out").show();
			jQuery("#server_out_id").removeClass('mtrActivityIndicator').addClass('mtrActivityIndicator');
			//change values on all server fields
			jQuery.ajax({
				type: "POST",
				url: ajaxurl,
				data: {
					action: 'wpmst_get_server_data',
					'_wpnonce': mailster_js_lang.list_tools_nonce,
					server_id:  jQuery(this).val()
				},
				timeout: 15000, //Timeout Handling
				success: function(data)
				{
					var response = jQuery.parseJSON(data);
					jQuery("#server_name_out").val(response['name']);
					jQuery("#server_host_out").val(response['server_host']);
					jQuery("#server_port_out").val(response['server_port']);
					jQuery("#secure_protocol_out").val(response['secure_protocol']);
					jQuery("#secure_authentication_out").val(response['secure_authentication']);
					jQuery("#server_out_id").removeClass('mtrActivityIndicator');
				},
				error: function(textStatus) //post didnt work
				{
					alert('Error Occurred! Please try again later');
				}
			});
  			jQuery("#outbox_settings").hide();
			jQuery("#outbox_settings").removeClass("mst_open_setting");
  		}
	});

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
			jQuery("#inbox_settings").show();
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
			jQuery("#outbox_settings").show();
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

		jQuery(document).on('click', '.wpmst-oauth-start, .wpmst-google-oauth-start', function(e) {
			if(hasUnsavedMailboxOauthChanges()){
				e.preventDefault();
				updateMailboxOauthSaveFirstHint();
				alert('Please save the mailing list first before connecting the OAuth mailbox.');
			}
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
