import{c as s}from"./createLucideIcon-DHfATHDL.js";/**
 * @license lucide-vue-next v0.468.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const m=s("RefreshCwIcon",[["path",{d:"M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8",key:"v9h5vc"}],["path",{d:"M21 3v5h-5",key:"1q7to0"}],["path",{d:"M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16",key:"3uifl3"}],["path",{d:"M8 16H3v5",key:"1cv678"}]]);/**
 * @license lucide-vue-next v0.468.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const y=s("SendIcon",[["path",{d:"M14.536 21.686a.5.5 0 0 0 .937-.024l6.5-19a.496.496 0 0 0-.635-.635l-19 6.5a.5.5 0 0 0-.024.937l7.93 3.18a2 2 0 0 1 1.112 1.11z",key:"1ffxy3"}],["path",{d:"m21.854 2.147-10.94 10.939",key:"12cjpa"}]]);async function g(t,i=window){if(!["image/jpeg","image/png"].includes(t.type))return t;let e;try{if(t.type==="image/png"){const r=new Uint8Array(await t.arrayBuffer()),d=new DataView(r.buffer);for(let o=8;o+12<=r.length;){const h=String.fromCharCode(...r.subarray(o+4,o+8));if(h==="acTL")return t;if(h==="IDAT")break;o+=d.getUint32(o)+12}}e=await i.createImageBitmap(t);const c=Math.min(1,3840/e.width,2160/e.height),a=i.document.createElement("canvas");a.width=Math.max(1,Math.round(e.width*c)),a.height=Math.max(1,Math.round(e.height*c)),a.getContext("2d").drawImage(e,0,0,a.width,a.height);const n=await new Promise(r=>a.toBlob(r,"image/webp",.92));return!n||n.type!=="image/webp"||n.size>=t.size*.95?t:new File([n],t.name.replace(/\.[^.]+$/,"")+".webp",{type:n.type,lastModified:t.lastModified})}catch{return t}finally{e==null||e.close()}}export{m as R,y as S,g as o};
