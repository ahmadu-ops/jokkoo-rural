import test from 'node:test';
import assert from 'node:assert/strict';
import os from 'node:os';
import {createApp,parseUssd} from '../app.js';
import {addKey} from '../public/collector.js';

const SECRET='S3CR3T-XYZ';
function setup(handler){
  const calls=[];
  const fetchImpl=async(url,opts)=>{calls.push({url,opts});return handler(url,opts);};
  const app=createApp({backendUrl:'http://b/api',secret:SECRET,fetchImpl,recordingsDir:os.tmpdir(),
    config:{ussdCode:'*123#',ivrNumber:'1234',smsShortcode:'JOKKOO'}});
  return new Promise(ok=>{const srv=app.listen(0,()=>ok({calls,base:`http://127.0.0.1:${srv.address().port}`,close:()=>{srv.closeAllConnections();srv.close();}}));});
}
const post=async(b,p,body)=>{const r=await fetch(b+p,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)});return {status:r.status,j:await r.json()};};
const get=async(b,p)=>{const r=await fetch(b+p);return {status:r.status,t:await r.text()};};
const texts=c=>c.filter(x=>x.url.endsWith('/webhooks/ussd')).map(x=>new URLSearchParams(x.opts.body).get('text'));

test('USSD : accumulation du text et sessionId stable',async()=>{
  const s=await setup(()=>new Response('CON Menu\n1 A'));
  const a=await post(s.base,'/sim/ussd/start',{phone:'221000'});
  for(const i of ['3','1','1']) await post(s.base,'/sim/ussd/reply',{sessionId:a.j.sessionId,input:i});
  assert.deepEqual(texts(s.calls),['','3','3*1','3*1*1']);
  assert.equal(new Set(s.calls.map(c=>new URLSearchParams(c.opts.body).get('sessionId'))).size,1);
  s.close();
});
test('USSD : saisie multi-chiffres = un segment',async()=>{
  const s=await setup(()=>new Response('CON ok'));
  const a=await post(s.base,'/sim/ussd/start',{phone:'1'});
  await post(s.base,'/sim/ussd/reply',{sessionId:a.j.sessionId,input:'12'});
  assert.deepEqual(texts(s.calls),['','12']); s.close();
});
test('Analyse CON/END',()=>{
  assert.deepEqual(parseUssd('CON a\nb'),{type:'CON',body:'a\nb'});
  assert.deepEqual(parseUssd('END Reçu. Suivi : P-1'),{type:'END',body:'Reçu. Suivi : P-1'});
});
test('Appel : touches cumulées, # valide',()=>{
  let r=addKey('', '1',2); assert.deepEqual(r,{digits:'1',done:false});
  r=addKey(r.digits,'2',2); assert.deepEqual(r,{digits:'12',done:true});
  assert.deepEqual(addKey('5','#',4),{digits:'5',done:true});
});
test('Appel : start / digits / silence',async()=>{
  const s=await setup(()=>new Response(JSON.stringify({actions:[{collect:{max_digits:1,timeout:8}}]})));
  const a=await post(s.base,'/sim/voice/start',{phone:'1'});
  await post(s.base,'/sim/voice/digits',{callId:a.j.callId,digits:'3'});
  await post(s.base,'/sim/voice/silence',{callId:a.j.callId});
  const b=s.calls.map(c=>JSON.parse(c.opts.body));
  assert.equal('digits' in b[0],false); assert.equal(b[1].digits,'3');
  assert.equal('digits' in b[2],false); assert.equal('recording' in b[2],false); s.close();
});
test('Appel : plus de requête après hangup',async()=>{
  const s=await setup(()=>new Response(JSON.stringify({actions:[{hangup:true}]})));
  const a=await post(s.base,'/sim/voice/start',{phone:'1'});
  const r=await post(s.base,'/sim/voice/silence',{callId:a.j.callId});
  assert.equal(r.status,502); assert.equal(s.calls.length,1); s.close();
});
test('Le secret ne fuit jamais',async()=>{
  const s=await setup(u=>u.endsWith('/health')?new Response('boom '+SECRET,{status:500}):new Response('CON x '+SECRET));
  await post(s.base,'/sim/ussd/start',{phone:'1'});
  const all=[(await get(s.base,'/sim/config')).t,(await get(s.base,'/sim/journal')).t,(await get(s.base,'/sim/health')).t];
  all.forEach(t=>assert.equal(t.includes(SECRET),false));
  assert.equal(s.calls[0].opts.headers['X-Webhook-Secret'],SECRET); s.close();
});
test('Mappage des erreurs',async()=>{
  for(const [st,code] of [[401,'SECRET_INVALIDE'],[429,'TROP_DE_REQUETES'],[500,'ERREUR_BACKEND']]){
    const s=await setup(()=>new Response('{}',{status:st}));
    assert.equal((await post(s.base,'/sim/sms',{from:'1',text:'a'})).j.code,code); s.close();
  }
  const s=await setup(()=>{throw new Error('ECONNREFUSED');});
  assert.equal((await post(s.base,'/sim/sms',{from:'1',text:'a'})).j.code,'BACKEND_INJOIGNABLE'); s.close();
});
