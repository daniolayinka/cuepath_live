// Real application + provider integration using generated sound, never a real mic.
import {mkdtemp,writeFile,readFile,rm} from 'node:fs/promises';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {spawn,execFileSync} from 'node:child_process';
import {randomUUID} from 'node:crypto';
import {chromium} from 'playwright-core';
import assert from 'node:assert/strict';
const working=await mkdtemp(join(tmpdir(),'cuepath-audio-integration-'));
const database=join(working,'proof.sqlite');await writeFile(database,'');
const base='http://127.0.0.1:8893',password=randomUUID();
const env={...process.env,APP_ENV:'local',APP_DEBUG:'false',APP_URL:base,DB_CONNECTION:'sqlite',DB_DATABASE:database,DB_URL:'',BILLING_ENFORCEMENT_ENABLED:'false',CUSTOMER_SEPARATE_HOSTS:'false',CUSTOMER_APP_URL:base,SESSION_DRIVER:'file',SESSION_DOMAIN:'',SESSION_SECURE_COOKIE:'false',CACHE_STORE:'array',BROADCAST_CONNECTION:'log',REVERB_APP_KEY:'',AUDIO_PROOF_PASSWORD:password,AUDIO_PROOF_TOKEN_FILE:join(working,'output-token')};
let server,browser,studioPage;
const checks={};
try {
 execFileSync('php',['tests/Proof/studio-audio/setup.php'],{env,stdio:'pipe'});
 server=spawn('php',['artisan','serve','--host=127.0.0.1','--port=8893','--no-reload'],{env,stdio:'ignore'});
 for(let i=0;i<60;i++){try{if((await fetch(base+'/login')).ok)break;}catch{}await new Promise(r=>setTimeout(r,200));}
 browser=await chromium.launch({channel:'chrome',headless:true,args:['--autoplay-policy=no-user-gesture-required']});
 const context=await browser.newContext({viewport:{width:1460,height:808}});
 const page=await context.newPage();studioPage=page;let pageErrors=[];page.on('pageerror',e=>pageErrors.push(e.message));
 page.on('response',async r=>{if(new URL(r.url()).pathname.startsWith('/studio/audio')){const d=await r.json().catch(()=>({}));console.log('Audio API',r.request().method(),new URL(r.url()).pathname,r.status(),JSON.stringify({active:d.audio?.main_active ?? d.live?.audio?.main_active,message:d.message}));}});
 await page.addInitScript(()=>{
    window.captureCalls=0;
    navigator.mediaDevices.enumerateDevices=async()=>[{kind:'audioinput',deviceId:'generated-main',label:'Generated Main 440 Hz'}];
    navigator.mediaDevices.getUserMedia=async constraints=>{
      window.captureCalls++;
      if(constraints.video || constraints.audio?.deviceId?.exact!=='generated-main')throw Error('Unexpected real capture requested');
      const c=new AudioContext();await c.resume();const o=c.createOscillator(),g=c.createGain(),d=c.createMediaStreamDestination();o.frequency.value=440;g.gain.value=.2;o.connect(g).connect(d);o.start();window.toneContext=c;return d.stream;
    };
 });
 console.log('Checking isolated Studio UI');
 await page.goto(base+'/login');
 await page.getByLabel('Email address',{exact:true}).fill('audio-proof@example.test');
 await page.getByLabel('Password',{exact:true}).fill(password);
 await page.getByRole('button',{name:'Sign in',exact:true}).click();
 await page.locator('.studio-audio-panel').waitFor();checks.visibleEmptyControls=await page.getByRole('button',{name:'Mute clip',exact:true}).isDisabled();
 await page.getByRole('button',{name:'Audio setup',exact:true}).click();
 await page.locator('.audio-setup select').first().selectOption('generated-main');
 console.log('Connecting generated Main through application transport');
 await page.getByRole('button',{name:'Connect Main',exact:true}).click();
 await page.waitForFunction(()=>document.querySelector('.audio-error')?.textContent?.trim() || [...document.querySelectorAll('button')].some(b=>b.textContent.trim()==='Disconnect Main'),null,{timeout:25000});
 const connectionError=await page.locator('.audio-error').allTextContents();if(connectionError.length)throw Error(connectionError.join(' '));
 await page.waitForFunction(()=>document.querySelector('.audio-error')?.textContent?.trim() ? false : document.querySelector('meter')?.value>0);
 const request=async(url,method='GET',body)=>page.evaluate(async({url,method,body})=>{
    const csrf=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));
    const r=await fetch(url,{method,headers:{Accept:'application/json','Content-Type':'application/json','X-XSRF-TOKEN':decodeURIComponent(csrf?.slice(11)||'')},body:body?JSON.stringify(body):undefined});return {status:r.status,data:await r.json()};
 },{url,method,body});
 // Scoped receiver endpoint belongs to the isolated fixture; the bearer token is never printed.
 const token=await readFile(join(working,'output-token'),'utf8');
 for(let i=0;i<250;i++){const result=await request(`/output/${token}/state`);if(result.data.audio?.main_active)break;await new Promise(r=>setTimeout(r,100));}
 let state=(await request(`/output/${token}/state`)).data;
 console.log('Main state check',JSON.stringify({active:state.audio.main_active,leaseMs:state.audio.main_expires_at-Date.now(),error:await page.locator('.audio-error').allTextContents()}));
 assert.equal(state.audio.main_active,true);checks.confirmedMainProvider=true;
 console.log('Checking receive-only output and transmitted mute');
 const output=await context.newPage();await output.addInitScript(()=>{window.captureCalls=0;navigator.mediaDevices.getUserMedia=async()=>{window.captureCalls++;throw Error('Output must never capture');};});
 await output.goto(`${base}/output/${token}`);
 await output.waitForFunction(()=>document.querySelector('.main-audio-receiver audio')?.srcObject?.getAudioTracks().length>0,{timeout:20000});
 await output.evaluate(async()=>{const c=new AudioContext();await c.resume();const stream=document.querySelector('.main-audio-receiver audio').srcObject;const source=c.createMediaStreamSource(stream),meter=c.createAnalyser();meter.fftSize=2048;source.connect(meter);window.audioRms=()=>{const f=new Float32Array(meter.fftSize);meter.getFloatTimeDomainData(f);return Math.sqrt(f.reduce((s,v)=>s+v*v,0)/f.length);};});
 async function rms(){return output.evaluate(()=>window.audioRms());}
 async function until(test,message){for(let i=0;i<100;i++){if(await test())return;await new Promise(r=>setTimeout(r,100));}throw Error(message);}
 await until(async()=>await rms()>.05,'Remote Main did not arrive');const normal=await rms();checks.remoteGeneratedMain=true;
 const originalTrack=await output.evaluate(()=>document.querySelector('.main-audio-receiver audio').srcObject.getAudioTracks()[0].id);
 await page.getByRole('button',{name:'Mute Main',exact:true}).click();await until(async()=>await rms()<.003,'Main mute did not reach transmitted audio');checks.postMuteTransmission=true;
 await page.getByRole('button',{name:'Unmute Main',exact:true}).click();await until(async()=>await rms()>normal*.6,'Main unmute did not restore');
 // A disposable intercepted HTTPS Media URL tests native production-player video/audio events.
 console.log('Checking production clip policy');
 const group=await request('/studio/media/groups','POST',{name:'Clip proof',kind:'video'});
 assert.equal(group.status,201);
 const media=await request('/studio/media/assets','POST',{group_id:group.data.id,title:'Generated clip proof',kind:'video',url:'https://audio-proof.invalid/clip.webm'});
 assert.equal(media.status,201);
 // Intercept only this disposable source: WebM generated from a canvas and oscillator.
 const clipBytes=await page.evaluate(async()=>{const c=new AudioContext();await c.resume();const o=c.createOscillator(),g=c.createGain(),d=c.createMediaStreamDestination();o.frequency.value=660;g.gain.value=.2;o.connect(g).connect(d);o.start();const canvas=document.createElement('canvas');canvas.width=320;canvas.height=180;const ctx=canvas.getContext('2d');const t=setInterval(()=>{ctx.fillStyle='#123456';ctx.fillRect(0,0,320,180);ctx.fillStyle='white';ctx.fillText(String(Date.now()),10,30);},40);const s=canvas.captureStream(15);d.stream.getTracks().forEach(track=>s.addTrack(track));const chunks=[];const r=new MediaRecorder(s,{mimeType:'video/webm;codecs=vp8,opus'});r.ondataavailable=e=>chunks.push(e.data);await new Promise(resolve=>{r.onstop=resolve;r.start();setTimeout(()=>r.stop(),1500);});clearInterval(t);o.stop();await c.close();return [...new Uint8Array(await new Blob(chunks).arrayBuffer())];});
 await context.route('https://audio-proof.invalid/clip.webm',route=>route.fulfill({status:200,contentType:'video/webm',body:Buffer.from(clipBytes)}));
 const liveClip=await request('/studio/media/live','POST',{asset_id:media.data.id,playing:true,muted:false,loop:true,position:0});assert.equal(liveClip.status,200);
 await until(async()=>((await request(`/output/${token}/state`)).data.audio.ducking),'Actual clip playback did not duck Main');
 await until(async()=>{const r=await rms();return r>normal*.1 && r<normal*.45;},'Transmitted Main did not reduce');checks.actualClipDucksMain=true;
 await page.getByRole('button',{name:'Mute clip',exact:true}).click();
 await until(async()=>await rms()>normal*.6,'Clip mute did not restore Main');checks.clipMuteRestoresMain=true;
 await page.getByRole('button',{name:'Unmute clip',exact:true}).click();await until(async()=>await rms()<normal*.45,'Clip unmute did not duck Main');
 await request('/studio/media/live','PATCH',{asset_id:media.data.id,playback_id:liveClip.data.background.playback_id,action:'pause'});
 await until(async()=>await rms()>normal*.6,'Clip pause did not restore Main');checks.clipPauseRestoresMain=true;
 assert.equal(await output.evaluate(()=>window.captureCalls),0);assert.equal(await page.evaluate(()=>window.captureCalls),1);checks.noOutputCaptureOrFallback=true;
 assert.equal(await output.evaluate(()=>document.querySelector('.main-audio-receiver audio').srcObject.getAudioTracks()[0].id),originalTrack);checks.controlsPreserveReceiverTrack=true;
 await page.getByRole('button',{name:'Disconnect Main',exact:true}).click();await until(async()=>await output.locator('.main-audio-receiver audio').count()===0,'Disconnected Main stayed attached');checks.explicitDisconnect=true;
 assert.deepEqual(pageErrors,[]);checks.noPageErrors=true;
 console.log(JSON.stringify({generatedAudio:true,realProvider:true,physicalHardware:false,checks},null,2));
} catch(error) {
 console.error('Integration failed:',error.message);
 if(studioPage)console.error('Studio audio status:',await studioPage.locator('.audio-error').allTextContents());
 throw error;
} finally {
 if(browser)await browser.close();server?.kill('SIGTERM');
 try{execFileSync('php',['tests/Proof/studio-audio/setup.php','cleanup'],{env,stdio:'pipe'});}catch{console.error('Proof provider cleanup failed; inspect isolated audio room.');}
 await rm(working,{recursive:true,force:true});
}
