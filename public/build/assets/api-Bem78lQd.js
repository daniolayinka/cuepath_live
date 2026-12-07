import{c as n}from"./createLucideIcon-D68auUSy.js";/**
 * @license lucide-vue-next v0.468.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const y=n("CheckIcon",[["path",{d:"M20 6 9 17l-5-5",key:"1gmf2c"}]]);/**
 * @license lucide-vue-next v0.468.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const k=n("DownloadIcon",[["path",{d:"M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4",key:"ih7n3h"}],["polyline",{points:"7 10 12 15 17 10",key:"2ggqvy"}],["line",{x1:"12",x2:"12",y1:"15",y2:"3",key:"1vk2je"}]]);/**
 * @license lucide-vue-next v0.468.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const m=n("SearchIcon",[["circle",{cx:"11",cy:"11",r:"8",key:"4ej97u"}],["path",{d:"m21 21-4.3-4.3",key:"1qie3q"}]]);/**
 * @license lucide-vue-next v0.468.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const u=n("UploadIcon",[["path",{d:"M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4",key:"ih7n3h"}],["polyline",{points:"17 8 12 3 7 8",key:"t8dd8p"}],["line",{x1:"12",x2:"12",y1:"3",y2:"15",key:"widbto"}]]);async function f(r,l="GET",t,p={}){var i;const c=t instanceof FormData,s=document.cookie.split("; ").find(e=>e.startsWith("XSRF-TOKEN=")),d=s?{"X-XSRF-TOKEN":decodeURIComponent(s.slice(11))}:{"X-CSRF-TOKEN":(i=document.querySelector('meta[name="csrf-token"]'))==null?void 0:i.content},o=await fetch(r,{method:l,signal:p.signal,credentials:"same-origin",headers:{Accept:"application/json",...d,...!c&&t?{"Content-Type":"application/json"}:{}},body:t?c?t:JSON.stringify(t):void 0}),a=await o.json().catch(e=>{if(e.name==="AbortError")throw e;return{}});if(!o.ok){const e=new Error(Object.values(a.errors||{}).flat().join(" ")||a.message||"Could not complete the request.");throw e.status=o.status,e}return a}export{y as C,k as D,m as S,u as U,f as a};
