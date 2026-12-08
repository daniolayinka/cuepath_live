import{c as d}from"./createLucideIcon-UOP2Ix5T.js";/**
 * @license lucide-vue-next v0.468.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const m=d("UploadIcon",[["path",{d:"M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4",key:"ih7n3h"}],["polyline",{points:"17 8 12 3 7 8",key:"t8dd8p"}],["line",{x1:"12",x2:"12",y1:"3",y2:"15",key:"widbto"}]]);async function f(i,r="GET",e,p={}){var c;const a=e instanceof FormData,s=document.cookie.split("; ").find(t=>t.startsWith("XSRF-TOKEN=")),l=s?{"X-XSRF-TOKEN":decodeURIComponent(s.slice(11))}:{"X-CSRF-TOKEN":(c=document.querySelector('meta[name="csrf-token"]'))==null?void 0:c.content},n=await fetch(i,{method:r,signal:p.signal,credentials:"same-origin",headers:{Accept:"application/json",...l,...!a&&e?{"Content-Type":"application/json"}:{}},body:e?a?e:JSON.stringify(e):void 0}),o=await n.json().catch(t=>{if(t.name==="AbortError")throw t;return{}});if(!n.ok){const t=new Error(Object.values(o.errors||{}).flat().join(" ")||o.message||"Could not complete the request.");throw t.status=n.status,t}return o}export{m as U,f as a};
