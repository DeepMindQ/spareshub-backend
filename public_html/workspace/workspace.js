'use strict';
const view = document.querySelector('#view');
const notice = document.querySelector('#notice');
const tokenKey = 'fixit_workspace_session';
const escape = value => String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
async function request(path, body) {
  const headers = {'Content-Type':'application/json'};
  const token = sessionStorage.getItem(tokenKey);
  if (token) headers.Authorization = 'Bearer '+token;
  const response = await fetch('../api/index.php?r='+encodeURIComponent(path), {headers,method:body?'POST':'GET',body:body?JSON.stringify(body):undefined});
  const data = await response.json();
  if (response.status === 401) { sessionStorage.removeItem(tokenKey); login(); }
  if (!response.ok || !data.ok) throw Error(String(data.error || 'Request failed').replaceAll('_',' '));
  return data;
}
const field=(key,label,type='text',extra='')=>`<label>${label}<input name="${key}" type="${type}" required ${extra}></label>`;
const hidden=(k,v)=>`<input type="hidden" name="${k}" value="${escape(v)}">`;
const select=(k,label,options,selected)=>`<label>${label}<select required name="${k}">${options.map(([v,t])=>`<option value="${escape(v)}" ${String(v)===String(selected)?'selected':''}>${escape(t)}</option>`).join('')}</select></label>`;
const form=(op,fields,label)=>`<form data-op="${op}">${fields}<button>${label}</button></form>`;
const section=(label,html)=>`<section><h2>${label}</h2>${html}</section>`;
const list=(items,fn)=>items.length?items.map(fn).join(''):'<p>None to display.</p>';
const roles=[['catalog','Catalogue reviewer'],['dispatch','Dispatch'],['finance','Finance']];
function login(){
  const credentials=field('email','Email','email')+field('password','Password','password');
  view.innerHTML='<div class="grid">'+section('Sign in',form('login',credentials,'Sign in'))+
    section('Dealer application',form('apply',field('name','Business name')+field('city','City')+field('pickup','Pickup address with PIN code')+field('email','Email','email')+field('password','Password (12–72 characters)','password','minlength="12" maxlength="72"'),'Apply'))+'</div>';
}
function decision(op,id){
  return form(op,hidden('id',id)+'<button name="decision" value="approved">Approve</button>'+'<button name="decision" value="rejected">Reject</button>','').replace('<button></button>','');
}
async function render(){
  if(!sessionStorage.getItem(tokenKey)){login();return;}
  const d=await request('workspace/overview');
  let html='<button id="signout">Sign out</button>';
  if(d.team){
    html+=section('Create employee',form('employee',field('name','Name')+field('email','Work email','email')+field('password','Initial password','password','minlength="12"')+select('role','Role',roles),'Create employee'));
    html+=section('Employee access',list(d.team,p=>'<article><strong>'+escape(p.name)+'</strong> · '+escape(p.email)+form('access',hidden('id',p.id)+select('role','Role',roles,p.role)+select('active','Access',[[1,'Active'],[0,'Disabled']],p.is_active),'Save access')+'</article>'));
    html+=section('Dealer applications',list(d.applications,a=>'<article><strong>'+escape(a.business)+'</strong><p>'+escape(a.city)+' · '+escape(a.pickup)+'</p>'+decision('dealer_review',a.user_id)+'</article>'));
  }
  if(d.application)html+=section(escape(d.application.business),'Application: '+escape(d.application.state));
  if(d.parts?.length)html+=section('Submit an offer',form('submit',select('part_id','Master part',d.parts.map(p=>[p.id,p.name+' · '+p.oem]))+select('cond','Condition',['OEM','OES','REFA','REFB','RPR','SAL'].map(x=>[x,x]))+field('price','Unit price (INR)','number','min="0.01" step="0.01"')+field('stock','Units available','number','min="1"'),'Submit for review'));
  if(d.reviews)html+=section(d.role==='dealer'?'My submitted offers':'Listing approvals',list(d.reviews,r=>'<article><strong>'+escape(r.part)+'</strong><p>'+escape(r.business||'')+' · '+escape(r.cond)+' · ₹'+escape(r.price)+' · '+escape(r.stock)+' units · '+escape(r.state)+'</p>'+(d.role==='dealer'?'':decision('listing_review',r.id))+'</article>'));
  if(d.inventory){
    const operation=(offer,action,fields,label)=>form('inventory',hidden('offer_id',offer.id)+hidden('action',action)+hidden('request_id',crypto.randomUUID().replaceAll('-',''))+fields,label);
    html+=section('Published inventory',list(d.inventory,o=>'<article><strong>'+escape(o.name)+'</strong><p>'+escape(o.oem)+' · ₹'+escape(o.price)+' · '+escape(o.stock)+' available · '+(Number(o.paused)?'Paused':'On sale')+'</p>'+
      operation(o,'replenish',field('quantity','Additional units','number','min="1" max="100000"'),'Add stock')+
      operation(o,Number(o.paused)?'resume':'pause','',Number(o.paused)?'Resume sales':'Pause sales')+
      form('request_price',hidden('offer_id',o.id)+field('price','Proposed price (INR)','number','min="0.01" step="0.01"'),'Submit price for approval')+'</article>'));
    html+=section('Request a master part',form('request_master',field('part_name','Part name')+field('oem','OEM number')+field('fitment','Vehicle fitment details'),'Submit catalogue request'));
    html+=section('Recent stock activity',list(d.activity,a=>'<p>'+escape(a.created_at)+' · '+escape(a.name)+' · '+escape(a.action)+(a.action==='replenish'?' +'+escape(a.amount):'')+'</p>'));
  }
  if(d.changes)html+=section('Catalogue requests and decisions',list(d.changes,r=>{
    const summary=r.kind==='master'?escape(r.part_name)+' · '+escape(r.oem)+' · '+escape(r.fitment):escape(r.offer_name)+' · ₹'+escape(r.old_price)+' → ₹'+escape(r.new_price);
    const review=r.state==='pending'&&d.role!=='dealer'?'<form data-op="review_change">'+hidden('id',r.id)+(r.kind==='master'?'<label>Active master part ID for approval<input name="linked_part"></label>':'')+'<button name="decision" value="approved">Approve</button><button name="decision" value="rejected">Reject</button></form>':'';
    return '<article><strong>'+summary+'</strong><p>'+escape(r.business)+' · '+escape(r.state)+(r.linked_part?' · Part '+escape(r.linked_part):'')+'</p>'+review+'</article>';
  }));
  if(d.queue)html+=section('Paid fulfilment queue',list(d.queue,o=>'<p>'+escape(o.order_no)+' · '+escape(o.order_status)+'</p>'));
  if(d.payments)html+=section('Payment register',list(d.payments,o=>'<p>'+escape(o.order_no)+' · ₹'+escape(o.total)+' · '+escape(o.payment_status)+'</p>'));
  view.innerHTML=html;
}
view.addEventListener('click',e=>{if(e.target.id==='signout'){sessionStorage.removeItem(tokenKey);notice.textContent='';login();}});
view.addEventListener('submit',async e=>{
  e.preventDefault();const f=e.target,op=f.dataset.op,button=e.submitter;
  const data=Object.fromEntries(new FormData(f));if(button?.name)data[button.name]=button.value;
  if(button)button.disabled=true;
  try{
    if(op==='login'){
      const result=await request('auth/login',{login:data.email,password:data.password});
      sessionStorage.setItem(tokenKey,result.token);notice.textContent='';
    }else{
      await request('workspace/'+op,data);
      notice.textContent=op==='apply'?'Application received. Sign in to check approval status.':'Saved.';
    }
    await render();
  }catch(err){notice.textContent=err.message;}finally{if(button)button.disabled=false;}
});
render().catch(err=>{notice.textContent=err.message;});
