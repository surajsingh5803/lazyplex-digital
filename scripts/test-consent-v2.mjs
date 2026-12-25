// Consent v2 + first-touch + plugin v1.2.2 static checks. Run: node scripts/test-consent-v2.mjs
import { readFileSync } from "node:fs";
const read = p => readFileSync(new URL("../" + p, import.meta.url), "utf8");
let fail = 0;
const check = (name, cond) => { console.log((cond ? "PASS " : "FAIL ") + name); if (!cond) fail++; };
const main = read("assets/main.js"), contact = read("contact/index.html"), privacy = read("privacy/index.html");
const corp = read("wordpress/lazyplex-digital-enquiry/assets/corporate-enquiry.js");
const php = read("wordpress/lazyplex-digital-enquiry/lazyplex-digital-enquiry.php");
check("digital consent v2", main.includes("digital-contact-v2") && !main.includes("digital-contact-v1"));
check("corporate consent v2", corp.includes("corporate-contact-v2"));
check("contact SalesOS disclosure", contact.includes("internal SalesOS CRM"));
check("privacy SalesOS disclosure", privacy.includes("internal SalesOS CRM") && privacy.includes("26 December 2026"));
check("first-touch main", main.includes("First-touch attribution") && main.includes("firstTouch.landing_page"));
check("first-touch corporate", corp.includes("lp_first_touch"));
check("plugin 1.2.2", php.includes("Version: 1.2.2") && php.includes("'1.2.2'"));
check("forward alert no PII", php.includes("lp_dem_forward_alert") && php.includes("No visitor details are included"));
check("alert rate limited", php.includes("lp_dem_slot('forward-alert',5,3600)"));
check("no secret in plugin", !/LP_SALESOS_WEBHOOK_SECRET\s*=\s*['"][^'"]+['"]/.test(php));
process.exit(fail ? 1 : 0);
