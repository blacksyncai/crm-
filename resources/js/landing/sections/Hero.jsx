import { useEffect, useRef, useState } from 'react';
import { Mark, Spark, useConfig } from './shared.jsx';

const tabs = [
    { label: 'Inbox', image: 'inbox', title: 'Every follow-up in one queue', duration: 6500 },
    { label: 'Pipeline', image: 'pipeline', title: 'Drag deals to close', duration: 6500 },
    { label: 'Calling', image: 'phone', title: 'Call from the browser', duration: 7000 },
    { label: 'Tasks', image: 'tasks', title: 'Work the team actually finishes', duration: 6500 },
    { label: 'Reports', image: 'dashboard', title: 'Know where revenue comes from', duration: 6500 },
];

function Pixels() {
    const ref = useRef(null);
    useEffect(() => {
        const canvas = ref.current;
        const context = canvas.getContext('2d');
        let frame;
        let last = 0;
        let width;
        let height;
        let alphas;
        const resize = () => {
            width = canvas.width = canvas.parentElement.clientWidth;
            height = canvas.height = canvas.parentElement.clientHeight;
            alphas = Array.from({ length: Math.ceil(width / 5) * Math.ceil(height / 5) }, () => Math.random() * 0.7);
        };
        resize();
        const observer = new ResizeObserver(resize);
        observer.observe(canvas.parentElement);
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const draw = (time) => {
            if (time - last > 45) {
                const delta = (time - last) / 1000;
                last = time;
                context.clearRect(0, 0, width, height);
                const rows = Math.ceil(height / 5);
                for (let i = 0; i < alphas.length; i++) {
                    if (! reduce && Math.random() < 0.12 * Math.min(delta, 1)) alphas[i] = Math.random() * 0.7;
                    context.fillStyle = `rgba(255,255,255,${alphas[i]})`;
                    context.fillRect(Math.floor(i / rows) * 5, (i % rows) * 5, 2, 2);
                }
            }
            frame = requestAnimationFrame(draw);
        };
        frame = requestAnimationFrame(draw);

        return () => { cancelAnimationFrame(frame); observer.disconnect(); };
    }, []);

    return <div className="bs-pixels"><canvas ref={ref} /></div>;
}

function Showcase() {
    const [tab, setTab] = useState(0);
    const [manual, setManual] = useState(false);
    const swipe = useRef(null);
    const { asset } = useConfig();
    useEffect(() => {
        if (manual) return undefined;
        const timer = setTimeout(() => setTab((current) => (current + 1) % tabs.length), tabs[tab].duration);

        return () => clearTimeout(timer);
    }, [tab, manual]);
    const select = (index) => { setManual(true); setTab(index); };

    return (
        <div className="bs-showcase" style={{ '--duration': tabs[tab].duration + 'ms' }}>
            <div className="bs-tablist" role="tablist" aria-label="Product tour">
                {tabs.map((item, index) => (
                    <button key={item.label} role="tab" aria-selected={tab === index} className={tab === index ? 'active' : ''} onClick={() => select(index)}
                        onKeyDown={(event) => { if (event.key === 'ArrowRight') select((tab + 1) % tabs.length); if (event.key === 'ArrowLeft') select((tab + tabs.length - 1) % tabs.length); }}>
                        {item.label}
                        {tab === index && <i key={manual ? 'manual' : tab} className={manual ? 'full' : 'progress'} />}
                    </button>
                ))}
            </div>
            <div className="bs-panel" role="tabpanel"
                onPointerDown={(event) => { if (event.pointerType === 'touch') swipe.current = { x: event.clientX, y: event.clientY }; }}
                onPointerUp={(event) => {
                    const start = swipe.current;
                    if (start && Math.abs(event.clientX - start.x) > 40 && Math.abs(event.clientX - start.x) > Math.abs(event.clientY - start.y) * 2) {
                        select((tab + (event.clientX < start.x ? 1 : tabs.length - 1)) % tabs.length);
                    }
                    swipe.current = null;
                }}>
                <img key={tab} className="bs-shot" src={asset(`screens/${tabs[tab].image}.webp`)} alt={`BlackSync CRM: ${tabs[tab].title}`} width="1600" height="1000" />
            </div>
        </div>
    );
}

export default function Hero() {
    const { signUpUrl, signInUrl, appUrl, asset } = useConfig();

    return (
        <section id="bs-hero">
            <div className="bs-hero-copy">
                <a className="bs-announcement" href="#calling"><span>New</span>Inbound calls now ring in your browser <i>›</i></a>
                <div className="bs-intro">
                    <h1>The CRM that calls,<br /><span className="bs-gradient">follows up</span><span className="bs-hero-icon"><Mark src={asset('icon')} /></span><span className="bs-soft">and closes</span></h1>
                    <div className="bs-intro-right">
                        <p>Leads, email, calling, tasks and AI agents in one workspace. Your reps stop switching tabs and start closing.</p>
                        <div className="bs-actions">
                            {appUrl ? <a className="bs-button primary" href={appUrl}>Open your CRM</a> : <a className="bs-button primary" href={signUpUrl}>Start 30-day free trial</a>}
                            {! appUrl && <a className="bs-button" href={signInUrl}>Sign in</a>}
                        </div>
                    </div>
                </div>
            </div>
            <div className="bs-hero-band">
                <div className="bs-aurora" />
                <Pixels />
                <div className="bs-notch">
                    <svg viewBox="0 0 63.436 49.48" aria-hidden="true"><path d="M0 0C10.626 0 20.459 5.621 25.851 14.777L37.585 34.703C42.977 43.859 52.81 49.48 63.436 49.48V0Z" /></svg>
                    <p><span><Spark /></span>Built for reps and their AI agents</p>
                    <svg viewBox="0 0 64.584 49.48" aria-hidden="true"><path d="M0 49.48C10.202 49.48 19.704 44.296 25.226 35.717L39.358 13.763C44.88 5.184 54.382 0 64.584 0H0Z" /></svg>
                </div>
                <div className="bs-art"><Showcase /></div>
                <div className="bs-hero-fade" />
            </div>
        </section>
    );
}
