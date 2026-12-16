import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import '../../css/landing.css';
import { ConfigContext, Header } from './sections/shared.jsx';
import Hero from './sections/Hero.jsx';
import { Calling, CtaBand, Features, Reports, Roles, Tasks, WorksWith } from './sections/Product.jsx';
import { Agents, Closing, Footer, Integrations, Setup } from './sections/Agents.jsx';

const node = document.getElementById('bs-landing');
const config = JSON.parse(document.getElementById('bs-landing-config').textContent);

createRoot(node).render(
    <StrictMode>
        <ConfigContext.Provider value={config}>
            <div className="bs-page" id="top">
                <Header />
                <main>
                    <Hero />
                    <WorksWith />
                    <Roles />
                    <Features />
                    <Calling />
                    <CtaBand />
                    <Reports />
                    <Tasks />
                    <Agents />
                    <Setup />
                    <Integrations />
                    <Closing />
                </main>
                <Footer />
            </div>
        </ConfigContext.Provider>
    </StrictMode>,
);
