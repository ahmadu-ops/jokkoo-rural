import {addKey} from './collector.js';
const $=s=>document.querySelector(s), sleep=ms=>new Promise(r=>setTimeout(r,ms));
const esc=s=>String(s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const S={cfg:{ussdCode:'*123#',ivrNumber:'1234',smsShortcode:'JOKKOO'},relais:[],phone:null,name:'',screen:'home',dial:'',
  inbox:[],lastId:0,loaded:false,ussd:null,call:null,polling:false};
const fail=j=>Object.assign(new Error(j.message||'Erreur'),{code:j.code||'ERREUR_BACKEND'});
async function api(p,o={}){
  const init={method:o.raw!==undefined||o.body!==undefined?'POST':'GET'};
  if(o.raw!==undefined){init.body=o.raw;init.headers={'Content-Type':o.type||'application/octet-stream'};}
  else if(o.body!==undefined){init.body=JSON.stringify(o.body);init.headers={'Content-Type':'application/json'};}
  let r; try{r=await fetch('/sim'+p,init);}catch{throw fail({message:'Simulateur injoignable',code:'BACKEND_INJOIGNABLE'});}
  const j=await r.json().catch(()=>({})); if(!r.ok) throw fail(j); return j;
}
// --- état réseau / erreurs
function banner(m){const b=$('#banner');b.hidden=!m;b.textContent=m||'';}
function setNet(ok){$('#net').textContent=ok?'Jokkoo Réseau':'Aucun réseau';}
function handle(e){banner(e.message);if(e.code==='BACKEND_INJOIGNABLE')setNet(false);}
const tmp=m=>{banner(m);setTimeout(()=>banner(''),3000);};
const need=()=>S.phone?true:(tmp('Choisissez d\'abord un téléphone'),false);
// --- écrans
function go(s){
  if(S.screen==='messages'&&s!=='messages') S.inbox.forEach(m=>m.read=true);
  S.screen=s; const v=$('#view');
  if(s==='home') v.innerHTML=`<div class="bar">Accueil</div><div class="menu">
   <button data-go="messages">✉ Messages <b class="pill" id="pill"></b></button>
   <button data-go="ussd">☎ Menu USSD <small>${esc(S.cfg.ussdCode)}</small></button>
   <button data-go="call">📞 Appeler <small>${esc(S.cfg.ivrNumber)}</small></button></div>
   <div class="dial"><span id="dial">${esc(S.dial)}</span><button id="del">⌫</button></div>`;
  if(s==='messages') v.innerHTML=`<div class="bar">Messages <span class="muted">${esc(S.cfg.smsShortcode)}</span></div><div id="inbox"></div>
   <form id="smsf"><textarea id="smst" rows="2" placeholder="Écrire à ${esc(S.cfg.smsShortcode)}"></textarea><button>Envoyer</button></form>
   <div id="smsstat" class="muted"></div><button class="mini" id="back">← Retour</button>`;
  if(s==='ussd') v.innerHTML=`<div class="bar">USSD</div><pre id="ut"></pre>
   <form id="uf"><input id="ui" inputmode="tel" autocomplete="off" placeholder="Votre choix"><button>Envoyer</button><button type="button" id="uc" class="mini">Annuler</button></form>`;
  if(s==='call') v.innerHTML=`<div class="bar">Appel <span id="dur">0:00</span></div><div id="lines"></div><div id="cdig" class="muted"></div>
   <div id="rec" hidden><button class="prim" id="recgo">🎙 Enregistrer</button> <button class="mini" id="recsim">Simuler un enregistrement</button></div>`;
  refreshBadge(); if(s==='messages')renderInbox();
}
const refreshBadge=()=>{const n=S.inbox.filter(m=>!m.read).length;const p=$('#pill');if(p)p.textContent=n||'';};
const hm=d=>{try{return new Date(d).toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'});}catch{return '';}};
function renderInbox(){const b=$('#inbox');if(!b)return;
  b.innerHTML=S.inbox.length?S.inbox.map(m=>`<div class="msg ${m.read?'':'u'}"><small>${hm(m.date)}</small>${esc(m.texte)}</div>`).join(''):'<div class="muted">Aucun message</div>';}
function notify(m){
  const n=$('#notif');n.hidden=false;n.textContent='✉ '+m.texte.slice(0,80);n.onclick=()=>{n.hidden=true;go('messages');};
  setTimeout(()=>n.hidden=true,4000); const p=$('#phone');p.classList.remove('shake');void p.offsetWidth;p.classList.add('shake');
  try{navigator.vibrate&&navigator.vibrate(200);}catch{}
}
// --- téléphone choisi
function setPhone(phone,name){
  S.phone=phone;S.name=name||phone;S.inbox=[];S.lastId=0;S.loaded=false;S.dial='';
  try{localStorage.setItem('jk.phone',JSON.stringify({phone,name}));}catch{}
  $('#who').textContent=`${S.name} · ${phone}`; renderList(); go('home'); poll();
}
function renderList(){
  const q=$('#q').value.toLowerCase();
  $('#list').innerHTML=S.relais.filter(r=>(r.nom_relais+r.telephone+r.code_village+r.id_relais).toLowerCase().includes(q))
   .map(r=>`<button data-p="${r.telephone}" class="${r.telephone===S.phone?'on':''}">${esc(r.nom_relais)}<br><small>${r.id_relais} · ${r.telephone} · ${r.code_village}</small></button>`).join('')||'<div class="muted">Aucun relais</div>';
}
// --- SMS reçus (outbox)
async function poll(){
  if(!S.phone||S.polling)return; S.polling=true; const ph=S.phone;
  try{
    const j=await api(`/outbox?phone=${ph}&since_id=${S.lastId}`); if(ph!==S.phone)return;
    (j.data||[]).forEach(m=>{S.lastId=Math.max(S.lastId,m.id);S.inbox.unshift({...m,read:!S.loaded});if(S.loaded)notify(m);});
    S.loaded=true; setNet(true); refreshBadge(); if(S.screen==='messages')renderInbox();
  }catch(e){handle(e);} finally{S.polling=false;}
}
async function sendSms(text){
  if(!need()||!text.trim())return; if(S.screen!=='messages')go('messages');
  const st=$('#smsstat'); st.textContent='envoi…'; const slow=setTimeout(()=>st.textContent='Le serveur met du temps à répondre…',8000);
  try{await api('/sms',{body:{from:S.phone,text}});st.textContent='';banner('');}catch(e){handle(e);st.textContent='Échec de l\'envoi';}
  clearTimeout(slow); await poll();
}
// --- USSD
function ussdShow(j){
  S.ussd=j; const t=$('#ut'); if(!t)return; t.textContent=(j.expired?'Session expirée, nouvelle session.\n':'')+j.body;
  const f=$('#uf'); if(j.type==='END'){f.innerHTML='<button type="button" class="mini" id="uc">Fermer</button>';poll();} else {const i=$('#ui');if(i){i.value='';}}
}
async function ussdStart(){
  if(!need())return; go('ussd'); $('#ut').textContent='Connexion…';
  try{ussdShow(await api('/ussd/start',{body:{phone:S.phone}}));banner('');}catch(e){handle(e);go('home');}
}
async function ussdReply(input){
  if(!S.ussd||S.ussd.type==='END'||!input)return; $('#ut').textContent+='\n…';
  try{ussdShow(await api('/ussd/reply',{body:{sessionId:S.ussd.sessionId,input}}));}catch(e){handle(e);}
}
async function ussdCancel(){const s=S.ussd;S.ussd=null;if(s&&s.type!=='END')api('/ussd/cancel',{body:{sessionId:s.sessionId}}).catch(()=>{});go('home');poll();}
// --- appel à touches
const fmt=s=>`${Math.floor(s/60)}:${String(s%60).padStart(2,'0')}`;
function speak(t){try{const u=new SpeechSynthesisUtterance(t);u.lang='fr-FR';speechSynthesis.speak(u);}catch{}}
function line(t){const l=$('#lines');if(l){l.insertAdjacentHTML('beforeend',`<div class="msg">${esc(t)}</div>`);l.scrollIntoView({block:'end'});}}
async function play(key,texte){
  line(texte||key);
  try{const r=await fetch(`audio/${key}.mp3`,{method:'HEAD'});if(r.ok){new Audio(`audio/${key}.mp3`).play().catch(()=>speak(texte));return;}}catch{}
  speak(texte);
}
async function callStart(){
  if(!need())return; go('call');
  const c=S.call={ended:false,t0:Date.now(),collect:null,digits:'',timer:null};
  c.tick=setInterval(()=>{const d=$('#dur');if(d)d.textContent=fmt(Math.floor((Date.now()-c.t0)/1000));},1000);
  try{const j=await api('/voice/start',{body:{phone:S.phone}});c.id=j.callId;banner('');await run(j.actions);}catch(e){handle(e);endCall();}
}
async function run(actions){
  const c=S.call; if(!c)return;
  for(const a of actions){
    if(a.play) await play(a.play,a.texte); else if(a.say){line(a.say);speak(a.say);}
    else if(a.collect){c.collect={max:a.collect.max_digits||1};c.digits='';arm(a.collect.timeout||8);c.rec=false;showRec(false);}
    else if(a.record){c.collect=null;clearTimeout(c.timer);showRec(true);c.recMax=setTimeout(()=>recStop(),(a.record.max_seconds||30)*1000);}
    else if(a.hangup){endCall();return;}
  }
}
const arm=t=>{const c=S.call;clearTimeout(c.timer);c.timer=setTimeout(()=>send('/voice/silence',{}),t*1000);};
function showRec(on){const r=$('#rec');if(r)r.hidden=!on;}
async function send(p,body){
  const c=S.call; if(!c||c.ended||c.busy)return; c.busy=true; clearTimeout(c.timer); c.collect=null;
  try{const j=await api(p,{body:{callId:c.id,...body}});c.busy=false;await run(j.actions);}
  catch(e){c.busy=false;handle(e);endCall();}
}
function callKey(k){const c=S.call;if(!c||c.ended||!c.collect)return;
  const r=addKey(c.digits,k,c.collect.max);c.digits=r.digits;const d=$('#cdig');if(d)d.textContent='Touches : '+c.digits;
  if(r.done) send(r.digits?'/voice/digits':'/voice/silence',r.digits?{digits:r.digits}:{}); else arm(8);}
function endCall(){const c=S.call;if(!c||c.ended)return;c.ended=true;clearTimeout(c.timer);clearTimeout(c.recMax);clearInterval(c.tick);showRec(false);line('Appel terminé');poll();}
async function hangup(){const c=S.call;if(c){if(!c.ended){endCall();api('/voice/hangup',{body:{callId:c.id}}).catch(()=>{});}S.call=null;}go('home');}
let mr=null,chunks=[];
async function recStart(){
  const b=$('#recgo');
  if(mr){return recStop();}
  try{const st=await navigator.mediaDevices.getUserMedia({audio:true});mr=new MediaRecorder(st);chunks=[];
    mr.ondataavailable=e=>chunks.push(e.data);
    mr.onstop=()=>{st.getTracks().forEach(t=>t.stop());const m=mr.mimeType||'audio/webm';mr=null;recSend(new Blob(chunks,{type:m}),false);};
    mr.start();b.textContent='⏹ Arrêter et envoyer';
  }catch{line('Micro indisponible (HTTPS requis sur téléphone) : utilisez « Simuler un enregistrement ».');}
}
function recStop(){if(mr&&mr.state!=='inactive')mr.stop();}
async function recSend(blob,sim){
  const c=S.call;if(!c||c.ended)return;clearTimeout(c.recMax);showRec(false);
  try{const j=await api(`/voice/recording?callId=${c.id}${sim?'&simulated=1':''}`,{raw:blob||'',type:blob?.type||'text/plain'});await run(j.actions);}catch(e){handle(e);endCall();}
}
// --- clavier
function pressKey(k){
  if(S.screen==='home'&&S.dial.length<14){S.dial+=k;$('#dial').textContent=S.dial;}
  else if(S.screen==='ussd'){const i=$('#ui');if(i)i.value+=k;}
  else if(S.screen==='call')callKey(k);
}
function dialCall(){
  if(S.screen==='home'){
    if(S.dial===S.cfg.ussdCode){S.dial='';ussdStart();} else if(S.dial===S.cfg.ivrNumber){S.dial='';callStart();}
    else if(S.dial)tmp('Numéro non pris en charge');
  } else if(S.screen==='ussd'){const i=$('#ui');if(i)ussdReply(i.value);}
}
const redKey=()=>S.screen==='ussd'?ussdCancel():S.screen==='call'?hangup():go('home');
document.addEventListener('click',e=>{
  const t=e.target.closest('button');if(!t)return;
  if(t.dataset.k)return pressKey(t.dataset.k);
  if(t.id==='callbtn')return dialCall(); if(t.id==='hangbtn')return redKey();
  if(t.dataset.go==='messages'){if(need())go('messages');} else if(t.dataset.go==='ussd')ussdStart(); else if(t.dataset.go==='call')callStart();
  else if(t.id==='del'){S.dial=S.dial.slice(0,-1);$('#dial').textContent=S.dial;}
  else if(t.id==='back')go('home'); else if(t.id==='uc')ussdCancel();
  else if(t.id==='recgo')recStart(); else if(t.id==='recsim')recSend(null,true);
  else if(t.dataset.p){const r=S.relais.find(x=>x.telephone===t.dataset.p);setPhone(r.telephone,r.nom_relais);}
});
document.addEventListener('submit',e=>{e.preventDefault();
  if(e.target.id==='smsf'){const t=$('#smst');const v=t.value;t.value='';sendSms(v);}
  else if(e.target.id==='uf')ussdReply($('#ui').value);
  else if(e.target.id==='free'){const n=$('#num').value.replace(/\D/g,'');if(n)setPhone(n,'Numéro saisi');}
});
document.addEventListener('keydown',e=>{
  const typing=/INPUT|TEXTAREA/.test(document.activeElement.tagName);
  if(e.key==='Escape')return redKey();
  if(typing)return;
  if(/^[0-9*#]$/.test(e.key))pressKey(e.key); else if(e.key==='Enter')dialCall();
  else if(e.key==='Backspace'&&S.screen==='home'){S.dial=S.dial.slice(0,-1);$('#dial').textContent=S.dial;}
});
$('#q').oninput=renderList; $('#unk').onclick=()=>setPhone('22100999999','Numéro inconnu');
// --- scénarios
const step=t=>$('#scn').textContent=t;
const asR=id=>{const r=S.relais.find(x=>x.id_relais===id);if(!r){tmp('Relais '+id+' introuvable');return false;}setPhone(r.telephone,r.nom_relais);return true;};
async function ussdAuto(ch){
  step(`étape 1/${ch.length+1} : ouverture du menu`);await ussdStart();
  for(let i=0;i<ch.length;i++){await sleep(600);step(`étape ${i+2}/${ch.length+1} : choix ${ch[i]}`);await ussdReply(ch[i]);}
  step('terminé');
}
const smsSc=(id,txt)=>async()=>{if(asR(id)){step('envoi du SMS…');go('messages');await sendSms(txt);step('terminé');}};
const SC=[
 ['Panne de forage à Arwal (USSD)',async()=>{if(asR('R-001'))await ussdAuto(['3','1','1']);}],
 ['SMS : forage en panne (français)',smsSc('R-001','Le forage est en panne depuis ce matin')],
 ['SMS wolof 1 (à valider)',smsSc('R-001','Forage bi yàqu na, ndox amul.')],
 ['SMS wolof 2 (à valider)',smsSc('R-001','Doom juddu na tay ci sunu kër.')],
 ['SMS wolof 3 (à valider)',smsSc('R-001','Boroom kër gi faatu na.')],
 ['SMS peu clair',smsSc('R-001','Il y a un problème au village')],
 ['Naissance (USSD)',async()=>{if(asR('R-001'))await ussdAuto(['1']);}],
 ['Suivi d\'un dossier (SMS)',smsSc('R-012','SUIVI P-0001')],
 ['Numéro inconnu (USSD)',async()=>{setPhone('22100999999','Numéro inconnu');await ussdAuto([]);}],
 ['Message vocal (appel)',async()=>{if(!asR('R-001'))return;step('étape 1/3 : appel');await callStart();await sleep(1500);
   step('étape 2/3 : touche 5');await send('/voice/digits',{digits:'5'});await sleep(1500);step('étape 3/3 : enregistrement simulé');await recSend(null,true);step('terminé');}]
];
$('#sc').innerHTML=SC.map((s,i)=>`<button data-sc="${i}">${s[0]}</button>`).join('');
$('#sc').onclick=e=>{const i=e.target.dataset.sc;if(i!==undefined)SC[i][1]();};
// --- journal
async function journal(){
  if(!$('#jd').open)return;
  try{const j=await api('/journal');$('#jr').innerHTML=j.map(x=>`<div class="jr"><b>${x.type}</b> ${x.status} · ${x.ms} ms · ${hm(x.t)}<code>→ ${esc(x.req)}</code><code>← ${esc(x.res)}</code></div>`).join('')||'Vide';}catch{}
}
// --- démarrage
async function health(){try{const h=await api('/health');setNet(h.ok);if(h.ok)banner('');}catch(e){handle(e);}}
(async()=>{
  const tick=()=>$('#clock').textContent=new Date().toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'});tick();setInterval(tick,20000);
  try{S.cfg=await api('/config');}catch{}
  go('home'); await health();
  try{S.relais=(await api('/relais')).data||[];}catch(e){handle(e);} renderList();
  try{const p=JSON.parse(localStorage.getItem('jk.phone')||'null');if(p)setPhone(p.phone,p.name);}catch{}
  setInterval(poll,3000);setInterval(health,10000);setInterval(journal,3000);
})();
