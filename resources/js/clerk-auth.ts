import { Clerk } from '@clerk/clerk-js';
const element=document.getElementById('clerk-config');
const root=document.querySelector<HTMLDivElement>('#clerk-root');
const status=document.getElementById('clerk-status');
const error=document.getElementById('clerk-error');
const switchButton=document.getElementById('clerk-switch');
async function start(){
  if(!element||!root)return;
  const config=JSON.parse(element.textContent||'{}') as {publishableKey:string;issuer:string;exchangeUrl:string;loginUrl:string;clerkUrl:string;mode:string};
  const clerk=new Clerk(config.publishableKey);
  const ui=await new Promise<unknown>((resolve,reject)=>{const script=document.createElement('script');script.src=config.issuer+'/npm/@clerk/ui@1/dist/ui.browser.js';script.async=true;script.crossOrigin='anonymous';script.onload=()=>resolve((window as unknown as {__internal_ClerkUICtor:unknown}).__internal_ClerkUICtor);script.onerror=()=>reject(new Error('Clerk could not load. Try again or use the existing CRM login.'));document.head.append(script)});
  await clerk.load({ui:{ClerkUI:ui as never}});
  if(config.mode==='logout'){await clerk.signOut({redirectUrl:config.loginUrl});return}
  let exchanging=false;
  const bridge=async()=>{
    if(exchanging||!clerk.session)return;
    exchanging=true;
    if(status)status.textContent='Connecting your CRM account…';
    try{
      const token=await clerk.session.getToken();
      const response=await fetch(config.exchangeUrl,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content||''},body:JSON.stringify({token})});
      const data=await response.json();if(!response.ok)throw new Error(data.message||'The CRM could not verify this account.');
      window.location.assign(data.url);
    }catch(cause){if(status)status.textContent='';if(error){error.textContent=cause instanceof Error?cause.message:'Sign-in could not finish.';error.hidden=false}if(switchButton)switchButton.hidden=false;exchanging=false}
  };
  switchButton?.addEventListener('click',()=>clerk.signOut({redirectUrl:config.clerkUrl}));
  if(clerk.session){if(config.mode==='account'){clerk.mountUserProfile(root,{routing:'hash'});if(status)status.textContent=''}else await bridge();return}
  if(status)status.textContent='';
  const appearance={variables:{colorPrimary:'#14202a',borderRadius:'1rem'}};
  if(config.mode==='signup')clerk.mountSignUp(root,{routing:'hash',forceRedirectUrl:config.clerkUrl,signInUrl:config.clerkUrl,appearance});
  else clerk.mountSignIn(root,{routing:'hash',forceRedirectUrl:config.clerkUrl,signUpUrl:config.clerkUrl+'?signup=1',signUpForceRedirectUrl:config.clerkUrl,appearance});
  clerk.addListener(({session})=>{if(session)void bridge()});
}
start().catch(cause=>{if(status)status.textContent='';if(error){error.textContent=cause instanceof Error?cause.message:'Unable to load secure sign-in.';error.hidden=false}});
