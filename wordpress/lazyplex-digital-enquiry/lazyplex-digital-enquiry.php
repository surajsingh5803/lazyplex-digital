<?php
/**
 * Plugin Name: Lazy Plex Digital Enquiry Mail
 * Description: Receives explicit Digital contact submissions and emails the fixed business inbox.
 * Version: 1.2.4
 * Author: Lazy Plex
 * License: GPL-2.0-or-later
 */
if (!defined('ABSPATH')) exit;
const LP_DEM_RECIPIENTS = array('info@lazyplex.com','plexlazy@gmail.com');
const LP_DEM_ROUTE = '/lazyplex/v1/enquiry';
function lp_dem_origin() {
    return isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : '';
}
function lp_dem_origin_allowed() {
    return in_array(lp_dem_origin(), array('https://digital.lazyplex.com', untrailingslashit(home_url())), true);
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
        header('Access-Control-Allow-Origin: ' . lp_dem_origin());
        // Permit same-site security cookies only on exact approved origins.
        header('Access-Control-Allow-Credentials: true');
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
// Forward accepted enquiries to SalesOS with server-side HMAC signing.
// Configure in wp-config.php only: LP_SALESOS_WEBHOOK_URL and
// LP_SALESOS_WEBHOOK_SECRET (same value as SalesOS
// DIGITAL_ENQUIRY_WEBHOOK_SECRET in Render). Never put the secret in git,
// browser code, or plugin options. Missing config = email-only, fail safe.
// Clamp a string to a SalesOS schema maximum (characters, not bytes).
function lp_dem_clamp($value,$max) {
    $value=(string) $value;
    if (function_exists('mb_substr')) return mb_substr($value,0,$max,'UTF-8');
    return substr($value,0,$max);
}
// Forward-failure alert: reference + status only, never visitor PII or
// secrets. Rate-limited to 5 alerts/hour so an outage cannot flood inboxes.
function lp_dem_forward_alert($id,$status) {
    error_log('lp_dem salesos forward failed ref='.$id.' status='.$status);
    if (!lp_dem_slot('forward-alert',5,3600)) return;
    wp_mail(LP_DEM_RECIPIENTS,'[Lazy Plex] SalesOS enquiry forwarding failed',
        "An accepted website enquiry could not be forwarded to SalesOS.\nReference: ".$id."\nStatus: ".$status."\nThe enquiry email was still delivered. Check SalesOS health and replay from the inbox reference if needed. No visitor details are included in this alert.",
        array('Content-Type: text/plain; charset=UTF-8'));
}

// Durable encrypted outbox: a transient SalesOS/Render transport failure
// (cold start, timeout, 5xx) must not lose an accepted enquiry. The exact
// signed body is encrypted at rest with a site-salt-derived key, retried by
// WP-Cron with backoff and the same Idempotency-Key, and deleted on success.
// Failure email is sent only after retries are exhausted (or a permanent
// 4xx), never on the first transient failure.
function lp_dem_outbox_key($id){return 'lp_dem_outbox_'.hash_hmac('sha256',$id,wp_salt('nonce'));}
function lp_dem_outbox_encrypt($plain){
    if(!function_exists('openssl_encrypt')) return false;
    $key=hash('sha256',wp_salt('auth').'|lp-dem-outbox',true);
    $iv=random_bytes(12); $tag='';
    $cipher=openssl_encrypt($plain,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag);
    if($cipher===false) return false;
    return base64_encode($iv.$tag.$cipher);
}
function lp_dem_outbox_decrypt($encoded){
    if(!function_exists('openssl_decrypt')) return false;
    $raw=base64_decode((string)$encoded,true);
    if($raw===false||strlen($raw)<29) return false;
    $key=hash('sha256',wp_salt('auth').'|lp-dem-outbox',true);
    return openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));
}
function lp_dem_outbox_enqueue($id,$body){
    $cipher=lp_dem_outbox_encrypt($body);
    if($cipher===false) return false;
    $record=array('id'=>$id,'body'=>$cipher,'attempts'=>0,'next'=>time(),'created'=>time());
    return add_option(lp_dem_outbox_key($id),$record,'',false) || update_option(lp_dem_outbox_key($id),$record,false);
}
function lp_dem_retry_delay($attempt){
    $delays=array(60,300,900,3600,21600,21600,86400);
    return $delays[min(max($attempt-1,0),count($delays)-1)];
}
function lp_dem_attempt_salesos($id,$body){
    if(!defined('LP_SALESOS_WEBHOOK_URL')||!defined('LP_SALESOS_WEBHOOK_SECRET')) return array(false,false,'not_configured');
    $url=(string)LP_SALESOS_WEBHOOK_URL; $secret=(string)LP_SALESOS_WEBHOOK_SECRET;
    if(strpos($url,'https://')!==0||strlen($secret)<16) return array(false,false,'not_configured');
    $response=wp_remote_post($url,array(
        'timeout'=>15,'redirection'=>0,
        'headers'=>array('Content-Type'=>'application/json',
            'X-SalesOS-Signature'=>'sha256='.hash_hmac('sha256',$body,$secret),
            'Idempotency-Key'=>$id),
        'body'=>$body,
    ));
    if(is_wp_error($response)) return array(false,true,'transport:'.$response->get_error_code());
    $code=(int)wp_remote_retrieve_response_code($response);
    if($code>=200&&$code<300) return array(true,false,(string)$code);
    $detail=''; $decoded=json_decode((string)wp_remote_retrieve_body($response),true);
    if(is_array($decoded)&&isset($decoded['detail'])&&is_string($decoded['detail'])){
        $detail=substr(preg_replace('/[^A-Za-z0-9_:; ,.-]/','',$decoded['detail']),0,200);
    }
    error_log('lp_dem salesos forward detail ref='.$id.' detail='.$detail);
    $retryable=($code===408||$code===425||$code===429||$code>=500);
    return array(false,$retryable,(string)$code);
}
function lp_dem_outbox_process(){
    global $wpdb;
    $names=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 50",$wpdb->esc_like('lp_dem_outbox_').'%'));
    $processed=0;
    foreach($names as $name){
        if($processed>=10) break;
        $record=get_option($name,null);
        if(!is_array($record)||empty($record['id'])||empty($record['body'])){delete_option($name);continue;}
        if((int)($record['next']??0)>time()) continue;
        $processed++;
        $body=lp_dem_outbox_decrypt($record['body']);
        if($body===false){lp_dem_forward_alert($record['id'],'outbox_decrypt_failed');delete_option($name);continue;}
        list($ok,$retryable,$status)=lp_dem_attempt_salesos($record['id'],$body);
        if($ok){delete_option($name);continue;}
        $attempts=(int)($record['attempts']??0)+1;
        if(!$retryable||$attempts>=8){
            lp_dem_forward_alert($record['id'],$status.' attempts='.$attempts);
            delete_option($name);continue;
        }
        $record['attempts']=$attempts;
        $record['next']=time()+lp_dem_retry_delay($attempts);
        update_option($name,$record,false);
        error_log('lp_dem salesos forward retry scheduled ref='.$record['id'].' status='.$status.' attempts='.$attempts);
    }
}
add_filter('cron_schedules',function($schedules){$schedules['lp_dem_minute']=array('interval'=>60,'display'=>'Every minute (Lazy Plex enquiry outbox)');return $schedules;});
add_action('lp_dem_outbox_event','lp_dem_outbox_process');
add_action('init',function(){if(!wp_next_scheduled('lp_dem_outbox_event')) wp_schedule_event(time()+60,'lp_dem_minute','lp_dem_outbox_event');});
function lp_dem_forward_salesos($fields,$id) {
    if (!defined('LP_SALESOS_WEBHOOK_URL') || !defined('LP_SALESOS_WEBHOOK_SECRET')) return false;
    $url=(string) LP_SALESOS_WEBHOOK_URL; $secret=(string) LP_SALESOS_WEBHOOK_SECRET;
    if (strpos($url,'https://')!==0 || strlen($secret)<16) return false;
    $industry=strtolower($fields['industry']);
    $segment='other';
    if (strpos($industry,'real estate')!==false) $segment='builder';
    elseif (strpos($industry,'health')!==false) $segment='clinic';
    elseif (strpos($industry,'software')!==false || strpos(strtolower($fields['service']),'software')!==false || strpos(strtolower($fields['service']),'crm')!==false) $segment='software';
    if (!in_array($segment,array('builder','clinic','software','other','unknown'),true)) $segment='other';
    // SalesOS EnquiryIn requires a valid email (EmailStr), but the Digital
    // form makes email optional and phone required. Forwarding an empty or
    // invalid email returns HTTP 422 and the lead never reaches the CRM.
    // Use a deterministic synthetic routing address for phone-only
    // enquiries and mark the message so nobody treats it as a real inbox.
    $email=strtolower(trim($fields['email']));
    $message=$fields['message'];
    if ($email==='' || !is_email($email)) {
        $email='enquiry+'.$id.'@lazyplex.com';
        $message="[No email provided - phone follow-up]\n".$message;
    }
    // Maxima mirror SalesOS app/revenue_core.py EnquiryIn exactly.
    $payload=array(
        'name'=>lp_dem_clamp($fields['name'],160),
        'email'=>lp_dem_clamp($email,180),
        'phone'=>lp_dem_clamp($fields['phone'],50),
        'company'=>lp_dem_clamp($fields['company'],220),
        'website'=>lp_dem_clamp($fields['business_website'],700),
        'icp_segment'=>$segment,
        'service_interest'=>lp_dem_clamp($fields['service'],160),
        'message'=>lp_dem_clamp($message,5000),
        'consent_to_contact'=>true,
        'consent_text_version'=>lp_dem_clamp($fields['consent_text_version']!==''?$fields['consent_text_version']:'digital-contact-v2',60),
        'source'=>lp_dem_clamp($fields['source']!==''?$fields['source']:'digital-contact',60),
        'external_id'=>lp_dem_clamp($id,250),
        'utm_source'=>lp_dem_clamp($fields['utm_source'],160),
        'utm_medium'=>lp_dem_clamp($fields['utm_medium'],160),
        'utm_campaign'=>lp_dem_clamp($fields['utm_campaign'],160),
        'utm_term'=>lp_dem_clamp($fields['utm_term'],160),
        'utm_content'=>lp_dem_clamp($fields['utm_content'],160),
        'landing_page'=>lp_dem_clamp($fields['landing_page'],700),
        'referrer'=>lp_dem_clamp($fields['referrer'],700),
        // Geo catalog routing: optional form country + consented
        // timezone/locale + IP country code only (raw IP never forwarded).
        'country'=>lp_dem_clamp($fields['country']??'',80),
        'ip_country'=>lp_dem_clamp(strtoupper(substr(sanitize_text_field($_SERVER['HTTP_CF_IPCOUNTRY']??''),0,2)),8),
        'timezone'=>lp_dem_clamp($fields['timezone']??'',80),
        'locale'=>lp_dem_clamp($fields['locale']??'',20),
    );
    $body=wp_json_encode($payload);
    if ($body===false) return false;
    $queued=lp_dem_outbox_enqueue($id,$body);
    list($ok,$retryable,$status)=lp_dem_attempt_salesos($id,$body);
    if($ok){ if($queued) delete_option(lp_dem_outbox_key($id)); return true; }
    if($queued && $retryable){
        $record=get_option(lp_dem_outbox_key($id),null);
        if(is_array($record)){
            $record['attempts']=1;
            $record['next']=time()+lp_dem_retry_delay(1);
            update_option(lp_dem_outbox_key($id),$record,false);
        }
        error_log('lp_dem salesos forward retry scheduled ref='.$id.' status='.$status.' attempts=1');
        return false;
    }
    if($queued) delete_option(lp_dem_outbox_key($id));
    lp_dem_forward_alert($id,$status);
    return false;
}
function lp_dem_submit($request) {
    if (!lp_dem_origin_allowed()) return lp_dem_error('origin',403);
    if (strlen($request->get_body()) > 12000 || stripos((string)$request->get_header('content-type'),'application/json')!==0) return lp_dem_error('payload',415);
    $d=$request->get_json_params();
    if(!is_array($d) || ($d['consent']??null)!==true || ($d['website']??'')!=='' || !is_numeric($d['elapsed_ms']??null) || $d['elapsed_ms']<1500) return lp_dem_error('validation',422);
    $limits=array('name'=>120,'phone'=>25,'email'=>180,'company'=>160,'industry'=>100,'service'=>100,'budget'=>100,'message'=>2500,'topic'=>120,'source'=>60,'utm_source'=>48,'utm_medium'=>48,'utm_campaign'=>48,'utm_term'=>48,'utm_content'=>48,'landing_page'=>250,'referrer'=>250,'consent_text_version'=>60,'business_website'=>250,'extra'=>2500,'country'=>80,'timezone'=>80,'locale'=>20);
    $fields=array();
    foreach($limits as $key=>$max) {
        $value=$d[$key]??'';
        if(!is_string($value)||strlen($value)>$max*4 || (function_exists('mb_strlen')?mb_strlen($value,'UTF-8'):strlen($value))>$max) return lp_dem_error('validation',422);
        $fields[$key]=trim($key==='message'?sanitize_textarea_field($value):sanitize_text_field($value));
    }
    $root = lp_dem_origin() !== 'https://digital.lazyplex.com';
    if ($root && !is_email($fields['email'])) return lp_dem_error('validation',422);
    if(strlen($fields['name'])<2 || ((!$root || $fields['phone']!=='') && (!preg_match('/^[+0-9() .-]{7,25}$/D',$fields['phone']) || strlen(preg_replace('/\D/','',$fields['phone']))<7)) || ($fields['email']!==''&&!is_email($fields['email'])) || $fields['service']==='' || strlen($fields['message'])<10) return lp_dem_error('validation',422);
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
    $lines=array('New website project enquiry from ' . lp_dem_origin(),'Reference: '.$id,'');
    foreach($fields as $key=>$value) $lines[]=ucwords(str_replace('_',' ',$key)).': '.($value===''?'Not provided':$value);
    $lines[]='Consent: yes';
    // Recipient and subject are fixed. User text is body only, never a mail header.
    $ok=wp_mail(LP_DEM_RECIPIENTS,'New Lazy Plex website enquiry',implode("\n",$lines),array('Content-Type: text/plain; charset=UTF-8'));
    if(!$ok) { delete_option($receipt); return lp_dem_error('mail_unavailable',503); }
    // Email acceptance is the user-facing contract. SalesOS forwarding is
    // best-effort here; failure is reported in the response for monitoring
    // without asking the visitor to resubmit and create a duplicate.
    $forwarded=lp_dem_forward_salesos($fields,$id);
    return new WP_REST_Response(array('accepted'=>true,'reference'=>$id,'salesos_forwarded'=>$forwarded),200);
}

/** Preserve the original shortcode in saved content for rollback. Only replace the
 * five verified corporate enquiry forms on their dedicated public pages. */
add_filter('pre_do_shortcode_tag',function($return,$tag,$atts,$match) {
    if ($tag!=='contact-form' || is_admin() || !is_page(array(407,411,157,539,557))) return $return;
    $page=(int)get_queried_object_id();
    $audit=$page===557; $proposal=$page===539;
    wp_enqueue_script('lp-dem-corporate',plugins_url('assets/corporate-enquiry.js',__FILE__),array(),'1.2.4',true);
    $id=wp_unique_id('lp-dem-');
    ob_start();
    ?>
    <form class="lp-dem-corporate" data-lp-email-enquiry data-source="<?php echo esc_attr($audit?'growth-audit':($proposal?'proposal':'corporate')); ?>" method="post">
      <style>.lp-dem-corporate{display:grid;gap:12px;max-width:100%;color:inherit}.lp-dem-corporate label{display:grid;gap:6px;font-weight:600}.lp-dem-corporate input:not([type=checkbox]),.lp-dem-corporate select,.lp-dem-corporate textarea{width:100%;max-width:100%;padding:10px 12px;border:1px solid #a9b4c6;border-radius:7px;background:#fff;color:#172437;box-sizing:border-box;font:inherit}.lp-dem-corporate textarea{min-height:100px}.lp-dem-corporate .lp-dem-actions{display:flex;gap:10px;flex-wrap:wrap}.lp-dem-corporate button{padding:12px 18px;border:1px solid #152c47;border-radius:7px;background:#152c47;color:#fff;font:inherit;font-weight:700;cursor:pointer}.lp-dem-corporate button[data-wa]{background:#fff;color:#152c47}.lp-dem-corporate button:disabled{opacity:.55;cursor:not-allowed}.lp-dem-corporate .lp-dem-consent{display:flex;gap:8px;align-items:flex-start;font-weight:400}.lp-dem-corporate .lp-dem-hp{position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden}</style>
      <label>Full name<input name="name" required minlength="2" maxlength="120" autocomplete="name"></label>
      <label><?php echo $proposal?'Email':'Work email'; ?><input type="email" name="email" required maxlength="180" autocomplete="email"></label>
      <label>Phone / WhatsApp (optional)<input type="tel" name="phone" maxlength="25" autocomplete="tel"></label>
      <label>Business / organisation<?php if(!$audit) echo ' (optional)'; ?><input name="company" maxlength="160" <?php if($audit) echo 'required'; ?> autocomplete="organization"></label>
      <?php if($audit): ?>
      <label>Industry<select name="industry" required><option value="">Choose industry</option><?php foreach(array('Healthcare','Real Estate','Education','E-commerce & D2C','Beauty & Wellness','Hospitality','Manufacturing & B2B','Professional Services','Startups & SMEs','Other') as $v) echo '<option>'.esc_html($v).'</option>'; ?></select></label>
      <label>Website (optional)<input name="business_website" type="url" maxlength="250"></label>
      <input type="hidden" name="service" value="Growth audit">
      <label>What is the biggest growth challenge?<textarea name="message" minlength="10" maxlength="2500" required></textarea></label>
      <label>What would you like to improve? (optional)<textarea name="extra" maxlength="2500"></textarea></label>
      <?php elseif($proposal): ?>
      <label>Industry / business type (optional)<input name="industry" maxlength="100"></label>
      <label>Service or growth solution<input name="service" maxlength="100" required></label>
      <label>Your goals and requirements (no sensitive data)<textarea name="message" minlength="10" maxlength="2500" required></textarea></label>
      <?php else: ?>
      <label>What do you need help with?<select name="service" required><option value="">Select service</option><?php foreach(array('Digital marketing','SEO and advertising','Website development','Business software and CRM','AI automation','Growth consultancy','Other') as $v) echo '<option>'.esc_html($v).'</option>'; ?></select></label>
      <label>Tell us about your requirements<textarea name="message" minlength="10" maxlength="2500" required></textarea></label>
      <?php endif; ?>
      <div class="lp-dem-hp" aria-hidden="true"><label>Leave blank<input name="website" tabindex="-1" autocomplete="off"></label></div>
      <label class="lp-dem-consent"><input name="consent" type="checkbox" value="yes" required><span>I consent to Lazy Plex using these details to respond via email or phone. Both submit options email the Lazy Plex team and store the enquiry in our internal SalesOS CRM for follow-up. The optional WhatsApp choice opens a separate reference-only chat. Do not include sensitive information. <a href="<?php echo esc_url(home_url('/privacy-policy/')); ?>">Privacy policy</a>.</span></label>
      <div class="lp-dem-actions"><button disabled type="submit"><?php echo esc_html($audit?'Request a growth audit':($proposal?'Request a proposal':'Submit enquiry')); ?></button><button disabled type="submit" data-wa>Submit &amp; continue to WhatsApp</button></div>
      <p role="status" aria-live="polite" data-status>Submit your details or continue to WhatsApp after email acceptance.</p>
      <p>For direct contact email <a href="mailto:info@lazyplex.com">info@lazyplex.com</a>.</p>
    </form>
    <?php return ob_get_clean();
},10,4);
