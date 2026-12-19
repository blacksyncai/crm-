import { createContext, useContext, useEffect, useRef, useState } from 'react';

export const ConfigContext = createContext(null);

export function useConfig() {
    const config = useContext(ConfigContext);

    return { ...config, asset: (path) => (path === 'icon' ? config.iconUrl : config.assetBase + path) };
}

export function Spark() {
    return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="m11 3 2 6 6 2-6 2-2 6-2-6-6-2 6-2Z" /><path d="M19 2v5M16.5 4.5h5M4 18v4M2 20h4" /></svg>;
}

/** The BlackSync tile, as in the CRM's top bar. */
export function Mark({ src, className = '' }) {
    return <span className={'bs-mark ' + className}><img src={src} alt="" /></span>;
}

export function Arrow() {
    return <svg viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" aria-hidden="true"><path d="M6 3.5 10.5 8 6 12.5" /></svg>;
}

/** A crop of a real CRM screen. */
export function Shot({ name, position = 'center', zoom = 1, alt }) {
    const { asset } = useConfig();

    return (
        <div className="bs-crop">
            <img src={asset(`screens/${name}.webp`)} alt={alt} loading="lazy" style={{ objectPosition: position, transform: zoom !== 1 ? `scale(${zoom})` : undefined, transformOrigin: position }} />
        </div>
    );
}

/** Fades content up the first time it scrolls into view. */
export function Reveal({ as: Tag = 'div', className = '', children, delay = 0, ...rest }) {
    const ref = useRef(null);
    const [shown, setShown] = useState(false);
    useEffect(() => {
        const node = ref.current;
        if (! ('IntersectionObserver' in window)) { setShown(true); return undefined; }
        const observer = new IntersectionObserver(([entry]) => {
            if (entry.isIntersecting) { setShown(true); observer.disconnect(); }
        }, { rootMargin: '0px 0px -10% 0px' });
        observer.observe(node);

        return () => observer.disconnect();
    }, []);

    return <Tag ref={ref} className={`bs-reveal ${shown ? 'is-in' : ''} ${className}`} style={{ transitionDelay: delay + 'ms' }} {...rest}>{children}</Tag>;
}

export function Header() {
    const { signUpUrl, signInUrl, appUrl, asset } = useConfig();
    const [open, setOpen] = useState(false);
    const links = [['Product', '#product'], ['Calling', '#calling'], ['AI agents', '#agents'], ['Reports', '#reports'], ['Integrations', '#integrations']];

    return (
        <header className="bs-header">
            <nav>
                <a className="bs-logo" href="#top" aria-label="BlackSync home"><img src={asset('icon')} alt="" width="32" height="32" /><b>BlackSync</b></a>
                <div className="bs-nav-items">{links.map(([label, href]) => <a key={href} href={href}>{label}</a>)}</div>
                <div className="bs-accounts">
                    {appUrl ? <a className="bs-button small primary" href={appUrl}>Open CRM</a> : <>
                        <a className="bs-signin" href={signInUrl}>Sign in</a>
                        <a className="bs-button small primary" href={signUpUrl}>Start free trial</a>
                    </>}
                </div>
                <button className="bs-burger" type="button" aria-label="Menu" aria-expanded={open} onClick={() => setOpen(! open)}><span /><span /></button>
            </nav>
            {open && (
                <div className="bs-mobile-menu" onClick={() => setOpen(false)}>
                    {links.map(([label, href]) => <a key={href} href={href}>{label}</a>)}
                    {appUrl ? <a className="bs-button primary" href={appUrl}>Open CRM</a> : <>
                        <a className="bs-button" href={signInUrl}>Sign in</a>
                        <a className="bs-button primary" href={signUpUrl}>Start free trial</a>
                    </>}
                </div>
            )}
        </header>
    );
}
