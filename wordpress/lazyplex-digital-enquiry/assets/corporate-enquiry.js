"use strict";
document.querySelectorAll('form[data-lp-email-enquiry]').forEach(form=>{
 const buttons=Array.from(form.querySelectorAll('button[type=submit]')),status=form.querySelector('[data-status]'),start=Date.now();let busy=false,done=false,uncertain=false,id='';
 buttons.forEach(b=>b.disabled=false);
 form.addEventListener('submit',async ev=>{
   ev.preventDefault();if(busy||done||uncertain||!form.reportValidity())return;
   const data=new FormData(form),value=k=>String(data.get(k)||'').trim(),wa=ev.submitter?.hasAttribute('data-wa');
   const payload=Object.fromEntries(['name','phone','email','company','industry','service','message','website','business_website','extra'].map(k=>[k,value(k)]));
   const qp=new URLSearchParams(window.location.search),safe=v=>/^[a-z0-9][a-z0-9_.-]{0,47}$/i.test(v||'')?v.toLowerCase():'';
   ['utm_source','utm_medium','utm_campaign','utm_term','utm_content'].forEach(k=>payload[k]=safe(qp.get(k)));
   payload.landing_page=window.location.pathname;
   try{payload.referrer=document.referrer?new URL(document.referrer).hostname:''}catch{payload.referrer=''}
   payload.consent_text_version='corporate-contact-v1';
   if(!id) id=Array.from(crypto.getRandomValues(new Uint8Array(16)),n=>n.toString(16).padStart(2,'0')).join('');
   busy=true;buttons.forEach(b=>b.disabled=true);status.textContent='Sending enquiry…';
   const ctl=new AbortController(),timer=setTimeout(()=>ctl.abort(),20000);
   try{
    const result=await fetch('/wp-json/lazyplex/v1/enquiry',{method:'POST',credentials:'same-origin',signal:ctl.signal,headers:{'Content-Type':'application/json'},body:JSON.stringify({...payload,consent:value('consent')==='yes',consent_to_contact:value('consent')==='yes',source:form.dataset.source,elapsed_ms:Date.now()-start,request_id:id})});
    const body=await result.json();
    if(!result.ok||body.accepted!==true||body.reference!==id){
      if(result.status===422){status.textContent='Please check your required fields and try again.';}
      else if(result.status===429){status.textContent='Please try later or contact us directly by email.';}
      else{uncertain=true;status.textContent='Email acceptance could not be confirmed (HTTP '+result.status+'). Contact us directly and mention reference '+id+'.';}
      return;
    }
    done=true;status.textContent='Enquiry accepted for email delivery. Reference: '+id+'.';
    if(wa) window.location.assign('https://wa.me/917257919567?text='+encodeURIComponent('Hi Lazy Plex, I submitted an enquiry on your website. Reference: '+id));
   }catch(e){uncertain=true;status.textContent='Email acceptance could not be confirmed. Contact us directly and mention reference '+id+'.';}
   finally{clearTimeout(timer);busy=false;if(!done&&!uncertain)buttons.forEach(b=>b.disabled=false);}
 });
});
