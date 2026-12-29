"use strict";
const WA_NUMBER = "917257919567";
const lpPreview = !!document.querySelector('meta[name="lp-preview"]');
// Only non-sensitive, short UTM labels are retained in this tab for enquiry routing.
// No names, phone numbers, emails, query strings or form messages are stored here.
const campaignFields = ["utm_source", "utm_medium", "utm_campaign", "utm_term", "utm_content"];
const safeCampaignValue = value => typeof value === "string" && /^[a-z0-9][a-z0-9_.-]{0,47}$/i.test(value) ? value.toLowerCase() : "";
const pageParams = new URLSearchParams(window.location.search);
const incomingCampaign = Object.fromEntries(campaignFields.map(key => [key, safeCampaignValue(pageParams.get(key))]));
let campaignContext = {...incomingCampaign};
// First-touch attribution: the first campaign labels, landing page and
// referrer host seen in this tab session win; later pages never overwrite.
let firstTouch = {landing_page: window.location.pathname,
  referrer: (()=>{try{return document.referrer?new URL(document.referrer).hostname:''}catch{return ''}})()};
try {
  const key = "lazyplex_campaign_session";
  const stored = JSON.parse(window.sessionStorage.getItem(key) || "null");
  const fresh = stored && Number.isFinite(stored.savedAt) && Date.now() >= stored.savedAt && Date.now() - stored.savedAt < 30 * 60 * 1000;
  if (fresh && campaignFields.some(k => safeCampaignValue(stored[k]))) {
    campaignContext = Object.fromEntries(campaignFields.map(k => [k, safeCampaignValue(stored[k])]));
    if (typeof stored.landing_page === "string" && /^\/[a-z0-9\/_-]{0,200}$/i.test(stored.landing_page)) firstTouch.landing_page = stored.landing_page;
    if (typeof stored.referrer === "string" && /^[a-z0-9.-]{1,120}$/i.test(stored.referrer)) firstTouch.referrer = stored.referrer;
  } else if (campaignFields.some(k => incomingCampaign[k])) {
    window.sessionStorage.setItem(key, JSON.stringify({...incomingCampaign, ...firstTouch, savedAt: Date.now()}));
  }
} catch {
  // Browsers that disable session storage still support the contact form.
}
document.addEventListener("click", event => {
  const link = event.target?.closest?.("a[href]");
  if (!link) return;
  let target;
  try { target = new URL(link.getAttribute("href"), window.location.href); }
  catch { return; }
  // Record click intent only. Do not send contact details or claim a delivered enquiry.
  const eventType = target.protocol === "tel:" ? "lazyplex_phone_click"
    : (target.hostname === "wa.me" || target.hostname === "api.whatsapp.com") ? "lazyplex_whatsapp_click" : "";
  if (eventType) {
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({event:eventType,page_path:window.location.pathname});
    return;
  }
  if (target.origin !== window.location.origin || target.pathname !== "/contact/") return;
  window.dataLayer = window.dataLayer || [];
  window.dataLayer.push({event:"lazyplex_contact_cta_click",page_path:window.location.pathname,service:target.searchParams.get("service")||""});
});

const toggle = document.querySelector('.menu-toggle');
const menu = document.querySelector('.mobile-menu');
if (toggle && menu) {
  toggle.addEventListener('click', () => {
    const open = toggle.getAttribute('aria-expanded') !== 'true';
    toggle.setAttribute('aria-expanded', String(open));
    toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    menu.hidden = !open;
  });
  menu.querySelectorAll('a').forEach(a => a.addEventListener('click', () => {
    toggle.setAttribute('aria-expanded','false');
    toggle.setAttribute('aria-label','Open menu');
    menu.hidden = true;
  }));
}
window.lpCampaignContext = {...campaignContext};
const form = document.querySelector('#enquiry-form');
if (form) {
  const waButton = form.querySelector?.('#whatsapp-submit');
  if (lpPreview) { const notice = document.querySelector("#form-status"); if (notice) notice.textContent = "Preview only — explore the form without sending an enquiry."; }
  if (waButton) waButton.disabled = false;
  const params = new URLSearchParams(window.location.search);

  // Route a healthcare service/topic without collecting clinical or personal data in analytics.
  const focusNames = {
    'doctor-marketing':'Doctor marketing and practitioner visibility',
    'hospital-seo':'Hospital SEO services',
    'google-ads':'Google Ads for hospitals and clinics',
    'ivf-marketing':'IVF and fertility clinic marketing',
    'google-business-profile-for-doctors':'Doctor Google Business Profile guidance',
    'hospital-lead-counting-guide':'Hospital enquiry tracking and deduplication',
    'healthcare-seo-pricing-india':'Healthcare SEO scope and pricing',
    'ivf-clinic-marketing-guide':'IVF clinic marketing guide',
    'real-estate-seo':'Real estate SEO and project-page optimisation',
    'real-estate-lead-generation':'Real estate qualified buyer lead generation',
    'real-estate-google-ads':'Google Ads for real estate developers',
    'ai-search-optimisation':'AI search optimisation services',
    'property-qualified-lead-cost':'Property CPL and qualified buyer cost guide',
    'property-search-vs-pmax':'Search versus Performance Max for property campaigns',
    'property-launch-marketing':'Real estate project launch marketing',
    'developer-vs-broker-seo':'Developer SEO versus broker SEO',
    'property-funnel-reporting':'Real estate site visit and booking reporting',
    'seo-aeo-geo-guide':'SEO, AEO and GEO comparison guide'
  };
  const focus = params.get('focus') || '';
  const source = params.get('source') || '';
  const safeSource = /^[a-z0-9-]{1,60}$/.test(source) ? source : '';
  const enquiryContext = document.querySelector('#enquiry-context');
  if (enquiryContext && Object.prototype.hasOwnProperty.call(focusNames, focus)) {
    enquiryContext.textContent = 'You are enquiring about: ' + focusNames[focus] + '.';
    enquiryContext.hidden = false;
  }
  const service = focus === 'ai-search-optimisation' && params.get('service') === 'search-engine-optimisation' ? 'ai-search-optimisation' : params.get('service');
  const industry = params.get('industry');
  const serviceInput = form.elements.namedItem('service');
  const industryInput = form.elements.namedItem('industry');
  // Import a user-selected indicative plan only on the explicit pricing handoff.
  if (safeSource === 'pricing') {
    try {
      const stored = JSON.parse(sessionStorage.getItem('lp_pricing_selection') || 'null');
      sessionStorage.removeItem('lp_pricing_selection');
      const msg = form.elements.namedItem('message');
      if (msg && !msg.value && stored && typeof stored.brief === 'string' && Number.isFinite(stored.created) && Date.now() - stored.created >= 0 && Date.now() - stored.created < 1800000) {
        msg.value = stored.brief.slice(0, 2200);
      }
    } catch {}
  }
  if (service && serviceInput && [...serviceInput.options].some(o => o.value === service)) serviceInput.value = service;
  if (industry && industryInput) {
    const industryMatch = [...industryInput.options].find(o => o.value.toLowerCase().replaceAll(' ','-') === industry || o.text.toLowerCase().replaceAll(' ','-') === industry);
    if (industryMatch) industryInput.value = industryMatch.value;
    // Explicit maps for display labels that differ from URL slugs.
    const industryLabels = {'healthcare':'Healthcare','ecommerce':'E-commerce','real-estate':'Real Estate','education':'Education','beauty-wellness':'Beauty & Wellness','hospitality':'Hospitality & Travel','professional-services':'Professional Services','manufacturing-b2b':'Manufacturing & B2B','startups-smes':'Startup / SME'};
    if (industryLabels[industry]) industryInput.value=industryLabels[industry];
  }
  const sendButton = form.querySelector('#email-submit');
  const buttons = [sendButton,waButton].filter(Boolean);
  let pending = false;
  let accepted = false;
  let uncertain = false;
  let requestId = '';
  const loadedAt = Date.now();
  const endpoint = 'https://lazyplex.com/wp-json/lazyplex/v1/enquiry';
  if (sendButton) sendButton.disabled = false;
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const status = document.querySelector('#form-status');
    if (lpPreview) { status.textContent = 'Preview only: no enquiry was sent.'; return; }
    if (pending || accepted || uncertain || !form.reportValidity()) return;
    const d = new FormData(form);
    const wantsWhatsApp = event.submitter === waButton;
    const get = name => String(d.get(name) || '').trim();
    const selectedService = serviceInput.options[serviceInput.selectedIndex]?.text || '';
    const payload = {
      name:get('name'),phone:get('phone'),email:get('email'),company:get('company'),country:get('country'),timezone:(Intl.DateTimeFormat().resolvedOptions().timeZone||''),locale:(navigator.language||''),
      industry:get('industry'),service:selectedService,budget:get('budget'),message:get('message'),
      website:get('website'),consent:get('consent') === 'yes',consent_to_contact:get('consent') === 'yes',
      consent_text_version:'digital-contact-v2',elapsed_ms:Date.now()-loadedAt,
      topic:Object.prototype.hasOwnProperty.call(focusNames,focus)?focusNames[focus]:'',
      source:safeSource||'digital-contact',landing_page:firstTouch.landing_page,
      referrer:firstTouch.referrer,
      ...campaignContext
    };
    if (!requestId) requestId = Array.from(crypto.getRandomValues(new Uint8Array(16)),n=>n.toString(16).padStart(2,'0')).join('');
    pending = true;
    buttons.forEach(button=>button.disabled=true);
    status.className='form-status';
    status.textContent='Sending your enquiry to Lazy Plex…';
    let response;
    const controller = new AbortController();
    const timeout=setTimeout(()=>controller.abort(),20000);
    try {
      response=await fetch(endpoint,{method:'POST',mode:'cors',credentials:'include',signal:controller.signal,
        headers:{'Content-Type':'application/json'},body:JSON.stringify({...payload,request_id:requestId})});
      const result=await response.json();
      if (!response.ok || result?.accepted!==true || result?.reference!==requestId) {
        if (response.status===403) {
          status.textContent='Your enquiry was not accepted from this page. Please use the alternate enquiry form or direct contact details below.';
        } else if (response.status===409) {
          uncertain=true;
          status.textContent='This enquiry has already been received or is pending. Please do not submit it again. Reference: '+requestId+'.';
        } else if (response.status===422) {
          status.textContent='Please wait a moment, check the required fields and try again.';
        } else if (response.status===429) {
          status.textContent='Too many enquiries. Please try later or use the direct contact details below.';
        } else if (response.status===503) {
          status.textContent='Your enquiry was not accepted because email delivery is temporarily unavailable. Please try again in a few minutes or use the direct contact details below.';
        } else {
          uncertain=true;
          status.textContent='Email delivery could not be confirmed (HTTP '+response.status+'). Please use the direct contact details below and mention reference '+requestId+'.';
        }
        return;
      }
      accepted=true;
      status.className='form-status success';
      status.textContent='Your enquiry was accepted for email delivery to Lazy Plex. Reference: '+requestId+'.';
      window.dataLayer=window.dataLayer||[];
      window.dataLayer.push({event:'lazyplex_email_enquiry_accepted',page_path:'/contact/',service:serviceInput.value,industry:payload.industry});
      // WhatsApp is optional; email was accepted first. No contact details in the new URL.
      if (wantsWhatsApp) {
        window.dataLayer.push({event:'lazyplex_whatsapp_handoff',service:serviceInput.value,industry:payload.industry,topic:Object.prototype.hasOwnProperty.call(focusNames,focus)?focus:'',source:safeSource,utm_source:campaignContext.utm_source,utm_medium:campaignContext.utm_medium});
        window.location.assign('https://wa.me/'+WA_NUMBER+'?text='+encodeURIComponent('Hi Lazy Plex, I submitted a project enquiry on your website. Reference: '+requestId));
      }
    } catch {
      uncertain=true;
      status.textContent='Email delivery could not be confirmed. Please contact us directly and mention reference '+requestId+'.';
    } finally {
      clearTimeout(timeout);
      pending=false;
      if(!accepted&&!uncertain) buttons.forEach(button=>button.disabled=false);
    }
  });
}

// Load consent-first analytics on all static pages. Legacy Node smoke tests use
// a minimal DOM and intentionally skip this browser-only enhancement.
if (!lpPreview && typeof document.createElement === "function" && document.head && document.head.appendChild) {
  const analyticsScript = document.createElement("script");
  analyticsScript.src = "/assets/analytics.js?v=20261229-ga4fix";
  analyticsScript.defer = true;
  document.head.appendChild(analyticsScript);
}

// Digital owns the commercial journey. Never route buying actions to the parent.
document.addEventListener("DOMContentLoaded", () => {
  const primaryCTA = document.querySelector(".desktop-nav .nav-cta");
  if (primaryCTA) {
    primaryCTA.href = "/growth-planner/";
    primaryCTA.innerHTML = 'Get Started <span aria-hidden="true">↗</span>';
  }
  const mobile = document.querySelector(".mobile-menu");
  if (mobile && !mobile.querySelector('[data-lp-buyer-route]')) {
    const routes = [
      ["Get Started — choose a service", "/growth-planner/"],
      ["Compare current prices and tiers", "/pricing/"]
    ];
    routes.forEach(([label, href]) => {
      if (Array.from(mobile.querySelectorAll("a")).some(a => a.getAttribute("href") === href)) return;
      const link = document.createElement("a");
      link.href = href;
      link.textContent = label;
      link.dataset.lpBuyerRoute = "true";
      mobile.prepend(link);
    });
  }
  const path = window.location.pathname;
  if (!/^\/services\/[^/]+\/$/.test(path)) return;
  const main = document.querySelector("main");
  if (!main || document.querySelector(".lp-catalogue-bridge")) return;
  const ids = {
    "search-engine-optimisation":"seo", "local-seo":"local",
    "ai-search-optimisation":"ai_search", "google-ads-ppc":"google",
    "meta-ads":"meta", "social-media-marketing":"social",
    "branding-design":"branding", "content-marketing":"content",
    "lead-generation":"lead_gen", "conversion-optimisation":"cro",
    "website-development":"website", "crm-automation":"crm",
    "ai-automation":"ai_auto", "email-whatsapp-marketing":"messaging",
    "analytics-reporting":"analytics"
  };
  const slug = path.split("/")[2];
  const id = Object.prototype.hasOwnProperty.call(ids,slug) ? ids[slug] : "";
  if (!id) return;
  const service = slug;
  const bridge = document.createElement("section");
  bridge.className = "lp-catalogue-bridge";
  bridge.setAttribute("aria-label", "Service packages and pricing");
  bridge.innerHTML = '<div class="container lp-catalogue-bridge-inner"><div><strong>Compare before you enquire</strong><p>Published service tiers and package scopes are maintained here on Lazy Plex Digital. Compare the exact deliverables, fees and exclusions before requesting a proposal.</p></div><div class="lp-catalogue-bridge-actions"><a href="/pricing/#service-'+id+'">See this service’s tiers ↗</a><a href="/pricing/#packages">Individual vs bundled ↗</a><a href="/contact/?service='+service+'">Request this service ↗</a></div></div>';
  const firstSection = main.querySelector("section");
  if (firstSection) firstSection.insertAdjacentElement("afterend", bridge);
  else main.prepend(bridge);
});
