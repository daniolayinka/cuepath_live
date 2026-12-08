import{c as r}from"./createLucideIcon-CYpPIaBc.js";/**
 * @license lucide-vue-next v0.468.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const w=r("Link2Icon",[["path",{d:"M9 17H7A5 5 0 0 1 7 7h2",key:"8i5ue5"}],["path",{d:"M15 7h2a5 5 0 1 1 0 10h-2",key:"1b9ql8"}],["line",{x1:"8",x2:"16",y1:"12",y2:"12",key:"1jonct"}]]);/**
 * @license lucide-vue-next v0.468.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const m=r("RefreshCwIcon",[["path",{d:"M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8",key:"v9h5vc"}],["path",{d:"M21 3v5h-5",key:"1q7to0"}],["path",{d:"M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16",key:"3uifl3"}],["path",{d:"M8 16H3v5",key:"1cv678"}]]);/**
 * @license lucide-vue-next v0.468.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const g=r("SendIcon",[["path",{d:"M14.536 21.686a.5.5 0 0 0 .937-.024l6.5-19a.496.496 0 0 0-.635-.635l-19 6.5a.5.5 0 0 0-.024.937l7.93 3.18a2 2 0 0 1 1.112 1.11z",key:"1ffxy3"}],["path",{d:"m21.854 2.147-10.94 10.939",key:"12cjpa"}]]);async function u(t,c=window){if(!["image/jpeg","image/png"].includes(t.type))return t;let e;try{if(t.type==="image/png"){const o=new Uint8Array(await t.arrayBuffer()),d=new DataView(o.buffer);for(let i=8;i+12<=o.length;){const s=String.fromCharCode(...o.subarray(i+4,i+8));if(s==="acTL")return t;if(s==="IDAT")break;i+=d.getUint32(i)+12}}e=await c.createImageBitmap(t);const h=Math.min(1,3840/e.width,2160/e.height),a=c.document.createElement("canvas");a.width=Math.max(1,Math.round(e.width*h)),a.height=Math.max(1,Math.round(e.height*h)),a.getContext("2d").drawImage(e,0,0,a.width,a.height);const n=await new Promise(o=>a.toBlob(o,"image/webp",.92));return!n||n.type!=="image/webp"||n.size>=t.size*.95?t:new File([n],t.name.replace(/\.[^.]+$/,"")+".webp",{type:n.type,lastModified:t.lastModified})}catch{return t}finally{e==null||e.close()}}export{w as L,m as R,g as S,u as o};
