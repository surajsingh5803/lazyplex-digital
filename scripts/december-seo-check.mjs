
import fs from 'node:fs';
import assert from 'node:assert/strict';
const host='https://digital.lazyplex.com', image=host+'/assets/social-preview.png';
const urls=[...fs.readFileSync('sitemap.xml','utf8').matchAll(/<loc>([^<]+)<\/loc>/g)].map(x=>x[1]);
const attr=(t,k)=>t.match(new RegExp('\\b'+k+'\\s*=\\s*(["\'])(.*?)\\1','i'))?.[2];
const decode=s=>s.replace(/&amp;/g,'&').replace(/&quot;/g,'"').replace(/&#39;|&apos;/g,"'").replace(/&lt;/g,'<').replace(/&gt;/g,'>');
const png=fs.readFileSync('assets/social-preview.png');
assert.equal(png.subarray(1,4).toString(),'PNG');assert.equal(png.readUInt32BE(16),1200);assert.equal(png.readUInt32BE(20),630);
let guides=0;
for(const url of urls){
 const p=new URL(url).pathname.replace(/^\//,'')+'index.html',h=fs.readFileSync(p,'utf8');
 const tags=[...h.matchAll(/<meta\b[^>]*>/gi)].map(x=>x[0]);
 const get=(key,kind='name')=>{const matches=tags.filter(x=>attr(x,kind)===key);assert.equal(matches.length,1,p+' '+key);return decode(attr(matches[0],'content')||'');};
 const t=decode(h.match(/<title>([\s\S]*?)<\/title>/i)[1]),d=get('description');
 assert.equal(get('og:title','property'),t,p);assert.equal(get('og:description','property'),d,p);assert.equal(get('og:url','property'),url,p);assert.equal(get('og:image','property'),image,p);assert.equal(get('twitter:image'),image,p);assert.equal(get('twitter:card'),'summary_large_image',p);assert.equal(get('twitter:title'),t,p);assert.equal(get('twitter:description'),d,p);
 if(p!=='insights/index.html'&&(p.startsWith('insights/')||p.includes('/insights/'))){guides++;assert.match(h,/href="\/editorial\/"/,p);assert.match(h,/href="\/about\/"/,p);assert.match(h,/"@type"\s*:\s*"(?:Article|BlogPosting)"/,p);}
}
const budget=fs.readFileSync('insights/small-business-digital-marketing-budget-india/index.html','utf8');assert.ok(!budget.match(/<meta[^>]*there is no honest["']/));assert.match(budget,/Illustrative monthly allocation/);
assert.match(fs.readFileSync('index.html','utf8'),/<h1 id="hero-title">Digital marketing agency in India/);
console.log('December SEO checks passed for '+urls.length+' sitemap pages and '+guides+' guides.');
