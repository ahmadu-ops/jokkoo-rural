import express from 'express';
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import {fileURLToPath} from 'node:url';
const here=path.dirname(fileURLToPath(import.meta.url));

// Erreur du backend, avec le code renvoyé au navigateur
export class BackendError extends Error{
  constructor(status,message){
    super(message||'Erreur du backend'); this.status=status;
    this.code=status===0?'BACKEND_INJOIGNABLE':status===401?'SECRET_INVALIDE':status===429?'TROP_DE_REQUETES':'ERREUR_BACKEND';
  }
}
// « CON texte » / « END texte » (retours à la ligne conservés)
export function parseUssd(raw){
  const m=/^(CON|END)(?: ([\s\S]*)|$)/.exec(String(raw));
  return m?{type:m[1],body:m[2]??''}:{type:'END',body:String(raw)};
}
// Client du backend : ajoute le secret, mesure, journalise (secret masqué)
export function createBackend({url,secret,fetchImpl=fetch,timeout=30000}){
  const journal=[];
  const scrub=s=>secret?String(s).split(secret).join('***'):String(s);
  async function call(type,method,p,{json,form,quietEmpty}={}){
    const t0=Date.now(), headers={'X-Webhook-Secret':secret}; let body;
    if(json){headers['Content-Type']='application/json';body=JSON.stringify(json);}
    else if(form){headers['Content-Type']='application/x-www-form-urlencoded';body=new URLSearchParams(form).toString();}
    const ac=new AbortController(), to=setTimeout(()=>ac.abort(),timeout);
    const entry={t:new Date().toISOString(),type,req:scrub(JSON.stringify(json||form||{})),status:0,res:'',ms:0};
    let skip=false;
    try{
      let r; try{ r=await fetchImpl(url+p,{method,headers,body,signal:ac.signal}); }
      catch(e){ entry.res='Injoignable'; throw new BackendError(0,'Backend injoignable'); }
      const txt=await r.text(); entry.status=r.status; entry.res=scrub(txt).slice(0,300);
      if(quietEmpty&&r.ok&&/"data"\s*:\s*\[\s*\]/.test(txt)) skip=true;
      if(!r.ok){
        let j={}; try{j=JSON.parse(txt);}catch{}
        const msg=r.status===401?'Secret de webhook invalide : vérifier WEBHOOK_SECRET':r.status===429?'Trop de requêtes, patientez':(j.message||'Erreur du backend');
        throw new BackendError(r.status,scrub(msg));
      }
      return {text:txt,json:()=>JSON.parse(txt)};
    }finally{
      clearTimeout(to); entry.ms=Date.now()-t0;
      if(!skip){journal.push(entry); if(journal.length>200) journal.shift();}
    }
  }
  return {call,journal,scrub};
}

export function createApp({backendUrl,secret,fetchImpl,config,recordingsDir=path.join(here,'recordings'),timeout}){
  const be=createBackend({url:backendUrl,secret,fetchImpl,timeout});
  const app=express(), ussd=new Map(), calls=new Map();
  const h=fn=>async(req,res)=>{
    try{ res.json(await fn(req)); }
    catch(e){
      if(!(e instanceof BackendError)) e=new BackendError(500,e.message);
      res.status(e.status===401||e.status===429?e.status:502).json({message:be.scrub(e.message),code:e.code});
    }
  };
  const bad=m=>new BackendError(422,m);

  // Enregistrement vocal (binaire) : avant express.json
  app.post('/sim/voice/recording',express.raw({type:()=>true,limit:'15mb'}),h(async req=>{
    const c=calls.get(req.query.callId); if(!c) throw bad('Appel inconnu ou terminé');
    const name=`${Date.now()}-${crypto.randomBytes(3).toString('hex')}`;
    let ref=`enregistrements/simule-${name}.webm`;
    if(!req.query.simulated&&Buffer.isBuffer(req.body)&&req.body.length){
      fs.mkdirSync(recordingsDir,{recursive:true});
      fs.writeFileSync(path.join(recordingsDir,`${name}.webm`),req.body);
      ref=`enregistrements/${name}.webm`;
    }
    return voice(c,{recording:ref});
  }));
  app.use(express.json());

  async function voice(c,extra){
    const j=(await be.call('APPEL','POST','/webhooks/voice',{json:{callId:c.id,phoneNumber:c.phone,...extra}})).json();
    const actions=j.actions||[];
    if(actions.some(a=>a.hangup)) calls.delete(c.id); // plus de requête après hangup
    return {callId:c.id,actions};
  }
  const getCall=id=>{const c=calls.get(id); if(!c) throw bad('Appel inconnu ou terminé'); return c;};

  async function ussdCall(s){
    const r=await be.call('USSD','POST','/webhooks/ussd',{form:{sessionId:s.id,phoneNumber:s.phone,text:s.choices.join('*')}});
    const p=parseUssd(r.text); s.last=Date.now();
    if(p.type==='END') ussd.delete(s.id);
    return {sessionId:s.id,...p};
  }
  const newSession=phone=>{const s={id:'S'+crypto.randomBytes(6).toString('hex'),phone,choices:[],last:Date.now()};ussd.set(s.id,s);return s;};

  app.get('/sim/config',(q,r)=>r.json(config));
  app.get('/sim/health',h(async()=>{const j=(await be.call('HEALTH','GET','/health')).json();return {ok:j.status==='ok',villages:j.villages};}));
  app.get('/sim/relais',h(async()=>(await be.call('RELAIS','GET','/simulator/relais')).json()));
  app.get('/sim/outbox',h(async req=>{
    const phone=String(req.query.phone||'').replace(/\D/g,''), since=Number(req.query.since_id)||0;
    return (await be.call('OUTBOX','GET',`/simulator/outbox?phone=${phone}&since_id=${since}`,{quietEmpty:true})).json();
  }));
  app.post('/sim/sms',h(async req=>{
    const {from,text}=req.body||{}; if(!from||!text) throw bad('from et text requis');
    await be.call('SMS','POST','/webhooks/sms',{json:{from:String(from),text:String(text)}});
    return {ok:true}; // la réponse arrive via l'outbox (pas de doublon)
  }));
  app.post('/sim/ussd/start',h(async req=>{
    if(!req.body?.phone) throw bad('phone requis');
    return ussdCall(newSession(String(req.body.phone)));
  }));
  app.post('/sim/ussd/reply',h(async req=>{
    const {sessionId,input}=req.body||{}; let s=ussd.get(sessionId);
    if(!s) throw bad('Session USSD inconnue');
    let expired=false;
    if(Date.now()-s.last>5*60*1000){ussd.delete(s.id);s=newSession(s.phone);expired=true;} // expirée : nouvelle session
    else s.choices.push(String(input??'').replace(/\D/g,''));
    const r=await ussdCall(s); return expired?{...r,expired:true}:r;
  }));
  app.post('/sim/ussd/cancel',h(async req=>{ussd.delete(req.body?.sessionId);return {ok:true};}));
  app.post('/sim/voice/start',h(async req=>{
    if(!req.body?.phone) throw bad('phone requis');
    const c={id:'C'+crypto.randomBytes(6).toString('hex'),phone:String(req.body.phone)}; calls.set(c.id,c);
    try{return await voice(c,{});}catch(e){calls.delete(c.id);throw e;}
  }));
  app.post('/sim/voice/digits',h(async req=>voice(getCall(req.body?.callId),{digits:String(req.body?.digits??'')})));
  app.post('/sim/voice/silence',h(async req=>voice(getCall(req.body?.callId),{})));
  app.post('/sim/voice/hangup',h(async req=>{calls.delete(req.body?.callId);return {ok:true};}));
  app.get('/sim/journal',(q,r)=>r.json(be.journal.slice(-50).reverse()));
  app.use(express.static(path.join(here,'public')));
  return app;
}
