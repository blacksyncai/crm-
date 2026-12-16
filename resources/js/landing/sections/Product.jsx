import { useState } from 'react';
import { Arrow, Reveal, Shot, useConfig } from './shared.jsx';

export function WorksWith() {
    const tools = ['Gmail', 'Outlook', 'Plivo', 'Claude', 'ChatGPT', 'Mistral', 'Clerk', 'Close import'];

    return (
        <section className="bs-works">
            <p><b>One workspace</b> for the tools<br />your sales team already uses</p>
            <ul>{tools.map((tool) => <li key={tool}>{tool}</li>)}</ul>
        </section>
    );
}

const roles = [
    { name: 'Sales reps', layers: 1, text: 'One inbox of follow-ups, click-to-call from any lead, and email that logs itself. Less admin, more conversations.' },
    { name: 'Sales managers', layers: 3, text: 'Assign leads and tasks, watch the pipeline move, and see who is calling, booking and closing this week.' },
    { name: 'Founders', layers: 2, text: 'Revenue, win rate and pipeline value on one screen. Know which deals will land before the month ends.' },
    { name: 'Operations', layers: 4, text: 'Workflows, imports, phone numbers and permissions in one place, with every action on the timeline.' },
];

function Plates({ layers }) {
    return (
        <div className="bs-plates" aria-hidden="true">
            {Array.from({ length: layers }, (_, index) => <span key={index} style={{ '--i': index, '--n': layers }} />)}
        </div>
    );
}

export function Roles() {
    return (
        <section className="bs-roles" id="product">
            <div className="bs-wrap">
                <Reveal className="bs-split-head">
                    <div><p className="bs-eyebrow">Built for every seat</p><h2>For every role<br />on a sales team</h2></div>
                    <p className="bs-lede">Whether one person does it all or a whole floor is dialing, BlackSync keeps everyone working from the same record.</p>
                </Reveal>
                <div className="bs-role-grid">
                    {roles.map((role, index) => (
                        <Reveal key={role.name} className="bs-role" delay={index * 80}>
                            <Plates layers={role.layers} />
                            <h3>{role.name}</h3>
                            <p>{role.text}</p>
                        </Reveal>
                    ))}
                </div>
            </div>
        </section>
    );
}

const features = [
    { title: 'Your follow-up queue', text: 'Overdue, due today and upcoming, across email, calls, meetings and tasks. Clear it top to bottom.', shot: ['inbox', '50% 30%', 1.35], wide: true, dark: true },
    { title: 'A pipeline you can drag', text: 'Every deal by stage with value, owner and close date. Overdue deals flag themselves.', shot: ['pipeline', '60% 40%', 1.6] },
    { title: 'The whole account on one page', text: 'Contacts, deals, notes, calls and emails on one timeline. Log a call or send an email without leaving it.', shot: ['lead', '45% 35%', 1.5] },
    { title: 'Email that files itself', text: 'Connect Gmail or Outlook. Replies land on the right lead, and you can send from the CRM.', shot: ['inbox', '30% 70%', 1.9] },
    { title: 'Know who fits', text: 'BlackSync scores every company on how well it fits and suggests the angle to open with.', shot: ['fit', '0% 45%', 1.6] },
];

export function Features() {
    return (
        <section className="bs-features">
            <div className="bs-wrap">
                <Reveal className="bs-split-head">
                    <div><p className="bs-eyebrow">The workspace</p><h2>Everything your team<br />sells from, in one place</h2></div>
                    <p className="bs-lede">Leads, deals, email and tasks share one record, so nobody asks “did anyone call them?” again.</p>
                </Reveal>
                <div className="bs-bento">
                    {features.map((feature, index) => (
                        <Reveal key={feature.title} className={`bs-card ${feature.wide ? 'is-wide' : ''} ${feature.dark ? 'is-dark' : ''}`} delay={(index % 3) * 70}>
                            <div className="bs-card-art"><Shot name={feature.shot[0]} position={feature.shot[1]} zoom={feature.shot[2]} alt="" /></div>
                            <h3>{feature.title}</h3>
                            <p>{feature.text}</p>
                        </Reveal>
                    ))}
                </div>
            </div>
        </section>
    );
}

const calling = [
    { title: 'Click to call from any lead', text: 'Pick your caller ID and call from the browser, or have BlackSync ring your phone first.' },
    { title: 'Inbound rings in the CRM', text: 'Calls to your number ring whoever owns it, with the lead on screen. Missed calls go to voicemail.' },
    { title: 'Recorded and transcribed', text: 'Turn on auto-record and every call lands on the timeline with its recording and transcript.' },
    { title: 'Claim local numbers', text: 'Search by state or area code and claim a number for each rep in a couple of clicks.' },
];

export function Calling() {
    const [active, setActive] = useState(0);

    return (
        <section className="bs-calling" id="calling">
            <div className="bs-wrap">
                <Reveal className="bs-split-head">
                    <div><p className="bs-eyebrow">Calling</p><h2>A phone built into<br />every lead</h2></div>
                    <p className="bs-lede">No separate dialer, no copy-pasting numbers. Calls, voicemails and recordings live with the deal they belong to.</p>
                </Reveal>
                <div className="bs-calling-body">
                    <ol className="bs-steps">
                        {calling.map((item, index) => (
                            <li key={item.title} className={active === index ? 'active' : ''}>
                                <button type="button" onClick={() => setActive(index)} aria-expanded={active === index}><span className="bs-step-dot" />{item.title}</button>
                                <p>{item.text}</p>
                            </li>
                        ))}
                    </ol>
                    <Reveal className="bs-calling-art"><Shot name="phone" position="78% 20%" zoom={1.55} alt="The BlackSync phone panel open on a lead" /></Reveal>
                </div>
            </div>
        </section>
    );
}

export function CtaBand() {
    const { signUpUrl, signInUrl, appUrl } = useConfig();

    return (
        <section className="bs-cta-band">
            <Reveal className="bs-wrap">
                <div className="bs-cta-card">
                    <svg className="bs-wave" viewBox="0 0 600 220" preserveAspectRatio="none" aria-hidden="true">
                        <path d="M0 200 C 90 190 140 120 210 150 S 330 40 400 110 S 520 10 600 60 L600 220 L0 220Z" />
                    </svg>
                    <h2>Bring your whole team.<br />Start calling today.</h2>
                    <p>Create your account, get approved by your admin, and your leads, inbox and phone are ready.</p>
                    <div className="bs-actions">
                        {appUrl ? <a className="bs-button light" href={appUrl}>Open your CRM</a> : <>
                            <a className="bs-button light" href={signUpUrl}>Create your account</a>
                            <a className="bs-button ghost" href={signInUrl}>Sign in</a>
                        </>}
                    </div>
                </div>
            </Reveal>
        </section>
    );
}

export function Reports() {
    const items = [
        ['Pipeline value', 'Open and weighted pipeline by stage, owner and close date.', 'dashboard', '50% 0%'],
        ['Win rate', 'What closes, what stalls and how long each stage takes.', 'reports', '50% 0%'],
        ['Deals by stage', 'Every open deal, its value and how long it has sat there.', 'pipeline', '50% 0%'],
        ['Leaderboard', 'Points for finished tasks keep the team moving.', 'tasks', '50% 0%'],
    ];
    const [active, setActive] = useState(0);

    return (
        <section className="bs-reports" id="reports">
            <div className="bs-wrap">
                <Reveal className="bs-center-head">
                    <p className="bs-eyebrow">Reports</p>
                    <h2>See revenue as it happens.<br />Know what closes next.</h2>
                    <a className="bs-link" href="#product">Explore the workspace <Arrow /></a>
                </Reveal>
                <Reveal className="bs-report-frame"><Shot key={active} name={items[active][2]} position={items[active][3]} alt={`BlackSync reports: ${items[active][0]}`} /></Reveal>
                <div className="bs-report-tabs">
                    {items.map(([title, text], index) => (
                        <button key={title} type="button" className={active === index ? 'active' : ''} onClick={() => setActive(index)}>
                            <i /><b>{title}</b><span>{text}</span>
                        </button>
                    ))}
                </div>
            </div>
        </section>
    );
}

export function Tasks() {
    return (
        <section className="bs-tasks">
            <div className="bs-wrap bs-tasks-grid">
                <Reveal>
                    <p className="bs-eyebrow">Tasks</p>
                    <h2>Turn follow-ups into<br />a game the team wins</h2>
                    <p className="bs-lede">Assign work to a teammate, attach it to a client and move it from To do to Done. Finishing earns points, with a bonus for being on time.</p>
                    <ul className="bs-checks">
                        <li>Kanban board that stays in sync for everyone</li>
                        <li>Weekly and monthly leaderboard</li>
                        <li>Tasks finished from the inbox count too</li>
                    </ul>
                </Reveal>
                <Reveal className="bs-tasks-art" delay={100}><Shot name="tasks" position="0% 0%" zoom={1.2} alt="The BlackSync task board" /></Reveal>
            </div>
        </section>
    );
}
