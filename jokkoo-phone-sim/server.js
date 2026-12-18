import {createApp} from './app.js';
const e=process.env, port=Number(e.PORT||8081);
if(!e.WEBHOOK_SECRET) console.warn('⚠ WEBHOOK_SECRET non défini : le backend répondra 401.');
createApp({
  backendUrl:e.BACKEND_URL||'http://localhost:8000/api', secret:e.WEBHOOK_SECRET||'',
  config:{ussdCode:e.USSD_CODE||'*123#',ivrNumber:e.IVR_NUMBER||'1234',smsShortcode:e.SMS_SHORTCODE||'JOKKOO'}
}).listen(port,'0.0.0.0',()=>console.log(`Simulateur de téléphone : http://localhost:${port}`));
