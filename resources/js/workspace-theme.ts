const palettes=['mono','pastel','ocean','sage'];
const read=(key:string,fallback:string)=>{try{return localStorage.getItem(key)||fallback}catch{return fallback}};
function applyTheme(){
  const theme=read('blacksync-corbel-theme','light')==='dark'?'dark':'light';
  const saved=read('blacksync-corbel-palette','mono');
  const palette=palettes.includes(saved)?saved:'mono';
  document.body.dataset.theme=theme;document.body.dataset.palette=palette;
  document.documentElement.classList.toggle('dark',theme==='dark');
  document.querySelectorAll<HTMLButtonElement>('[data-corbel-theme]').forEach(button=>{button.setAttribute('aria-label',theme==='dark'?'Use light theme':'Use dark theme');const icon=button.querySelector('[data-corbel-theme-icon]');if(icon)icon.textContent=theme==='dark'?'☀︎':'☾'});
  document.querySelectorAll<HTMLButtonElement>('[data-corbel-palette]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.corbelPalette===palette)));
}
const panel=document.getElementById('cw-more-panel');const shade=document.querySelector<HTMLElement>('.cw-more-shade');let returnFocus:HTMLElement|null=null;
function closePanel(){if(!panel)return;panel.hidden=true;if(shade)shade.hidden=true;document.querySelector('[data-corbel-more]')?.setAttribute('aria-expanded','false');returnFocus?.focus()}
document.addEventListener('click',event=>{
  const target=event.target as Element;
  if(target.closest('[data-corbel-more]')&&panel){returnFocus=target.closest('button');panel.hidden=!panel.hidden;if(shade)shade.hidden=panel.hidden;document.querySelector('[data-corbel-more]')?.setAttribute('aria-expanded',String(!panel.hidden));if(!panel.hidden)panel.querySelector<HTMLButtonElement>('button')?.focus()}
  if(target.closest('[data-corbel-close]'))closePanel();
  const choice=target.closest<HTMLButtonElement>('[data-corbel-palette]');
  if(choice){try{localStorage.setItem('blacksync-corbel-palette',choice.dataset.corbelPalette||'mono')}catch{}applyTheme();window.dispatchEvent(new Event('blacksync-theme-change'))}
  if(target.closest('[data-corbel-theme]')){try{localStorage.setItem('blacksync-corbel-theme',document.body.dataset.theme==='dark'?'light':'dark')}catch{}applyTheme();window.dispatchEvent(new Event('blacksync-theme-change'))}
});
document.addEventListener('keydown',event=>{
  if(!panel||panel.hidden)return;
  if(event.key==='Escape'){event.preventDefault();closePanel()}
  if(event.key==='Tab'){const items=[...panel.querySelectorAll<HTMLElement>('a[href],button:not([disabled]),input,select')];if(event.shiftKey&&document.activeElement===items[0]){event.preventDefault();items.at(-1)?.focus()}else if(!event.shiftKey&&document.activeElement===items.at(-1)){event.preventDefault();items[0]?.focus()}}
});
window.addEventListener('storage',event=>{if(event.key?.startsWith('blacksync-corbel-')){applyTheme();window.dispatchEvent(new Event('blacksync-theme-change'))}});
window.addEventListener('blacksync-theme-change',applyTheme);
applyTheme();
