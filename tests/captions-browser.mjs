import fs from 'node:fs/promises';
import vm from 'node:vm';
import assert from 'node:assert/strict';
class Element {
 constructor(){this.dataset={};this.events=new Map();this.attrs=new Map();this.children=[];this.hidden=false;this.disabled=false;this.value='';}
 addEventListener(name,fn){this.events.set(name,fn);} removeEventListener(name){this.events.delete(name);} fire(name){this.events.get(name)?.();}
 setAttribute(name,value){this.attrs.set(name,value);} append(child){this.children.push(child);} replaceChildren(...children){this.children=children;this.replacements=(this.replacements||0)+1;}
}
const nodes=new Map(['captions','caption-language','caption-languages'].map(name=>['[data-player-'+name+']',new Element()]));
const root={dataset:{captionsDefault:'0',captionsLanguage:'auto'},querySelector:selector=>nodes.get(selector)};
const window={setTimeout:fn=>{timers.push(fn);return timers.length;},clearTimeout:id=>{timers[id-1]=null;}};
const timers=[];const document={createElement:()=>new Element()};
vm.runInNewContext(await fs.readFile(new URL('../assets/captions.js',import.meta.url),'utf8'),{window,document,Map,JSON});
const button=nodes.get('[data-player-captions]'),select=nodes.get('[data-player-caption-language]'),languages=nodes.get('[data-player-caption-languages]');
let checks=0;const check=(value,label)=>{assert.ok(value,label);checks++;};
const controller=new window.BSCTVCaptions(root);const settings=[];
const api={options:['track','tracklist','translationLanguages'],tracks:[{languageCode:'en',languageName:'English',is_default:true,is_translateable:true},{languageCode:'fr',languageName:'Français',kind:'asr'}],translations:[{languageCode:'fr',languageName:'Français'},{languageCode:'de',languageName:'Deutsch'}],getOptions(){return this.options;},getOption(module,key){return key==='tracklist'?this.tracks:this.translations;},setOption(module,key,value){settings.push(value);}};
check(button.hidden&&languages.hidden,'CC remains hidden outside a ready YouTube programme');
controller.attach(api);controller.setAvailable(true);
check(!button.hidden&&!button.disabled&&button.attrs.get('aria-pressed')==='false'&&Object.keys(settings.at(-1)).length===0,'The initial off preference clears the track without resetting playback');
button.fire('click');check(button.attrs.get('aria-pressed')==='true'&&!languages.hidden&&settings.at(-1).languageCode==='en','CC activates the original track and reveals language choices');
select.value='track:1';select.fire('change');check(settings.at(-1).languageCode==='fr'&&settings.at(-1).kind==='asr','An auto-generated source track preserves its YouTube identity');
api.tracks.push({languageCode:'fr',languageName:'Français · créateur',kind:'',name:'Creator'});controller.refresh();select.value='track:2';select.fire('change');check(settings.at(-1).name==='Creator'&&settings.at(-1).kind==='','A choice between two tracks in the same language selects the requested variant');
select.value='translate:de';select.fire('change');check(settings.at(-1).languageCode==='en'&&settings.at(-1).translationLanguage.languageCode==='de'&&settings.at(-1).translationLanguage.languageName==='Deutsch','Translation uses the complete language metadata supplied by YouTube');
const calls=settings.length,replacements=select.replacements;controller.refresh();controller.refresh();
check(settings.length===calls&&select.replacements===replacements,'Repeated API events preserve the select DOM and avoid resetting captions');
button.fire('click');check(languages.hidden&&Object.keys(settings.at(-1)).length===0,'CC off removes the caption track, retaining the language preference');
const saved=controller.export();controller.detach();controller.attach(api);controller.setAvailable(true);
check(controller.export().language==='de'&&!controller.export().enabled,'Programme transitions retain a viewer’s language and off state');
controller.restore({...saved,enabled:true});check(settings.at(-1).translationLanguage.languageCode==='de','A channel switch can restore CC with its previous translated language');
api.tracks=[];controller.refresh();check(button.disabled&&languages.hidden,'Videos without caption tracks expose no invented language');
api.tracks=[{languageCode:'es',languageName:'Español',is_translateable:false}];controller.refresh();
check(select.value==='auto'&&settings.at(-1).languageCode==='es'&&select.children.length===2,'An unavailable preferred language falls back to the original track without promising a translation');
controller.setAvailable(false);check(button.hidden&&languages.hidden,'Twitch and identity animations hide YouTube caption controls');
api.getOption=()=>{throw new Error('SDK unavailable');};controller.refresh();check(button.disabled,'A temporary SDK error does not escape into the player');
controller.dispose();check(!button.events.size&&!select.events.size&&timers.every(fn=>fn===null),'Disposal clears retries and listeners');
const staleCalls=settings.length;for(const fn of timers)fn?.();check(settings.length===staleCalls,'Stale callbacks cannot touch a destroyed player');
const unsupported=new window.BSCTVCaptions(root);unsupported.attach({getOptions:()=>['fontSize','reload']});unsupported.setAvailable(true);
check(button.disabled,'Caption track options are used only when the current player exposes them');unsupported.dispose();
const missing=new window.BSCTVCaptions({dataset:{},querySelector:()=>null});missing.attach(api);missing.dispose();check(true,'Widgets with hidden caption controls retain their original behaviour');
console.log(`OK ${checks} caption SDK and lifecycle checks.`);
