/* press-saves.cjs: opens a window by its button, fills it and presses its last button, for the saves `writes.mjs` names and the walk did not fill.
 * Every write is caught in the browser and never reaches the server. PORT=8562 TOKENS=tokens.json node press-saves.cjs ; the list is `jobs`: [address, words of the button, note]. */
const {chromium}=require('playwright');const fs=require('fs');
const tk=JSON.parse(fs.readFileSync(process.env.TOKENS ?? '/tmp/premier-v4/tmp/design/tokens.json','utf8')).owner;
const jobs=[['/legal/controls/internal_controls?entity=1','Edit|Change','Save'],['/legal/controls/privacy/requirements/39?entity=1','Record an assessment','Save'],['/legal/products/parties','Record a party','Save'],['/legal/entities/3/money?entity=3','Say what is expected|what is expected|expected','*'],['/legal/entities/3/money?entity=3','no longer|Stop expecting','*'],['/legal/entities/3/money?entity=3','gap|missing','*']];
(async()=>{const b=await chromium.launch();await Promise.all(jobs.map(async([a,w],i)=>{const c=await b.newContext({viewport:{width:1440,height:1000},bypassCSP:true,reducedMotion:'reduce'});
await c.addInitScript(t=>{sessionStorage.setItem('premier.token',t);localStorage.setItem('premier.locale','en')},typeof tk==='string'?tk:tk.token);
const p=await c.newPage();const out=[];await p.route('**/api/**',r=>{const q=r.request();if(q.method()==='GET'||/analytics|query|preview/.test(q.url()))return r.continue();out.push(q.method()+' '+new URL(q.url()).pathname+' '+(q.postData()||'').slice(0,160));return r.fulfill({status:200,contentType:'application/json',body:'{"data":{}}'})});
let log=[];try{await p.goto('http://127.0.0.1:' + (process.env.PORT ?? 8562)+a,{waitUntil:'networkidle',timeout:60000});await p.waitForTimeout(1500);
const names=(await p.locator('main button:visible').allInnerTexts()).map(x=>x.trim().replace(/\s+/g,' ')).filter(Boolean);
const B=p.locator('main button:visible').filter({hasText:new RegExp(w,'i')});log.push('buttons '+await B.count());
if(!await B.count()){log.push('all: '+[...new Set(names)].join(' | ').slice(0,900))}
else{await B.first().click();await p.waitForTimeout(1200);const D=p.locator('[role=dialog]:visible').last();log.push('dialog: '+(await D.innerText()).replace(/\s+/g,' ').slice(0,200));
for(let n=0;n<3&&!out.length;n++){for(const f of await D.locator('input:visible,textarea:visible,select:visible').all()){const t=await f.getAttribute('type'),role=await f.getAttribute('role'),tag=await f.evaluate(e=>e.tagName);try{if(tag==='SELECT'){if(!await f.inputValue()){const o=await f.locator('option').evaluateAll(x=>x.map(y=>y.value).filter(Boolean));if(o[0])await f.selectOption(o[0])}}
else if(['radio','checkbox'].includes(t)){if(n===1)await f.check({force:true})}else if(role!=='combobox'&&!await f.inputValue())await f.fill(t==='date'?'2026-12-01':t==='month'?'2026-02':t==='number'?'1':'Example')}catch{}}
for(const k of await D.locator('[role=combobox]:visible,button[aria-haspopup=listbox]:visible').all()){try{const v=(await k.innerText()).trim()||await k.inputValue().catch(()=>'');if(v&&!/choose|select/i.test(v))continue;await k.click();await p.waitForTimeout(500);await p.locator('[role=option]:visible').first().click({timeout:1500})}catch{await p.keyboard.press('ArrowDown').catch(()=>{})}}
await D.locator('button:visible').last().click().catch(()=>{});await p.waitForTimeout(1000)}
if(!out.length)log.push('left: '+(await D.innerText().catch(()=>'closed')).replace(/\s+/g,' ').slice(0,500)+' || buttons '+(await D.locator('button:visible').allInnerTexts()).join('|').replace(/\s+/g,' '))}
}catch(e){log.push('ERR '+e.message.slice(0,200))}
console.log('##',a,w,'\n  ',log.join('\n   '),'\n   SENT',out);await c.close()}));await b.close()})()
