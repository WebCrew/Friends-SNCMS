/* © Andreas Holzer · @WebCrew · Net-Twin.de. Disposable localhost fixture only. */
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const base = new URL(process.env.FRIENDS_TEST_URL || 'http://127.0.0.1:8099/');
if (!['127.0.0.1','localhost'].includes(base.hostname) || process.env.FRIENDS_DESIGN_FIXTURE !== '1') throw Error('Explicit disposable localhost fixture required.');
const password = process.env.FRIENDS_TEST_PASSWORD;
if (!password) throw Error('Set the disposable fixture password.');
let checks = 0;
const check = (ok,label) => { assert.ok(ok,label); checks++; console.log('PASS '+label); };
class Client {
  cookies = new Map();
  async request(route,fields=null,token=this.csrf) {
    const url = new URL('index.php',base); url.search = new URLSearchParams({r:route,section:'design'});
    let body;
    if (fields) { body = new FormData(); body.set('csrf',token || ''); for (const [k,v] of Object.entries(fields)) body.set(k,v); }
    const response = await fetch(url,{method:body?'POST':'GET',body,redirect:'manual',headers:{Cookie:[...this.cookies].map(([k,v])=>k+'='+v).join('; ')}});
    for (const cookie of response.headers.getSetCookie()) { const pair=cookie.split(';')[0],at=pair.indexOf('=');this.cookies.set(pair.slice(0,at),pair.slice(at+1)); }
    return response;
  }
  async login(identity) {
    let html = await (await this.request('login')).text(); this.csrf = /name="csrf" value="([a-f0-9]+)"/.exec(html)[1];
    await this.request('login',{action:'login',identity,password});
    html = await (await this.request('feed')).text(); this.csrf = /name="csrf" value="([a-f0-9]+)"/.exec(html)[1];
  }
}
const admin = new Client(); await admin.login('andreas');
await admin.request('admin',{action:'admin_settings',site_name:'Design fixture',theme:'friends',registration:'1'});
await admin.request('admin',{action:'design_reset',design_theme:'friends'});
const panel = await (await admin.request('admin')).text();
check(panel.includes('data-design-form'),'administrator can open Design panel');
const fields = {action:'design_save',design_theme:'friends',design_enabled:'1',design_font:'serif',design_mode:'dark',design_radius:'8'};
for (const match of panel.matchAll(/name="(colors\[[^\"]+)" value="(#[a-f0-9]{6})"/g)) fields[match[1]] = match[2];
check(Object.keys(fields).filter(k=>k.startsWith('colors[')).length===34,'both complete palettes are submitted');
fields['colors[dark][accent]'] = '#ddaa77';
await admin.request('admin',fields,'wrong-token');
check(!(await (await admin.request('theme_css')).text()).includes('#ddaa77'),'invalid CSRF cannot change design');
await admin.request('admin',fields);
let css = await (await admin.request('theme_css')).text();
check(css.includes('--accent:#ddaa77;') && css.includes('--card-radius:8px;'),'valid POST persists CSS overrides');
let html = await (await admin.request('feed')).text();
check(html.includes('data-mode="dark"'),'server supplies administrator default mode');
await admin.request('admin',{...fields,'colors[dark][accent]':'#ffffff;display:none'});
css = await (await admin.request('theme_css')).text();
check(css.includes('--accent:#ddaa77;') && !css.includes('display:none'),'CSS injection refused without partial save');
await admin.request('admin',{...fields,logo_light:new Blob(['<svg onload="alert(1)"/>'],{type:'image/png'})});
check(!(await (await admin.request('feed')).text()).includes('theme-logo-light'),'disguised SVG logo refused');
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAACgAAAAUCAIAAABwJOjsAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAJ0lEQVRIiWPUCJjGMBCAaUBsHbV41OJRi0ctHrV41OJRi0ctHhAAALzoATZgOSgZAAAAAElFTkSuQmCC','base64');
// Synthetic solid-color logo; no real user media.
const logo = process.env.FRIENDS_TEST_LOGO ? await readFile(process.env.FRIENDS_TEST_LOGO) : png;
await admin.request('admin',{...fields,logo_light:new Blob([logo],{type:'image/png'})});
html = await (await admin.request('feed')).text();
check(html.includes('theme-logo-light'),'valid logo is used by site header');
const asset = new URL('index.php?r=theme_asset&slot=logo_light',base);
let response = await fetch(asset);
check(response.status===200 && response.headers.get('content-type')==='image/png','logo served as local PNG even on guest pages');
const member = new Client(); await member.login('mira');
check((await member.request('admin')).status===403,'member cannot view design administration');
await member.request('admin',{...fields,'colors[dark][accent]':'#abcdef'});
check(!(await (await admin.request('theme_css')).text()).includes('#abcdef'),'member cannot mutate design');
if (process.env.FRIENDS_THEME_PACKAGE) {
  const zip = await readFile(process.env.FRIENDS_THEME_PACKAGE);
  await admin.request('admin',{action:'package_install',type:'themes',current_password:password,trust_package:'1',package:new Blob([zip],{type:'application/zip'})});
  const packageId = process.env.FRIENDS_THEME_ID;
  if (!packageId || !/^[a-z][a-z0-9-]{0,39}$/.test(packageId)) throw Error('Set expected fixture package ID.');
  await admin.request('admin',{action:'theme_toggle',theme:packageId});
  await admin.request('admin',{action:'admin_settings',site_name:'Design fixture',theme:packageId,registration:'1'});
  html = await (await admin.request('feed')).text();
  check(html.includes('theme-art-card') && html.includes('slot=artwork'),'uploaded theme activates with local artwork');
  response = await fetch(new URL('index.php?r=theme_asset&slot=artwork',base));
  check(response.status===200 && response.headers.get('content-type')==='image/png','installed theme artwork served safely');
  await admin.request('admin',{action:'design_save',...fields,'colors[dark][accent]':'#abcdef'});
  check(!(await (await admin.request('theme_css')).text()).includes('#abcdef'),'old form cannot overwrite newly activated theme');
  await admin.request('admin',{action:'admin_settings',site_name:'Design fixture',theme:'friends',registration:'1'});
  check((await (await admin.request('theme_css')).text()).includes('#ddaa77'),'returning to previous theme restores its customization');
}
await admin.request('admin',{action:'design_reset',design_theme:'friends'});
check((await (await admin.request('theme_css')).text())==='','reset removes overrides');
check(!(await (await admin.request('feed')).text()).includes('theme-logo-light'),'reset removes active logo references');
response = await fetch(new URL('index.php?r=theme_asset&slot=../../config',base));
check(response.status===404,'asset route rejects traversal');
response = await fetch(new URL('themes/friends/manifest.json',base));
check(response.status===403,'theme directory remains HTTP protected');
console.log(`\n${checks} design HTTP checks passed.`);
