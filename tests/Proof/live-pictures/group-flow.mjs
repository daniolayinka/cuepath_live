// Isolated UI flow check: no media publication or device capture.
import {mkdtemp,writeFile,rm} from 'node:fs/promises';import {tmpdir} from 'node:os';import {join} from 'node:path';import {spawn,execFileSync} from 'node:child_process';import {randomUUID} from 'node:crypto';import assert from 'node:assert/strict';import {chromium} from 'playwright-core';
const temporary=await mkdtemp(join(tmpdir(),'cuepath-audio-integration-groups-'));const database=join(temporary,'proof.sqlite');await writeFile(database,'');const base='http://127.0.0.1:8895',password=randomUUID();
const env={...process.env,APP_ENV:'local',APP_DEBUG:'false',APP_URL:base,DB_CONNECTION:'sqlite',DB_DATABASE:database,DB_URL:'',BILLING_ENFORCEMENT_ENABLED:'false',CUSTOMER_SEPARATE_HOSTS:'false',CUSTOMER_APP_URL:base,SESSION_DRIVER:'file',SESSION_DOMAIN:'',SESSION_SECURE_COOKIE:'false',CACHE_STORE:'array',BROADCAST_CONNECTION:'log',REVERB_APP_KEY:'',STUDIO_MAIN_AUDIO_ENABLED:'false',STUDIO_LIVE_INPUTS_ENABLED:'true',STUDIO_LIVE_INPUTS_DELIVERY_ENABLED:'false',AUDIO_PROOF_PASSWORD:password,AUDIO_PROOF_TOKEN_FILE:join(temporary,'output-token')};let server,browser;
try{
execFileSync('php',['tests/Proof/live-pictures/setup.php'],{env,stdio:'pipe'});server=spawn('php',['-S','127.0.0.1:8895','-t','public','tests/Proof/live-pictures/router.php'],{env,stdio:'ignore'});for(let i=0;i<60;i++){try{if((await fetch(base+'/login')).ok)break;}catch{}await new Promise(r=>setTimeout(r,100));}
browser=await chromium.launch({channel:'chrome',headless:true});const page=await browser.newPage({viewport:{width:1191,height:808}});const errors=[];page.on('pageerror',e=>errors.push(e.message));await page.addInitScript(()=>{window.captures=0;navigator.mediaDevices.enumerateDevices=async()=>[];navigator.mediaDevices.getUserMedia=async()=>{window.captures++;throw Error('Creation flow must not capture');};});await page.goto(base+'/login');await page.getByLabel('Email address',{exact:true}).fill('audio-proof@example.test');await page.getByLabel('Password',{exact:true}).fill(password);await page.getByRole('button',{name:'Sign in',exact:true}).click();await page.locator('.studio-audio-panel').waitFor();await page.getByRole('navigation',{name:'Content sections'}).getByRole('button',{name:'Live Inputs',exact:true}).click();
const editor=page.locator('.live-input-editor');
const library = page.locator('.live-input-library');
for (const [name, type] of [['Stage phone', 'VDO.Ninja link'], ['HDMI card', 'Local camera']]) {
    await library.getByRole('button', {name: 'Add input', exact: true}).click();
    await editor.getByRole('button', {name: type, exact: true}).click();
    await editor.getByLabel('Source name').fill(name);
    if (name === 'Stage phone') await editor.getByLabel('VDO.Ninja receiver link').fill('https://vdo.ninja/?view=creationflowproof');
    await editor.getByRole('button', {name: 'Save source'}).click();
    await editor.getByRole('heading', {name, exact: true}).waitFor();
    assert.equal(await editor.getByRole('button', {name:'Open in Preview', exact:true}).isVisible(),true);
}
const data=await page.evaluate(async()=>(await fetch('/studio/live-inputs',{headers:{Accept:'application/json'}})).json());
assert.equal(data.inputs.length,2);
assert.equal(data.inputs.every(input=>input.group_id===null),true);
assert.equal(data.groups.length,0);
await library.getByLabel('Search live inputs').fill('Stage');
assert.equal(await library.locator('.source-item').count(),1);
await library.locator('.source-item').click();
assert.equal(await page.evaluate(()=>window.captures),0);
for(const section of ['Songs','Excerpts','Lower thirds','Ticker','Video','Files']){
    await page.getByRole('navigation',{name:'Content sections'}).getByRole('button',{name:section,exact:true}).click();
    assert.equal(await page.locator('.live-input-library').isVisible(),false,section+': Live Inputs library must hide');
    assert.equal(await editor.isVisible(),false,section+': Live Inputs editor must hide');
    assert.equal(await page.locator('.live-input-library').count(),1,'Live Inputs owner must remain mounted');
    assert.equal(await page.locator('.monitor-column').isVisible(),true,'Shared monitors remain visible');
    assert.equal(await page.locator('.studio-audio-panel').isVisible(),true,'Audio controls remain visible');
    await page.getByRole('navigation',{name:'Content sections'}).getByRole('button',{name:'Live Inputs',exact:true}).click();
    assert.equal(await editor.isVisible(),true,'Return restores Live Inputs panels');
    await editor.getByRole('heading',{name:'Stage phone',exact:true}).waitFor();
}
assert.deepEqual(errors,[]);
console.log('PASS direct input creation, search and navigation; zero capture requests');
}finally{await browser?.close();server?.kill('SIGTERM');await rm(temporary,{recursive:true,force:true});}
