import assert from 'node:assert';
import fs from 'node:fs';
const php = fs.readFileSync('wordpress/lazyplex-digital-enquiry/lazyplex-digital-enquiry.php','utf8');
const main = fs.readFileSync('assets/main.js','utf8');
const corp = fs.readFileSync('wordpress/lazyplex-digital-enquiry/assets/corporate-enquiry.js','utf8');
for (const s of ['LP_SALESOS_WEBHOOK_URL','LP_SALESOS_WEBHOOK_SECRET','X-SalesOS-Signature','hash_hmac','Idempotency-Key','consent_to_contact','utm_term','utm_content','landing_page','salesos_forwarded']) assert(php.includes(s), 'php missing '+s);
for (const s of ['utm_term','utm_content','consent_to_contact','consent_text_version','landing_page','referrer']) assert(main.includes(s), 'main missing '+s);
for (const s of ['utm_term','consent_to_contact','landing_page']) assert(corp.includes(s), 'corp missing '+s);
assert(!/DIGITAL_ENQUIRY_WEBHOOK_SECRET\s*=\s*['"][^'"]+/.test(php+main+corp), 'secret value in code');
console.log('SALESOS SIGNER STATIC PASS');
// 422 regression guard: payload must be clamped to SalesOS EnquiryIn maxima,
// email normalised (Digital form email is optional, SalesOS EmailStr is
// required), and failures logged with status/detail only, never PII/secret.
for (const s of ["lp_dem_clamp($fields['name'],160)","lp_dem_clamp($email,180)",
  "lp_dem_clamp($fields['phone'],50)","lp_dem_clamp($fields['company'],220)",
  "lp_dem_clamp($fields['business_website'],700)","lp_dem_clamp($fields['service'],160)",
  "lp_dem_clamp($message,5000)",",60)",",250)",",700)",
  "'enquiry+'.$id.'@lazyplex.com'","[No email provided - phone follow-up]",
  "in_array($segment,array('builder','clinic','software','other','unknown'),true)",
  "wp_remote_retrieve_body($response)","error_log('lp_dem salesos forward failed ref='"])
  assert(php.includes(s), 'php 422-fix missing '+s);
assert(!/error_log\([^)]*\$fields/.test(php), 'error_log must not include visitor fields');
assert(!/error_log\([^)]*\$secret/.test(php), 'error_log must not include secret');
assert(!/error_log\([^)]*\$body/.test(php), 'error_log must not include payload body');
console.log('SALESOS 422 NORMALISATION PASS');
// Durable retry regression: intermittent transport failure must queue an
// encrypted outbox record, retry with same idempotency, alert only at end.
for (const s of ['lp_dem_outbox_enqueue','aes-256-gcm','lp_dem_outbox_process',
  'lp_dem_retry_delay','attempts>=8',"'timeout'=>15","'Idempotency-Key'=>$id",
  'retry scheduled','Version: 1.2.3'])
  assert(php.includes(s), 'outbox missing '+s);
assert((php.match(/lp_dem_forward_alert\(/g)||[]).length>=3, 'final alert paths');
assert(!php.includes("'timeout'=>5"), 'old 5s timeout remains');
console.log('SALESOS OUTBOX RETRY PASS');
