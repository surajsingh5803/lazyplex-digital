import fs from 'node:fs';
const host='https://digital.lazyplex.com', image=host+'/assets/social-preview.png', alt='Lazy Plex Digital: digital marketing, SEO, ads and websites';
const urls=[...fs.readFileSync('sitemap.xml','utf8').matchAll(/<loc>([^<]+)<\/loc>/g)].map(x=>x[1]);
const esc=s=>s.replace(/&(?!(?:amp|quot|lt|gt|#\d+|#x[\da-f]+);)/gi,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
const dec=s=>s.replace(/&amp;/g,'&').replace(/&quot;/g,'"').replace(/&#39;|&apos;/g,"'").replace(/&lt;/g,'<').replace(/&gt;/g,'>');
const attr=(tag,k)=>tag.match(new RegExp('\\b'+k+'\\s*=\\s*(["\'])(.*?)\\1','i'))?.[2];
function meta(h,key,val,prop='name'){const t='<meta '+prop+'="'+key+'" content="'+esc(val)+'"/>';let found=false;h=h.replace(/<meta\b[^>]*>/gi,m=>{if(attr(m,prop)!==key)return m;if(found)return '';found=true;return t});return found?h:h.replace('</head>',t+'\n</head>')}
const map={
'how-to-choose-digital-marketing-agency':['How to Choose a Digital Marketing Agency | Lazy Plex','Compare digital marketing agencies using a practical checklist for scope, expertise, fees, reporting, ownership and measurable business outcomes.'],
'seo-vs-google-ads-vs-meta-ads-service-business':['SEO vs Google Ads vs Meta Ads for Businesses | Lazy Plex','Compare SEO, Google Ads and Meta Ads by buyer intent, cost, conversion goals and time horizon. Choose the right channel for your business.'],
'why-marketing-leads-not-converting':['Why Marketing Leads Are Not Converting | Lazy Plex','Diagnose why marketing leads fail to convert. Check targeting, enquiry quality, follow-up speed, landing pages, CRM and sales handoffs.'],
'healthcare-marketing-strategy-clinics-hospitals':['Healthcare Marketing Strategy for Clinics and Hospitals','Plan healthcare marketing around patient discovery, accurate service information, appointment enquiries, responsible advertising and measurement.'],
'real-estate-marketing-strategy-developers-site-visits':['Real Estate Marketing Strategy for Developers | Lazy Plex','Plan property marketing around qualified buyer enquiries, project landing pages, CRM follow-up, site visits and booking conversion.'],
'seo-ai-search-businesses-2026-guide':['SEO and AI Search Guide for Businesses | Lazy Plex','Understand SEO and AI search visibility, crawl access, useful content, credible sources and measurement without relying on ranking guarantees.'],
'how-to-measure-marketing-roi-leads-revenue':['How to Measure Marketing ROI, Leads and Revenue | Lazy Plex','Measure marketing ROI using campaign costs, qualified leads, customer acquisition cost, conversion rates and contribution margin.']};
let changed=0, articles=0;
for(const u of urls){
 const p=new URL(u).pathname.replace(/^\//,'')+'index.html';let h=fs.readFileSync(p,'utf8'),old=h;
 const article=p!=='insights/index.html'&&(p.startsWith('insights/')||p.includes('/insights/'));
 const slug=p.split('/').at(-2), m=p.startsWith('insights/')?map[slug]:null;
 if(m){h=h.replace(/<title>[\s\S]*?<\/title>/i,'<title>'+esc(m[0])+'</title>');h=meta(h,'description',m[1]);}
 const t=dec(h.match(/<title>([\s\S]*?)<\/title>/i)?.[1]||'');
 const d=dec(attr([...h.matchAll(/<meta\b[^>]*>/gi)].map(x=>x[0]).find(x=>attr(x,'name')==='description')||'','content')||'');
 if(!t||!d)throw Error('Missing metadata: '+p);
 for(const [k,v] of Object.entries({'og:type':article?'article':'website','og:title':t,'og:description':d,'og:url':u,'og:site_name':'Lazy Plex Digital','og:image':image,'og:image:width':'1200','og:image:height':'630','og:image:alt':alt}))h=meta(h,k,v,'property');
 for(const [k,v] of Object.entries({'twitter:card':'summary_large_image','twitter:title':t,'twitter:description':d,'twitter:image':image,'twitter:image:alt':alt}))h=meta(h,k,v);
 const headline=dec((h.match(/<h1\b[^>]*>([\s\S]*?)<\/h1>/i)?.[1]||t).replace(/<[^>]+>/g,' ').replace(/\s+/g,' ').trim());
 let hasArticle=false,hasService=false,hasBreadcrumb=false,hasPage=false,dates=[];
 h=h.replace(/<script[^>]*type=["']application\/ld\+json["'][^>]*>([\s\S]*?)<\/script>/gi,(match,s)=>{
 const j=JSON.parse(s);
 for(const n of [j,...(j['@graph']||[])]){
 if(n['@type']==='Service')hasService=true;
 if(n['@type']==='BreadcrumbList')hasBreadcrumb=true;
 if(n['@type']==='WebPage')hasPage=true;
 if(['BlogPosting','Article'].includes(n['@type'])){
 hasArticle=true;n.image=image;
 if(n.author?.['@type']==='Organization')n.author.url=host+'/editorial/';
 if(n.datePublished)dates.push(['Published',n.datePublished]);
 if(m)n.dateModified='2026-12-11';
 if(n.dateModified)dates.push(['Updated',n.dateModified]);
 }
 if(n['@type']==='WebPage'&&p==='locations/patna/index.html')n.name=t;
 }return match.replace(s,JSON.stringify(j));
 });
 const graph=[];
 if(article){articles++;
 if(!hasArticle){const n={'@type':'Article',headline,description:d,url:u,mainEntityOfPage:u,image,author:{'@type':'Organization',name:'Lazy Plex Digital',url:host+'/editorial/'},publisher:{'@type':'Organization',name:'Lazy Plex Digital',url:host+'/'}};if(m){n.dateModified='2026-12-11';dates.push(['Updated','2026-12-11']);}graph.push(n);}
 let by='By <a href="/editorial/">Lazy Plex Digital editorial team</a> · Founder profile: <a href="/about/">Suraj Kumar</a>';
 for(const [label,date] of dates)if(/^\d{4}-\d{2}-\d{2}$/.test(date))by+=' · '+label+' <time datetime="'+date+'">'+date+'</time>';
 if(h.includes('Lazy Plex Digital editorial team · Practical decision guide'))h=h.replace('Lazy Plex Digital editorial team · Practical decision guide',by);
 else if(!h.includes('Founder profile: <a href="/about/">Suraj Kumar</a>')&&!h.includes('Founder and business profile: <a href="/about/">Suraj Kumar</a>'))h=h.replace(/<article\b[^>]*>/i,x=>x+'<p class="lp-guide-byline">'+by+'</p>');
 }
 if(!hasService&&/^services\/[^/]+\/index\.html$/.test(p))graph.push({'@type':'Service',name:headline,serviceType:headline,url:u,provider:{'@type':'Organization',name:'Lazy Plex Digital',url:host+'/'},areaServed:{'@type':'Country',name:'India'}});
 if(!hasPage&&!article&&p!=='index.html')graph.push({'@type':'WebPage',name:t,description:d,url:u});
 if(!hasBreadcrumb&&p!=='index.html'){const crumbs=[{'@type':'ListItem',position:1,name:'Home',item:host+'/'}];const seg=new URL(u).pathname.split('/').filter(Boolean);if(seg.length>1&&['services','industries','insights','tools'].includes(seg[0]))crumbs.push({'@type':'ListItem',position:2,name:seg[0][0].toUpperCase()+seg[0].slice(1),item:host+'/'+seg[0]+'/'});crumbs.push({'@type':'ListItem',position:crumbs.length+1,name:headline,item:u});graph.push({'@type':'BreadcrumbList',itemListElement:crumbs});}
 if(graph.length)h=h.replace('</head>','<script type="application/ld+json">'+JSON.stringify({'@context':'https://schema.org','@graph':graph})+'</script></head>');
 // Add differentiated resources without publishing unvalidated thin location pages.
 if(p==='locations/patna/index.html'&&!h.includes('id="patna-sector-planning"'))h=h.replace('</article>','<section class="seo-section" id="patna-sector-planning"><h2>Digital marketing for hospitals, property developers and coaching institutes in Patna</h2><h3>Hospitals and clinics</h3><p>Build accurate speciality and doctor pages, distinguish appointment requests from completed appointments, and ensure local search details reflect real patient-facing locations. Do not collect sensitive patient information in advertising forms. Explore <a href="/industries/healthcare/hospital-seo/">hospital SEO services</a> and our <a href="/industries/healthcare/insights/healthcare-seo-pricing-india/">healthcare SEO pricing guide</a>.</p><h3>Residential developers</h3><p>Use project-specific pages with verified location, price guidance and applicable registration disclosures. Segment enquiries by buyer budget, location preference and intended purchase timeframe, then track attended site visits rather than only form fills. Explore <a href="/industries/real-estate/lead-generation/">developer lead generation</a> and the <a href="/tools/real-estate-lead-funnel-calculator/">property lead funnel calculator</a>.</p><h3>Coaching institutes</h3><p>Publish programme eligibility, fee structure, schedules and genuine admissions information. Separate course enquiries from qualified applicants and paid enrolments. Explore <a href="/industries/education/">education marketing</a>.</p></section></article>');
 if(p==='pricing/index.html'&&!h.includes('id="seo-cost-india"'))h=h.replace('</main>','<section class="section section-light" id="seo-cost-india"><div class="container narrow"><h2>How much does SEO cost in India?</h2><p>Lazy Plex lists monthly SEO management from ₹19,999 for up to five existing pages, ₹34,999 for up to twelve, and ₹59,999 for up to twenty-five. Local SEO starts at ₹7,999 for one eligible location. These are our published starting fees, not an industry-wide price survey. Confirm the scope, taxes, content production, technical implementation and third-party costs before agreeing a quote.</p><p><a href="#service-seo">Compare SEO tiers</a> · <a href="#service-local">Compare local SEO tiers</a> · <a href="/services/search-engine-optimisation/">SEO service details</a></p></div></section></main>');
 const downloads={'industries/healthcare/hospital-seo/index.html':['clinic-enquiry-checklist.csv','Clinic enquiry and SEO checklist'],'industries/real-estate/lead-generation/index.html':['property-enquiry-checklist.csv','Property enquiry and site-visit checklist']};
 if(downloads[p]&&!h.includes('/assets/'+downloads[p][0]))h=h.replace('</main>','<section class="section section-light"><div class="container narrow"><h2>Download a practical checklist</h2><p>Use this free spreadsheet-ready checklist to audit your existing enquiry process. No personal data is required.</p><a href="/assets/'+downloads[p][0]+'" download>'+downloads[p][1]+' (CSV)</a></div></section></main>');
 if(h!==old){fs.writeFileSync(p,h);changed++;}
}
console.log('SEO audit applied: '+urls.length+' sitemap pages; '+articles+' guides; '+changed+' files updated.');
