// Guide visibility, request failures and Elementor lifecycle; no real network.
import fs from 'node:fs/promises';
import vm from 'node:vm';
import assert from 'node:assert/strict';
class Node {
  constructor(role='') { this.role=role;this.dataset={};this.nodes=new Map();this.events=new Map();this.hidden=false;this.isConnected=true;this.innerHTML='Initial schedule';this.scrollLeft=0; }
  querySelector(s) { return this.nodes.get(s)||null; }
  querySelectorAll(s) { return this.collections?.[s]||[]; }
  contains(n) { for(;n;n=n.parent) if(n===this)return true;return false; }
  matches(s) { return (s==='[data-bsc-tv-guide]'&&this.role==='root')||(s==='[data-guide-date]'&&this.role==='date'); }
  closest(s) { for(let n=this;n;n=n.parent) if((s==='[data-guide-more]'&&n.role==='more')||(s==='[data-guide-day]'&&n.role==='day'))return n;return null; }
  addEventListener(n,c) { this.events.set(n,c); }
  removeEventListener(n,c) { if(this.events.get(n)===c)this.events.delete(n); }
  focus() { document.activeElement=this; }
}
function fixture(url='https://bsc.example/wp-json/bsc-tv/v1/programme?format=guide') {
  const root=new Node('root');root.dataset.bscTvGuide=url;const content=new Node();content.parent=root;root.nodes.set('[data-guide-content]',content);
  const weeks=[new Node(),new Node()];weeks[1].hidden=true;
  const days=weeks.map((week,i)=>{const day=new Node('day');day.parent=content;day.dataset.guideDay=`2026-11-${i+29}`;const date=new Node('date');date.parent=day;day.nodes.set('[data-guide-date]',date);day.nodes.set('.bsc-guide__scroll',new Node());week.collections={'[data-guide-day]':[day]};return day;});
  const more=new Node('more');more.parent=content;content.nodes.set('[data-guide-more]',more);
  content.collections={'[data-guide-week]':weeks,'[data-guide-day]':days};
  content.querySelector=s=>s==='[data-guide-week][hidden] [data-guide-date]'?(weeks[1].hidden?days[1].querySelector('[data-guide-date]'):null):content.nodes.get(s)||null;
  return {root,content,weeks,days,more};
}
const scene=fixture();const roots=[scene.root];const observers=[];const timers=new Map();const intervals=[];const hooks=new Map();const events=new Map();const calls=[];
let timerId=0,clock=0,bindElementor,html='Updated schedule',stalled=false,failed=false;
class Observer {constructor(callback){this.callback=callback;observers.push(this);}observe(root){this.root=root;}disconnect(){this.disconnected=true;}visible(value=true){this.callback([{isIntersecting:value}]);}}
const document={baseURI:'https://bsc.example/programme/',readyState:'complete',hidden:false,activeElement:null,querySelectorAll:s=>s==='[data-bsc-tv-guide]'?roots:[],addEventListener(n,c){events.set(n,c);}};
const window={IntersectionObserver:Observer,jQuery:()=>({on(n,c){bindElementor=c;}}),setTimeout(c,d){timers.set(++timerId,{c,at:clock+d});return timerId;},clearTimeout(id){timers.delete(id);},setInterval(c){intervals.push(c);}};
const context={document,window,URL,AbortController,HTMLImageElement:class{},performance:{now:()=>clock},async fetch(url,options){calls.push({url:String(url),options});if(stalled)await new Promise((r,j)=>options.signal.addEventListener('abort',()=>{const e=new Error('aborted');e.name='AbortError';j(e);},{once:true}));if(failed)throw new Error('offline');return {ok:true,async json(){return {html};}};}};
const flush=async()=>{for(let i=0;i<20;i++)await Promise.resolve();};
const advance=async ms=>{clock+=ms;for(const [id,t]of [...timers])if(t.at<=clock){timers.delete(id);t.c();}await flush();};
const poll=async()=>{await advance(60000);for(const callback of intervals)callback();await flush();};
let checks=0;const check=(ok,label)=>{assert.ok(ok,label);checks++;};
vm.runInNewContext(await fs.readFile(new URL('../assets/guide.js',import.meta.url),'utf8'),context);await flush();
check(calls.length===0&&observers.length===1,'An offscreen guide keeps its server-rendered programme without polling');
observers[0].visible();await flush();
check(calls.length===1&&scene.content.innerHTML===html,'Entering the viewport refreshes the guide');
check(calls[0].options.cache==='no-store'&&calls[0].options.credentials==='same-origin'&&calls[0].options.signal,'Guide requests use fresh same-origin data and can be aborted');
observers[0].visible(false);observers[0].visible();await flush();
check(calls.length===1,'Rapid visibility changes cannot create repeated requests');
scene.content.events.get('click')({target:scene.more});
check(!scene.weeks[1].hidden&&document.activeElement===scene.days[1].querySelector('[data-guide-date]'),'Afficher plus reveals the next dates and transfers keyboard focus');
document.activeElement=null;scene.days[0].querySelector('.bsc-guide__scroll').scrollLeft=240;html='Changed timetable';await poll();
check(scene.content.innerHTML===html&&!scene.weeks[1].hidden&&scene.days[0].querySelector('.bsc-guide__scroll').scrollLeft===240,'Refresh preserves expanded dates and horizontal programme position');
const link=new Node();link.parent=scene.content;document.activeElement=link;html='Another timetable';await poll();
check(scene.content.innerHTML==='Changed timetable','A focused programme link is never replaced during refresh');
document.activeElement=null;const beforeBlur=calls.length;scene.content.events.get('focusout')();await advance(0);
check(scene.content.innerHTML===html&&calls.length===beforeBlur,'The refreshed grid appears immediately after focus leaves, without another request');
await poll();check(scene.content.innerHTML===html,'The next timed refresh keeps the grid applied on blur');
document.activeElement=link;html='';await poll();
check(scene.content.innerHTML==='Another timetable','An empty guide response also waits for a focused link');
document.activeElement=null;scene.content.events.get('focusout')();await advance(0);
check(scene.content.innerHTML==='', 'An empty guide response is shown when focus leaves');
html='Another timetable';await poll();
document.hidden=true;const hiddenCalls=calls.length;await poll();check(calls.length===hiddenCalls,'A hidden tab stops guide requests');
document.hidden=false;html='Visible timetable';events.get('visibilitychange')();await flush();check(scene.content.innerHTML===html,'Returning to the page resumes the programme');
stalled=true;await poll();const pending=calls.at(-1).options.signal;await advance(12000);
check(pending.aborted&&scene.content.innerHTML===html,'A stalled request times out without losing the current timetable');
stalled=false;html='Recovered timetable';await poll();check(scene.content.innerHTML===html,'A timed-out guide automatically recovers on its next refresh');
window.elementorFrontend={hooks:{addAction(n,c){hooks.set(n,c);}}};bindElementor();
check(hooks.has('frontend/element_ready/bsc-tv-guide.default'),'Elementor hooks are bound even when its frontend initializes later');
delete window.IntersectionObserver;const added=fixture('https://bsc.example/?rest_route=/bsc-tv/v1/programme&format=guide');roots.push(added.root);hooks.values().next().value([added.root]);await flush();
check(added.content.innerHTML===html&&calls.at(-1).url.includes('rest_route='),'A newly added guide initializes its own root and supports plain WordPress permalinks without IntersectionObserver');
const beforeInvalid=calls.length;for(const u of ['https://elsewhere.example/wp-json/bsc-tv/v1/programme','http://[','https://bsc.example/wp-json/bsc-tv/v1/import-daily'])hooks.values().next().value([fixture(u).root]);await flush();
check(calls.length===beforeInvalid,'Malformed, remote and non-public routes cannot trigger requests');
stalled=true;await poll();const detachedSignal=calls.at(-1).options.signal;added.root.isConnected=false;scene.root.isConnected=false;document.hidden=true;events.get('visibilitychange')();await flush();
check(detachedSignal.aborted&&observers[0].disconnected&&!scene.content.events.has('click'),'Removing a guide aborts pending work and releases its observer and listeners');
console.log(`OK ${checks} guide browser checks.`);
