<?php
/**
 * Plugin Name: Lazy Plex Digital Enquiry Mail
 * Description: Receives explicit Digital contact submissions and emails the fixed business inbox.
 * Version: 1.0.0
 * Author: Lazy Plex
 * License: GPL-2.0-or-later
 */
if (!defined('ABSPATH')) exit;
const LP_DEM_RECIPIENT = 'info@lazyplex.com';
const LP_DEM_ROUTE = '/lazyplex/v1/enquiry';
function lp_dem_origin() {
    return isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : '';
}
function lp_dem_origin_allowed() {
    return lp_dem_origin() === 'https://digital.lazyplex.com';
}
add_action('rest_api_init', function() {
    register_rest_route('lazyplex/v1', '/enquiry', array(
        'methods' => 'POST',
        'permission_callback' => function() {
            return lp_dem_origin_allowed() ? true : new WP_Error('origin', 'Unsupported origin.', array('status'=>403));
        },
        'callback' => 'lp_dem_submit',
    ));
});
// WP REST normally reflects origins. Limit this route's CORS to the exact Digital origin.
add_filter('rest_pre_serve_request', function($served,$result,$request) {
    if (rtrim($request->get_route(),'/') !== LP_DEM_ROUTE) return $served;
    header_remove('Access-Control-Allow-Origin');
    header_remove('Access-Control-Allow-Credentials');
    header_remove('Access-Control-Allow-Methods');
    header_remove('Access-Control-Allow-Headers');
    if (lp_dem_origin_allowed()) {
        header('Access-Control-Allow-Origin: https://digital.lazyplex.com');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
    }
    header('Vary: Origin', false);
    header('Cache-Control: no-store, private', true);
    return $served;
}, PHP_INT_MAX, 3);
function lp_dem_error($code,$status) {
    return new WP_Error($code, 'Enquiry not accepted.', array('status'=>$status));
}
// Unique option keys reserve bounded slots atomically in the database. No visitor PII is stored.
function lp_dem_slot($bucket,$max,$ttl) {
    $window = (int) floor(time()/$ttl);
    $prefix = 'lp_dem_rl_' . hash_hmac('sha256', $bucket . ':' . $window . ':' . $ttl, wp_salt('nonce')) . '_';
    $expiry = ($window+1)*$ttl;
    for ($i=0;$i<$max;$i++) {
        if (add_option($prefix.$i, $expiry, '', false)) return true;
    }
    return false;
}
// Reclaim expired non-autoloaded quota entries; no submitted details are stored.
function lp_dem_cleanup() {
    global $wpdb;
    $names=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d LIMIT 500", $wpdb->esc_like('lp_dem_rl_').'%',time()));
    foreach ($names as $name) delete_option($name);
}
add_action('lp_dem_cleanup_event','lp_dem_cleanup');
register_activation_hook(__FILE__, function(){ if(!wp_next_scheduled('lp_dem_cleanup_event')) wp_schedule_event(time()+3600,'hourly','lp_dem_cleanup_event'); });
register_deactivation_hook(__FILE__,function(){wp_clear_scheduled_hook('lp_dem_cleanup_event');});
function lp_dem_submit($request) {
    if (!lp_dem_origin_allowed()) return lp_dem_error('origin',403);
    if (strlen($request->get_body()) > 12000 || stripos((string)$request->get_header('content-type'),'application/json')!==0) return lp_dem_error('payload',415);
    $d=$request->get_json_params();
    if(!is_array($d) || ($d['consent']??null)!==true || ($d['website']??'')!=='' || !is_numeric($d['elapsed_ms']??null) || $d['elapsed_ms']<1500) return lp_dem_error('validation',422);
    $limits=array('name'=>120,'phone'=>25,'email'=>180,'company'=>160,'industry'=>100,'service'=>100,'budget'=>100,'message'=>2500,'topic'=>120,'source'=>60,'utm_source'=>48,'utm_medium'=>48,'utm_campaign'=>48);
    $fields=array();
    foreach($limits as $key=>$max) {
        $value=$d[$key]??'';
        if(!is_string($value)||strlen($value)>$max*4 || (function_exists('mb_strlen')?mb_strlen($value,'UTF-8'):strlen($value))>$max) return lp_dem_error('validation',422);
        $fields[$key]=trim($key==='message'?sanitize_textarea_field($value):sanitize_text_field($value));
    }
    if(strlen($fields['name'])<2 || !preg_match('/^[+0-9() .-]{7,25}$/D',$fields['phone']) || strlen(preg_replace('/\D/','',$fields['phone']))<7 || ($fields['email']!==''&&!is_email($fields['email'])) || $fields['service']==='' || strlen($fields['message'])<10) return lp_dem_error('validation',422);
    // Use actual connection address, never trust user-supplied forwarded headers.
    $ip=filter_var($_SERVER['REMOTE_ADDR']??'',FILTER_VALIDATE_IP);
    if(!$ip) return lp_dem_error('unavailable',503);
    // Request id is a client-generated random identifier, not PII.
    $id=$d['request_id']??'';
    if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)) return lp_dem_error('validation',422);
    $receipt='lp_dem_rl_'.hash_hmac('sha256','receipt:'.$id,wp_salt('nonce'));
    $state=get_option($receipt,null);
    if($state!==null) return lp_dem_error('duplicate_or_pending',409);
    if(!lp_dem_slot('ip:'.$ip,3,3600)||!lp_dem_slot('global',60,86400)) return lp_dem_error('rate_limit',429);
    if(!add_option($receipt,time()+86400,'',false)) return lp_dem_error('duplicate_or_pending',409);
    $lines=array('New website project enquiry from digital.lazyplex.com','Reference: '.$id,'');
    foreach($fields as $key=>$value) $lines[]=ucwords(str_replace('_',' ',$key)).': '.($value===''?'Not provided':$value);
    $lines[]='Consent: yes';
    // Recipient and subject are fixed. User text is body only, never a mail header.
    $ok=wp_mail(LP_DEM_RECIPIENT,'New Lazy Plex Digital website enquiry',implode("\n",$lines),array('Content-Type: text/plain; charset=UTF-8'));
    if(!$ok) { delete_option($receipt); return lp_dem_error('mail_unavailable',503); }
    return new WP_REST_Response(array('accepted'=>true,'reference'=>$id),200);
}
