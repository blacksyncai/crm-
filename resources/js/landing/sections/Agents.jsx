import { useEffect, useState } from 'react';
import { Arrow, Mark, Reveal, Spark, useConfig } from './shared.jsx';

const conversation = [
    { who: 'you', text: 'Which deals over $10k haven’t heard from us in two weeks?' },
    { who: 'agent', text: 'Three. Harbor Dental ($24,000, Proposal), Northwind Logistics ($18,500, Negotiation) and Pinecrest Realty ($12,000, Qualified). Want follow-ups drafted?' },
    { who: 'you', text: 'Yes, and add a call task for tomorrow on each.' },
    { who: 'agent', text: 'Done. Three drafts are in your inbox for review and three call tasks are due tomorrow at 10:00.' },
];

export function Agents() {
    const { asset } = useConfig();
    const [shown, setShown] = useState(1);

    useEffect(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) { setShown(conversation.length); return undefined; }
        const timer = setInterval(() => setShown((count) => (count >= conversation.length ? 1 : count + 1)), 2600);

        return () => clearInterval(timer);
    }, []);

    return (
        <section className="bs-agents" id="agents">
            <div className="bs-wrap bs-agents-grid">
                <Reveal>
                    <p className="bs-eyebrow">AI agents</p>
                    <h2>Your AI assistant<br />works the CRM too</h2>
                    <p className="bs-lede">Connect Claude, ChatGPT or any MCP client and ask it to find deals, log calls, draft emails and create tasks. It only sees what your account can see.</p>
                    <ul className="bs-checks">
                        <li>Search leads, contacts and deals in plain language</li>
                        <li>Create tasks, notes and activities for you</li>
                        <li>Draft emails you approve before they send</li>
                    </ul>
                </Reveal>
                <Reveal className="bs-chat" delay={100}>
                    <div className="bs-chat-bar"><i /><i /><i /><span>Assistant · BlackSync connected</span></div>
                    <div className="bs-chat-body" aria-live="polite">
                        {conversation.slice(0, shown).map((message, index) => (
                            <div key={index} className={`bs-msg ${message.who}`}>
                                {message.who === 'agent' && <Mark src={asset('icon')} className="tiny" />}
                                <p>{message.text}</p>
                            </div>
                        ))}
                    </div>
                    <div className="bs-chat-input"><Spark /><span>Ask about your pipeline…</span></div>
                </Reveal>
            </div>
        </section>
    );
}

export function Setup() {
    const { mcpUrl } = useConfig();
    const [copied, setCopied] = useState(false);
    const copy = () => {
        navigator.clipboard?.writeText(mcpUrl).then(() => { setCopied(true); setTimeout(() => setCopied(false), 1600); });
    };

    return (
        <section className="bs-dark bs-setup">
            <div className="bs-wrap">
                <Reveal className="bs-center-head">
                    <p className="bs-eyebrow">Two-minute setup</p>
                    <h2>Connect your assistant<br />in two steps</h2>
                </Reveal>
                <div className="bs-setup-grid">
                    <Reveal className="bs-setup-card">
                        <span className="bs-num">1</span>
                        <h3>Add the BlackSync connector</h3>
                        <p>In Claude, ChatGPT or another MCP client, add a custom connector with this address.</p>
                        <button type="button" className="bs-code" onClick={copy}><code>{mcpUrl}</code><span>{copied ? 'Copied' : 'Copy'}</span></button>
                    </Reveal>
                    <Reveal className="bs-setup-card" delay={100}>
                        <span className="bs-num">2</span>
                        <h3>Sign in and approve</h3>
                        <p>Sign in with your BlackSync account and approve access. The assistant works with your permissions, nothing more.</p>
                        <div className="bs-code is-ok"><code>✓ BlackSync connected</code></div>
                    </Reveal>
                </div>
            </div>
        </section>
    );
}

const integrations = [
    ['Gmail', 'Two-way email sync and sending'],
    ['Outlook', 'Microsoft 365 mailboxes'],
    ['Plivo', 'Calling, numbers and recording'],
    ['Claude', 'MCP connector'],
    ['ChatGPT', 'MCP connector'],
    ['Mistral', 'MCP connector'],
    ['Clerk', 'Secure sign-in'],
    ['Webhooks', 'Send events anywhere'],
    ['Close', 'Import leads and history'],
    ['CSV', 'Bulk import and export'],
];

export function Integrations() {
    return (
        <section className="bs-dark bs-integrations" id="integrations">
            <div className="bs-wrap">
                <Reveal className="bs-split-head">
                    <div><p className="bs-eyebrow">Integrations</p><h2>Plugs into the way<br />you already work</h2></div>
                    <p className="bs-lede">Bring your mailbox, phone numbers and AI tools. Everything lands on the same lead record.</p>
                </Reveal>
                <div className="bs-int-grid">
                    {integrations.map(([name, text], index) => (
                        <Reveal key={name} className="bs-int" delay={(index % 5) * 50}>
                            <span className="bs-int-badge">{name.slice(0, 2)}</span>
                            <b>{name}</b>
                            <span>{text}</span>
                        </Reveal>
                    ))}
                </div>
            </div>
        </section>
    );
}

export function Closing() {
    const { signUpUrl, signInUrl, appUrl, asset } = useConfig();

    return (
        <section className="bs-closing">
            <Reveal className="bs-wrap bs-closing-inner">
                <Mark src={asset('icon')} className="big" />
                <h2>Start selling from<br /><span className="bs-gradient">one workspace</span></h2>
                <p>30 days free, no card needed. Then $14 per user a month. Your business gets its own private workspace.</p>
                <div className="bs-actions">
                    {appUrl ? <a className="bs-button primary" href={appUrl}>Open your CRM <Arrow /></a> : <>
                        <a className="bs-button primary" href={signUpUrl}>Start free trial <Arrow /></a>
                        <a className="bs-button" href={signInUrl}>Sign in</a>
                    </>}
                </div>
            </Reveal>
        </section>
    );
}

export function Footer() {
    const { signUpUrl, signInUrl, asset } = useConfig();
    const columns = [
        ['Product', [['Workspace', '#product'], ['Calling', '#calling'], ['Reports', '#reports'], ['AI agents', '#agents']]],
        ['Connect', [['Integrations', '#integrations'], ['MCP setup', '#agents']]],
        ['Account', [['Start free trial', signUpUrl], ['Sign in', signInUrl]]],
    ];

    return (
        <footer className="bs-footer">
            <div className="bs-wrap">
                <div className="bs-footer-top">
                    <div className="bs-footer-brand">
                        <a className="bs-logo" href="#top"><img src={asset('icon')} alt="" width="32" height="32" /><b>BlackSync</b></a>
                        <p>The CRM that calls, follows up and closes.</p>
                    </div>
                    {columns.map(([title, links]) => (
                        <div key={title} className="bs-footer-col">
                            <h4>{title}</h4>
                            {links.map(([label, href]) => <a key={label} href={href}>{label}</a>)}
                        </div>
                    ))}
                </div>
                <div className="bs-wordmark" aria-hidden="true">blacksync</div>
                <p className="bs-copy">© {new Date().getFullYear()} BlackSync</p>
            </div>
        </footer>
    );
}
