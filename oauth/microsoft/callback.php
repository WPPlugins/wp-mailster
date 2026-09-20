<?php
/**
 * Queryless Microsoft OAuth callback endpoint.
 *
 * Microsoft personal-account app registrations reject redirect URIs with
 * pre-existing query parameters. This file gives WP Mailster a stable callback
 * URL while Microsoft can still append code/state/error parameters itself.
 */

$dir = dirname(__FILE__);
$wpLoad = false;
for($i = 0; $i < 10; $i++){
    $candidate = $dir . '/wp-load.php';
    if(file_exists($candidate)){
        $wpLoad = $candidate;
        break;
    }
    $parent = dirname($dir);
    if($parent === $dir){
        break;
    }
    $dir = $parent;
}

if(!$wpLoad){
    header('HTTP/1.1 500 Internal Server Error');
    echo 'Could not load WordPress for WP Mailster OAuth callback.';
    exit;
}

require_once $wpLoad;

if(!function_exists('wpmst_microsoft_oauth_static_callback')){
    wp_die('WP Mailster Microsoft OAuth callback handler is not available.');
}

wpmst_microsoft_oauth_static_callback();
