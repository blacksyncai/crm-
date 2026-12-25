import { Clerk } from '@clerk/clerk-js';

const element = document.getElementById('clerk-config');
const root = document.querySelector<HTMLDivElement>('#clerk-root');
const status = document.getElementById('clerk-status');
const error = document.getElementById('clerk-error');
const switchButton = document.getElementById('clerk-switch');
const shell = document.getElementById('bs-auth');
const heading = document.getElementById('bs-auth-heading');
const sub = document.getElementById('bs-auth-sub');
const step = (name: string) => {
  const items = Array.from(document.querySelectorAll<HTMLLIElement>('.bs-auth-steps li'));
  const at = items.findIndex(li => li.dataset.step === name);
  items.forEach((li, i) => { li.classList.toggle('is-done', i < at); li.classList.toggle('is-active', i === at); });
};
const connecting = (on: boolean) => {
  shell?.classList.toggle('is-connecting', on);
  if (on) {
    if (heading) heading.textContent = 'Opening your workspace';
    if (sub) sub.textContent = 'This takes a second.';
  }
};

async function start() {
  if (!element || !root) return;
  const config = JSON.parse(element.textContent || '{}') as {publishableKey: string; issuer: string; exchangeUrl: string; loginUrl: string; clerkUrl: string; mode: string};
  const clerk = new Clerk(config.publishableKey);
  const ui = await new Promise<unknown>((resolve, reject) => {
    const script = document.createElement('script');
    script.src = config.issuer + '/npm/@clerk/ui@1/dist/ui.browser.js';
    script.async = true;
    script.crossOrigin = 'anonymous';
    script.onload = () => resolve((window as unknown as {__internal_ClerkUICtor: unknown}).__internal_ClerkUICtor);
    script.onerror = () => reject(new Error('Secure sign-in could not load. Check your connection and refresh, or sign in with a password below.'));
    document.head.append(script);
  });
  await clerk.load({
    ui: {ClerkUI: ui as never},
    taskUrls: {'choose-organization': config.clerkUrl, 'reset-password': config.clerkUrl, 'setup-mfa': config.clerkUrl},
  });
  if (config.mode === 'logout') {
    await clerk.signOut({redirectUrl: config.loginUrl});
    return;
  }
  const appearance = {
    variables: {colorPrimary: '#14202a', borderRadius: '1rem', fontFamily: 'inherit'},
    elements: {header: {display: 'none'}, cardBox: {boxShadow: '0 24px 48px -24px #14202a33, 0 0 0 1px #14202a0d', borderRadius: '24px'}},
  };
  let exchanging = false;
  let view = '';
  let cleanup = () => {};
  const mount = (key: string, render: () => void, unmount: () => void) => {
    if (view === key) return;
    cleanup();
    root.replaceChildren();
    view = key;
    cleanup = unmount;
    render();
  };
  const bridge = async () => {
    // Pending sessions still need organization selection, password reset or MFA.
    // They must never be exchanged for a CRM session.
    if (exchanging || !clerk.session || clerk.session.status !== 'active' || clerk.session.currentTask) return;
    exchanging = true;
    mount('connecting', () => {}, () => {});
    connecting(true);
    step('account');
    try {
      const exchange = async (fresh: boolean) => {
        const token = await clerk.session!.getToken(fresh ? {skipCache: true} : undefined);
        return fetch(config.exchangeUrl, {
          method: 'POST',
          headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content || ''},
          body: JSON.stringify({token}),
        });
      };
      let response = await exchange(false);
      // Right after sign-up Clerk can take a moment to activate the new session: try once more with a fresh token.
      if (response.status === 401) {
        const first = await response.clone().json().catch(() => ({}));
        if (first.reason && first.reason !== 'application_mismatch') {
          await new Promise((resolve) => setTimeout(resolve, 1500));
          response = await exchange(true);
        }
      }
      // An expired page token (a long sign-up form) is fixed by reloading the page, not by signing in again.
      if (response.status === 419) {
        window.location.reload();
        return;
      }
      const data = await response.json();
      if (!response.ok) throw new Error(data.message || 'We could not find a workspace for this account.');
      step('open');
      window.location.assign(data.url);
    } catch (cause) {
      connecting(false);
      if (heading) heading.textContent = 'Sign-in needs a hand';
      if (sub) sub.textContent = 'Your Clerk sign-in worked, but the CRM could not open your workspace.';
      if (status) status.textContent = '';
      if (error) {
        error.textContent = cause instanceof Error ? cause.message : 'Sign-in could not finish.';
        error.hidden = false;
      }
      if (switchButton) switchButton.hidden = false;
      exchanging = false;
    }
  };
  const renderSession = async () => {
    const session = clerk.session;
    if (session?.currentTask) {
      const task = session.currentTask.key;
      const props = {redirectUrlComplete: config.clerkUrl, appearance};
      if (status) status.textContent = 'Complete your account setup to continue.';
      if (error) error.hidden = true;
      if (switchButton) switchButton.hidden = false;
      if (task === 'choose-organization') {
        mount(task, () => clerk.mountTaskChooseOrganization(root, props), () => clerk.unmountTaskChooseOrganization(root));
      } else if (task === 'reset-password') {
        mount(task, () => clerk.mountTaskResetPassword(root, props), () => clerk.unmountTaskResetPassword(root));
      } else if (task === 'setup-mfa') {
        mount(task, () => clerk.mountTaskSetupMFA(root, props), () => clerk.unmountTaskSetupMFA(root));
      }
      return;
    }
    if (session) {
      if (session.status !== 'active') {
        if (status) status.textContent = 'Finishing your account setup…';
        if (switchButton) switchButton.hidden = false;
        return;
      }
      if (config.mode === 'account') {
        mount('account', () => clerk.mountUserProfile(root, {routing: 'hash'}), () => clerk.unmountUserProfile(root));
        if (status) status.textContent = '';
      } else await bridge();
      return;
    }
    if (status) status.textContent = '';
    if (config.mode === 'signup') {
      mount('signup', () => clerk.mountSignUp(root, {routing: 'hash', forceRedirectUrl: config.clerkUrl, signInUrl: config.clerkUrl, appearance}), () => clerk.unmountSignUp(root));
    } else {
      mount('login', () => clerk.mountSignIn(root, {routing: 'hash', forceRedirectUrl: config.clerkUrl, signUpUrl: config.clerkUrl + '?signup=1', signUpForceRedirectUrl: config.clerkUrl, appearance}), () => clerk.unmountSignIn(root));
    }
  };
  switchButton?.addEventListener('click', () => clerk.signOut({redirectUrl: config.clerkUrl}));
  clerk.addListener(() => {void renderSession()});
  await renderSession();
}

start().catch(cause => {
  connecting(false);
  root?.replaceChildren(Object.assign(document.createElement('span'), {hidden: true}));
  if (status) status.textContent = '';
  if (error) {
    error.textContent = cause instanceof Error ? cause.message : 'Unable to load secure sign-in.';
    error.hidden = false;
  }
});
