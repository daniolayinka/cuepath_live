import{c as m}from"./createLucideIcon-Dyx9EFGW.js";/**
 * @license lucide-vue-next v0.468.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const h=m("CreditCardIcon",[["rect",{width:"20",height:"14",x:"2",y:"5",rx:"2",key:"ynyp8z"}],["line",{x1:"2",x2:"22",y1:"10",y2:"10",key:"1b3vmo"}]]);function u(t,n,e){try{e||(e=globalThis.localStorage);const l=Array.from({length:e.length},(r,c)=>e.key(c)).filter(r=>r&&r!==t&&r.endsWith(n));for(const r of l){const c=e.getItem(r);if(c===null)continue;const o=e.getItem(t);o===null?e.setItem(t,c):o!==c&&e.setItem(`cuepath.recovered.${encodeURIComponent(n)}.${Date.now()}.${l.indexOf(r)}`,c),e.removeItem(r)}}catch{}return t}function i(t,n,e){try{return e||(e=globalThis.localStorage),u(t,n,e),e.getItem(t)}catch{return null}}export{h as C,u as m,i as r};
